<?php

namespace App\Services;

use App\Models\Repayment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tient la table remboursements_recus : l'argent reçu sur les crédits, le jour où il est reçu.
 *
 * L'échéance ne garde que des cumuls (paid_principal…) et une paid_date remplie seulement quand elle
 * est entièrement payée : un paiement partiel n'apparaissait donc dans aucune période, puis était
 * compté en entier le jour du dernier versement.
 */
class RemboursementsRecusService
{
    private const LOT = 500;

    private const COLONNES = ['capital' => 'paid_principal', 'interet' => 'paid_interest', 'penalite' => 'paid_penalty'];

    /** Appelé à chaque enregistrement d'une échéance : note ce que les cumuls payés ont gagné (ou perdu). */
    public function noter(Repayment $echeance): void
    {
        $ecarts = [];
        foreach (self::COLONNES as $nom => $colonne) {
            // À la création, getOriginal() est vide : l'écart est le montant déjà payé
            $ecarts[$nom] = round((float) $echeance->{$colonne} - (float) $echeance->getOriginal($colonne), 3);
        }
        if (! array_filter($ecarts)) {
            return;
        }

        try {
            DB::table('remboursements_recus')->insert($ecarts + [
                'credit_id' => $echeance->credit_id,
                'repayment_id' => $echeance->id,
                'recu_le' => now()->toDateString(),
                'devise' => $echeance->credit->currency,
                'created_at' => now(),
            ]);
        } catch (QueryException $e) {
            // Entre la mise en ligne du code et la migration, la table manque : le paiement passe quand
            // même, et la migration le retrouvera dans les écritures. Toute autre erreur annule le
            // paiement entier, pour ne pas laisser une opération à moitié enregistrée.
            if (Schema::hasTable('remboursements_recus')) {
                throw $e;
            }
        }
    }

    /**
     * Refait toute la table à partir des écritures de caisse. Peut être relancé sans risque.
     *
     * Chaque paiement a laissé : un débit du client (total), un crédit du compte des intérêts (95) et du
     * compte des pénalités (472). Le capital est le total moins les deux autres. À la fin, chaque crédit
     * est comparé aux cumuls de ses échéances ; l'écart éventuel est inscrit au dernier jour connu.
     *
     * @return array{lignes: int, credits: int, ajustes: int, montant_ajuste: array<string, float>}
     */
    public function reconstruire(): array
    {
        return DB::transaction(function () {
            DB::table('remboursements_recus')->delete();

            $devises = DB::table('credits')->pluck('currency', 'id')->all();
            $creditDe = DB::table('repayments')->pluck('credit_id', 'id')->all();
            $jours = [];
            $avecEcriture = [];

            DB::table('transactions')
                ->where(fn ($q) => $q
                    ->where('type', 'remboursement_de_credit')
                    ->orWhere(fn ($i) => $i
                        ->whereIn('user_id', [RepaymentClosureService::COMPTE_INTERETS, RepaymentClosureService::COMPTE_PENALITES])
                        ->whereIn('type', ['encaissement_agent', 'Interêt du credit', 'Pénalité du credit'])))
                ->select('id', 'user_id', 'type', 'currency', 'amount', 'description', 'created_at')
                ->chunkById(2000, function ($ecritures) use (&$jours, &$avecEcriture, $devises, $creditDe) {
                    foreach ($ecritures as $e) {
                        $echeance = preg_match('/[ée]ch[ée]ance\s*(?:#|n°)\s*(\d+)/iu', (string) $e->description, $m) ? (int) $m[1] : null;
                        $credit = $creditDe[$echeance] ?? (preg_match('/cr[ée]dit\s*#\s*(\d+)/iu', (string) $e->description, $m) ? (int) $m[1] : null);
                        if (! $credit || ($devises[$credit] ?? null) !== $e->currency) {
                            continue;
                        }

                        $jour = substr($e->created_at, 0, 10);
                        $montant = (float) $e->amount;
                        $jours[$credit][$jour] ??= ['capital' => 0.0, 'interet' => 0.0, 'penalite' => 0.0];

                        if ($e->type === 'remboursement_de_credit') {
                            $jours[$credit][$jour]['capital'] += $montant;
                            $avecEcriture[$echeance] = true;
                        } else {
                            $part = (int) $e->user_id === RepaymentClosureService::COMPTE_INTERETS ? 'interet' : 'penalite';
                            $jours[$credit][$jour][$part] += $montant;
                            $jours[$credit][$jour]['capital'] -= $montant;
                        }
                    }
                });

            $cumuls = $this->ajouterSansEcriture($jours, $avecEcriture);
            $bilan = $this->ajuster($jours, $cumuls, $devises);

            $lignes = [];
            foreach ($jours as $credit => $parJour) {
                foreach ($parJour as $jour => $parts) {
                    $parts = array_map(fn ($v) => round($v, 3), $parts);
                    if (array_filter($parts)) {
                        $lignes[] = $parts + ['credit_id' => $credit, 'recu_le' => $jour, 'devise' => $devises[$credit], 'created_at' => now()];
                    }
                }
            }
            foreach (array_chunk($lignes, self::LOT) as $lot) {
                DB::table('remboursements_recus')->insert($lot);
            }

            return ['lignes' => count($lignes), 'credits' => count($cumuls)] + $bilan;
        });
    }

    /**
     * Échéances payées sans écriture de caisse retrouvée : comptées à leur date de paiement.
     *
     * @return array<int, array{capital: float, interet: float, penalite: float, dernier: string}> cumuls payés par crédit
     */
    private function ajouterSansEcriture(array &$jours, array $avecEcriture): array
    {
        $cumuls = [];

        DB::table('repayments')
            ->where(fn ($q) => $q->where('paid_amount', '>', 0)->orWhere('paid_principal', '>', 0)
                ->orWhere('paid_interest', '>', 0)->orWhere('paid_penalty', '>', 0))
            ->select('id', 'credit_id', 'due_date', 'paid_date', 'updated_at', 'paid_amount', 'paid_principal', 'paid_interest', 'paid_penalty')
            ->chunkById(2000, function ($echeances) use (&$jours, &$cumuls, $avecEcriture) {
                foreach ($echeances as $r) {
                    $paye = array_map(fn ($colonne) => (float) $r->{$colonne}, self::COLONNES);
                    if (! array_filter($paye)) {
                        // Ancienne échéance jamais ventilée : tout est du capital
                        $paye['capital'] = (float) $r->paid_amount;
                    }
                    $jour = substr($r->paid_date ?? $r->updated_at ?? $r->due_date, 0, 10);
                    $cumuls[$r->credit_id] ??= ['capital' => 0.0, 'interet' => 0.0, 'penalite' => 0.0, 'dernier' => $jour];
                    $cumuls[$r->credit_id]['dernier'] = max($cumuls[$r->credit_id]['dernier'], $jour);

                    foreach ($paye as $part => $montant) {
                        $cumuls[$r->credit_id][$part] += $montant;
                        if (! isset($avecEcriture[$r->id])) {
                            $jours[$r->credit_id][$jour] ??= ['capital' => 0.0, 'interet' => 0.0, 'penalite' => 0.0];
                            $jours[$r->credit_id][$jour][$part] += $montant;
                        }
                    }
                }
            });

        return $cumuls;
    }

    /** Aligne chaque crédit sur les cumuls de ses échéances, qui font foi. */
    private function ajuster(array &$jours, array $cumuls, array $devises): array
    {
        $ajustes = 0;
        $montant = ['CDF' => 0.0, 'USD' => 0.0];

        foreach (array_unique([...array_keys($jours), ...array_keys($cumuls)]) as $credit) {
            $dernier = isset($jours[$credit]) ? max(array_keys($jours[$credit])) : $cumuls[$credit]['dernier'];
            $ecart = 0.0;
            foreach (array_keys(self::COLONNES) as $part) {
                $manque = round(($cumuls[$credit][$part] ?? 0.0) - array_sum(array_column($jours[$credit] ?? [], $part)), 3);
                if (abs($manque) >= 0.005) {
                    $jours[$credit][$dernier] ??= ['capital' => 0.0, 'interet' => 0.0, 'penalite' => 0.0];
                    $jours[$credit][$dernier][$part] += $manque;
                    $ecart = max($ecart, abs($manque));
                }
            }
            if ($ecart > 0) {
                $ajustes++;
                $montant[$devises[$credit]] = ($montant[$devises[$credit]] ?? 0.0) + $ecart;
            }
        }

        return ['ajustes' => $ajustes, 'montant_ajuste' => $montant];
    }
}
