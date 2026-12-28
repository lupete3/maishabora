<?php

namespace App\Services;

use App\Models\Capture;
use App\Models\ExchangeRate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Prend une photo datée des crédits en cours, des comptes, des caisses et des chiffres clés.
 *
 * Lecture seule sur les tables d'exploitation : seules les tables capture* sont écrites.
 * Mêmes règles que le tableau de bord décisionnel (encours, PAR, dépôts dus aux clients),
 * pour qu'une capture et l'écran donnent le même chiffre au même moment.
 */
class CaptureService
{
    /**
     * 1 : remboursements comptés quand l'échéance est entièrement payée.
     * 2 : remboursements comptés le jour où l'argent est reçu (docs/regles-de-calcul.md).
     *
     * À augmenter à chaque changement de règle de calcul ; la version est gardée dans la capture.
     */
    public const VERSION_REGLES = 2;

    public const DEVISES = ['CDF', 'USD'];

    /** Situation à la date de la capture. unite : montant (par devise), nombre_devise ou nombre. */
    public const SITUATION = [
        'encours' => ['Argent prêté, pas encore remboursé (encours)', 'montant'],
        'interets_a_recevoir' => ['Intérêts restant à payer', 'montant'],
        'penalites_a_recevoir' => ['Pénalités restant à payer', 'montant'],
        'credits_en_cours' => ['Crédits en cours', 'nombre_devise'],
        'emprunteurs' => ['Emprunteurs', 'nombre_devise'],
        'credits_en_retard' => ['Crédits en retard', 'nombre_devise'],
        'risque_1' => ['Encours des crédits en retard de plus de 1 jour (PAR 1)', 'montant'],
        'risque_30' => ['Encours des crédits en retard de plus de 30 jours (PAR 30)', 'montant'],
        'risque_90' => ['Encours des crédits en retard de plus de 90 jours (PAR 90)', 'montant'],
        'depots_dus' => ['Argent confié par les clients (dépôts)', 'montant'],
        'soldes_negatifs' => ['Comptes clients à découvert', 'montant'],
        'epargnants' => ['Comptes clients avec un solde positif', 'nombre_devise'],
        'caisse_centrale' => ['Caisse centrale', 'montant'],
        'caisses_agents' => ['Caisses des agents', 'montant'],
        'membres' => ['Membres (vrais clients)', 'nombre'],
        'femmes' => ['dont femmes', 'nombre'],
    ];

    /** Activité cumulée du mois et de l'année, mesurée par ObjectifProgressService. */
    public const ACTIVITE = [
        'collecte_totale' => ['Argent déposé par les clients (collecte)', 'montant'],
        'retraits_montant' => ['Argent retiré par les clients', 'montant'],
        'credits_montant' => ['Crédits octroyés', 'montant'],
        'remboursements_capital' => ['Capital remboursé', 'montant'],
        'interets_encaisses' => ['Intérêts encaissés', 'montant'],
        'penalites_encaissees' => ['Pénalités encaissées', 'montant'],
        'frais_credit' => ['Frais de crédit', 'montant'],
        'mutuelle' => ['Mutuelle crédit', 'montant'],
        'retenue_mise' => ['Retenues sur mises', 'montant'],
        'adhesions' => ['Commissions adhésion', 'montant'],
        'carnets_montant' => ['Ventes de carnets', 'montant'],
        'credits_nombre' => ['Nombre de crédits octroyés', 'nombre'],
        'carnets_vendus' => ['Nombre de carnets vendus', 'nombre'],
        'clients_sensibilises' => ['Nouveaux membres', 'nombre'],
        'clients_actifs' => ['Membres actifs', 'nombre'],
    ];

    /** Produits lus dans ProduitsService, pour l'institution seulement. */
    private const PRODUITS = ['mutuelle', 'retenue_mise', 'adhesions'];

    private const LOT = 500;

    public function __construct(private ObjectifProgressService $mesures, private ProduitsService $produits)
    {
    }

    /**
     * @param Carbon|null $date aujourd'hui, ou hier si aucune opération n'a encore eu lieu aujourd'hui
     */
    public function prendre(string $libelle, ?Carbon $date = null, ?User $auteur = null): Capture
    {
        $date = ($date ?? now())->copy()->startOfDay();
        $this->verifierDate($date);

        $verrou = Cache::lock('capture-situation', 600);
        if (! $verrou->get()) {
            throw new RuntimeException('Une capture est déjà en cours. Attendez quelques instants.');
        }

        try {
            // Une seule transaction : tout est lu au même instant, et rien n'est gardé en cas d'erreur
            return DB::transaction(function () use ($libelle, $date, $auteur) {
                $taux = ExchangeRate::getLatestRate('USD', 'CDF');
                $capture = Capture::create([
                    'date_situation' => $date->toDateString(),
                    'libelle' => $libelle,
                    'prise_a' => now(),
                    'prise_par' => $auteur?->id,
                    'prise_par_nom' => $auteur ? self::nom($auteur) : null,
                    'version_regles' => self::VERSION_REGLES,
                    'taux_usd_cdf' => $taux?->rate,
                    'taux_date' => $taux?->created_at,
                ]);

                $totaux = [];
                $capture->nb_credits = $this->copierCredits($capture->id, $date, $totaux);
                $capture->nb_comptes = $this->copierComptes($capture->id, $totaux);
                $capture->nb_caisses = $this->copierCaisses($capture->id, $totaux);
                $this->compterMembres($totaux);
                $capture->save();

                $this->enregistrerIndicateurs($capture->id, $date, $totaux);

                return $capture;
            });
        } finally {
            $verrou->release();
        }
    }

    private function verifierDate(Carbon $date): void
    {
        $aujourdhui = now()->startOfDay();

        if ($date->equalTo($aujourdhui)) {
            return;
        }
        if (! $date->equalTo($aujourdhui->copy()->subDay())) {
            throw new RuntimeException('Une capture se prend pour aujourd\'hui ou pour hier : les soldes plus anciens ne sont pas conservés.');
        }

        $mouvement = DB::table('transactions')->where('created_at', '>=', $aujourdhui)->exists()
            || DB::table('repayments')->whereDate('last_penalty_calculation_date', '>=', $aujourdhui->toDateString())->exists();
        if ($mouvement) {
            throw new RuntimeException('Des opérations ou des pénalités ont déjà été enregistrées aujourd\'hui : les soldes d\'hier ne sont plus disponibles. Prenez une capture à la date du jour.');
        }
    }

    /** Copie les crédits non soldés et cumule les totaux (institution et agent). */
    private function copierCredits(int $captureId, Carbon $date, array &$totaux): int
    {
        $jour = $date->toDateString();
        $du = 'COALESCE(r.principal_amount, r.expected_amount, 0) - COALESCE(r.paid_principal, 0)';
        $interet = 'COALESCE(r.interest_amount, 0) - COALESCE(r.paid_interest, 0)';
        $penalite = 'COALESCE(r.penalty, 0) - COALESCE(r.paid_penalty, 0)';
        $nb = 0;
        $emprunteurs = [];

        DB::table('credits')->where('is_paid', false)->orderBy('id')
            ->select('id', 'user_id', 'agent_id', 'currency', 'amount', 'created_at')
            ->chunkById(self::LOT, function ($credits) use ($captureId, $date, $jour, $du, $interet, $penalite, &$totaux, &$nb, &$emprunteurs) {
                $restes = DB::table('repayments as r')
                    ->whereIn('r.credit_id', $credits->pluck('id'))
                    ->groupBy('r.credit_id')
                    ->selectRaw("r.credit_id,
                        SUM(CASE WHEN {$du} > 0 THEN {$du} ELSE 0 END) AS capital,
                        SUM(CASE WHEN r.is_paid = 0 AND {$interet} > 0 THEN {$interet} ELSE 0 END) AS interet,
                        SUM(CASE WHEN r.is_paid = 0 AND {$penalite} > 0 THEN {$penalite} ELSE 0 END) AS penalite,
                        MIN(CASE WHEN r.is_paid = 0 AND r.due_date < ? THEN r.due_date END) AS impaye,
                        SUM(CASE WHEN r.is_paid = 0 AND r.due_date < ? THEN 1 ELSE 0 END) AS nb_impayes", [$jour, $jour])
                    ->get()->keyBy('credit_id');

                $lignes = [];
                foreach ($credits as $c) {
                    $r = $restes->get($c->id);
                    $capital = (float) ($r->capital ?? 0);
                    $retard = ($r->impaye ?? null) ? (int) Carbon::parse($r->impaye)->startOfDay()->diffInDays($date) : 0;

                    $lignes[] = [
                        'capture_id' => $captureId,
                        'credit_id' => $c->id,
                        'user_id' => $c->user_id,
                        'agent_id' => $c->agent_id,
                        'devise' => $c->currency,
                        'montant' => $c->amount,
                        'date_octroi' => $c->created_at ? substr($c->created_at, 0, 10) : null,
                        'capital_restant' => $capital,
                        'interet_restant' => (float) ($r->interet ?? 0),
                        'penalite_restante' => (float) ($r->penalite ?? 0),
                        'plus_ancien_impaye' => ($r->impaye ?? null) ? substr($r->impaye, 0, 10) : null,
                        'jours_retard' => $retard,
                        'echeances_retard' => (int) ($r->nb_impayes ?? 0),
                    ];

                    foreach (array_unique([0, (int) $c->agent_id]) as $portee) {
                        $this->ajouter($totaux, $portee, 'encours', $c->currency, $capital);
                        $this->ajouter($totaux, $portee, 'interets_a_recevoir', $c->currency, (float) ($r->interet ?? 0));
                        $this->ajouter($totaux, $portee, 'penalites_a_recevoir', $c->currency, (float) ($r->penalite ?? 0));
                        $this->ajouter($totaux, $portee, 'credits_en_cours', $c->currency, 1);
                        if (! isset($emprunteurs[$portee][$c->currency][$c->user_id])) {
                            $emprunteurs[$portee][$c->currency][$c->user_id] = true;
                            $this->ajouter($totaux, $portee, 'emprunteurs', $c->currency, 1);
                        }
                        if ($retard > 0) {
                            $this->ajouter($totaux, $portee, 'credits_en_retard', $c->currency, 1);
                        }
                        foreach ([1, 30, 90] as $seuil) {
                            if ($retard > $seuil) {
                                $this->ajouter($totaux, $portee, "risque_{$seuil}", $c->currency, $capital);
                            }
                        }
                    }
                }
                DB::table('capture_credits')->insert($lignes);
                $nb += count($lignes);
            });

        return $nb;
    }

    private function copierComptes(int $captureId, array &$totaux): int
    {
        $nb = 0;

        DB::table('accounts')->join('users', 'users.id', '=', 'accounts.user_id')
            ->select('accounts.id', 'accounts.user_id', 'accounts.currency', 'accounts.type', 'accounts.balance',
                'accounts.status', 'users.agent_id', 'users.role', 'users.client_category', 'users.status as actif', 'users.is_suspended')
            ->chunkById(self::LOT, function ($comptes) use ($captureId, &$totaux, &$nb) {
                $lignes = [];
                foreach ($comptes as $c) {
                    $solde = (float) $c->balance;
                    $lignes[] = [
                        'capture_id' => $captureId,
                        'account_id' => $c->id,
                        'user_id' => $c->user_id,
                        'agent_id' => $c->agent_id,
                        'devise' => $c->currency,
                        'type' => $c->type,
                        'solde' => $c->balance,
                        'statut_compte' => $c->status,
                        'role_titulaire' => $c->role,
                        'categorie_titulaire' => $c->client_category,
                        'titulaire_actif' => (bool) $c->actif,
                        'titulaire_suspendu' => (bool) $c->is_suspended,
                    ];

                    if ($c->role !== 'membre' || $c->client_category !== 'client' || $solde == 0.0) {
                        continue;
                    }
                    foreach (array_unique([0, (int) $c->agent_id]) as $portee) {
                        if ($solde > 0) {
                            $this->ajouter($totaux, $portee, 'depots_dus', $c->currency, $solde);
                            $this->ajouter($totaux, $portee, 'epargnants', $c->currency, 1);
                        } else {
                            $this->ajouter($totaux, $portee, 'soldes_negatifs', $c->currency, $solde);
                        }
                    }
                }
                DB::table('capture_comptes')->insert($lignes);
                $nb += count($lignes);
            }, 'accounts.id', 'id');

        return $nb;
    }

    private function copierCaisses(int $captureId, array &$totaux): int
    {
        $lignes = [];

        foreach (DB::table('main_cash_registers')->orderBy('id')->get() as $c) {
            $lignes[] = [
                'capture_id' => $captureId, 'nature' => 'centrale', 'caisse_id' => $c->id, 'user_id' => null,
                'nom' => 'Caisse centrale', 'devise' => $c->currency, 'solde' => $c->balance, 'ecart' => 0,
            ];
            $this->ajouter($totaux, 0, 'caisse_centrale', $c->currency, (float) $c->balance);
        }

        $agents = DB::table('agent_accounts')->leftJoin('users', 'users.id', '=', 'agent_accounts.user_id')
            ->orderBy('agent_accounts.id')
            ->get(['agent_accounts.*', 'users.name', 'users.postnom', 'users.prenom']);
        foreach ($agents as $c) {
            $lignes[] = [
                'capture_id' => $captureId, 'nature' => 'agent', 'caisse_id' => $c->id, 'user_id' => $c->user_id,
                'nom' => self::nom($c) ?: "Agent n° {$c->user_id}", 'devise' => $c->currency,
                'solde' => $c->balance, 'ecart' => $c->missing_or_surplus ?? 0,
            ];
            foreach (array_unique([0, (int) $c->user_id]) as $portee) {
                $this->ajouter($totaux, $portee, 'caisses_agents', $c->currency, (float) $c->balance);
            }
        }

        foreach (array_chunk($lignes, self::LOT) as $lot) {
            DB::table('capture_caisses')->insert($lot);
        }

        return count($lignes);
    }

    private function compterMembres(array &$totaux): void
    {
        $groupes = DB::table('users')->where('role', 'membre')->where('client_category', 'client')
            ->groupBy('agent_id')
            ->selectRaw("agent_id, COUNT(*) AS nb, SUM(CASE WHEN sexe = 'Féminin' THEN 1 ELSE 0 END) AS femmes")
            ->get();

        foreach ($groupes as $g) {
            foreach (array_unique([0, (int) $g->agent_id]) as $portee) {
                $this->ajouter($totaux, $portee, 'membres', null, (float) $g->nb);
                $this->ajouter($totaux, $portee, 'femmes', null, (float) $g->femmes);
            }
        }
    }

    /** Écrit la situation, puis l'activité du mois et de l'année jusqu'à la date de la capture. */
    private function enregistrerIndicateurs(int $captureId, Carbon $date, array $totaux): void
    {
        $lignes = [];
        $noter = function (int $portee, string $periode, string $code, string $devise, float $valeur) use (&$lignes, $captureId) {
            // Institution : zéro compris, pour distinguer « zéro » de « non capturé »
            if ($portee === 0 || $valeur != 0.0) {
                $lignes[] = [
                    'capture_id' => $captureId, 'agent_id' => $portee ?: null, 'periode' => $periode,
                    'code' => $code, 'devise' => $devise ?: null, 'valeur' => round($valeur, 3),
                ];
            }
        };

        foreach (self::SITUATION as $code => [, $unite]) {
            foreach ($unite === 'nombre' ? [''] : self::DEVISES as $devise) {
                foreach (array_unique([0, ...array_keys($totaux)]) as $portee) {
                    $noter($portee, 'situation', $code, $devise, $totaux[$portee][$code][$devise] ?? 0.0);
                }
            }
        }

        // Agents ayant un portefeuille ou une caisse, et tout le personnel (ventes, collecte)
        $agents = DB::table('users')->where('role', '!=', 'membre')->pluck('id')
            ->merge(array_keys($totaux))->filter()->unique()->values()->all();
        $periodes = ['mois' => $date->copy()->startOfMonth(), 'annee' => $date->copy()->startOfYear()];

        foreach ($periodes as $periode => $debut) {
            $produits = [];
            foreach (self::DEVISES as $devise) {
                $produits[$devise] = $this->produits->detail($debut, $date, $devise);
            }
            foreach (self::ACTIVITE as $code => [, $unite]) {
                if (in_array($code, self::PRODUITS, true)) {
                    foreach (self::DEVISES as $devise) {
                        $noter(0, $periode, $code, $devise, $produits[$devise][$code]);
                    }
                    continue;
                }
                foreach ($unite === 'nombre' ? [''] : self::DEVISES as $devise) {
                    $noter(0, $periode, $code, $devise, $this->mesures->mesurer($code, $debut, $date, $devise ?: null));
                    foreach ($this->mesures->mesurer($code, $debut, $date, $devise ?: null, $agents) as $id => $valeur) {
                        $noter($id, $periode, $code, $devise, $valeur);
                    }
                }
            }
        }

        foreach (array_chunk($lignes, self::LOT) as $lot) {
            DB::table('capture_indicateurs')->insert($lot);
        }
    }

    /** Portée 0 = institution, sinon identifiant de l'agent. */
    private function ajouter(array &$totaux, int $portee, string $code, ?string $devise, float $valeur): void
    {
        $totaux[$portee][$code][$devise ?? ''] = ($totaux[$portee][$code][$devise ?? ''] ?? 0.0) + $valeur;
    }

    private static function nom(object $personne): string
    {
        return trim(implode(' ', array_filter([$personne->name, $personne->postnom ?? null, $personne->prenom ?? null])));
    }
}
