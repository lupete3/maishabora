<?php

namespace App\Services;

use App\Models\AgentAccount;
use App\Models\Repayment;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Clôture d'une échéance sur décision de la gérance : la pénalité est annulée.
 *
 * Cas type : le client devait 300 USD le 28/11 et les a envoyés à temps, mais le dépôt n'a été
 * saisi que le 30/11. Le prélèvement automatique (Pénalité → Intérêt → Capital) a payé 1,2 de
 * pénalité, et il manque 1,2 sur l'intérêt ou le capital.
 *
 * La clôture :
 *  1. refuse si, même sans pénalité, le client n'a pas couvert l'échéance (pas d'abandon de dette) ;
 *  2. reporte la pénalité déjà payée sur l'intérêt puis le capital restants ;
 *  3. ramène la pénalité à ce qui reste payé au-delà de l'échéance (en général 0) ;
 *  4. corrige les comptes internes : compte des pénalités (472) − montant reporté,
 *     compte des intérêts (95) + part reportée sur l'intérêt, avec écritures ;
 *  5. marque l'échéance payée à la date réelle, et le crédit s'il ne reste aucune échéance ;
 *  6. garde les valeurs d'origine pour pouvoir annuler la clôture.
 */
class RepaymentClosureService
{
    /** Comptes internes utilisés par le remboursement automatique (CheckOverdueRepayments) */
    public const COMPTE_INTERETS = 95;
    public const COMPTE_PENALITES = 472;

    /**
     * Ce que donnerait la clôture, sans rien écrire (affiché avant confirmation).
     *
     * @return array{possible: bool, motif_refus: ?string, reste_sans_penalite: float, penalite_payee: float,
     *               report_interet: float, report_capital: float, penalite_annulee: float, derniere: bool}
     */
    public function apercu(Repayment $r): array
    {
        $resteInteret = max(0.0, $this->interet($r) - (float) $r->paid_interest);
        $resteCapital = max(0.0, $this->capital($r) - (float) $r->paid_principal);
        $reste = round($resteInteret + $resteCapital, 3);
        $penalitePayee = (float) $r->paid_penalty;

        $reportInteret = round(min($resteInteret, $penalitePayee), 3);
        $reportCapital = round(min($resteCapital, $penalitePayee - $reportInteret), 3);
        $nouvellePenalite = round($penalitePayee - $reportInteret - $reportCapital, 3);

        $motifRefus = match (true) {
            (bool) $r->is_paid => 'Cette échéance est déjà payée.',
            $reste > $penalitePayee + 0.001 => sprintf(
                'Même sans pénalité, il manque %s : le client n\'a pas couvert cette échéance.',
                number_format($reste - $penalitePayee, 2, ',', ' ')
            ),
            default => null,
        };

        return [
            'possible' => $motifRefus === null,
            'motif_refus' => $motifRefus,
            'reste_sans_penalite' => $reste,
            'penalite_payee' => $penalitePayee,
            'report_interet' => $reportInteret,
            'report_capital' => $reportCapital,
            'penalite_annulee' => round((float) $r->penalty - $nouvellePenalite, 3),
            'derniere' => ! Repayment::where('credit_id', $r->credit_id)->where('id', '!=', $r->id)->where('is_paid', false)->exists(),
        ];
    }

    public function cloturer(Repayment $repayment, Carbon $datePaiement, string $motif, User $auteur): Repayment
    {
        return DB::transaction(function () use ($repayment, $datePaiement, $motif, $auteur) {
            $r = Repayment::whereKey($repayment->id)->lockForUpdate()->firstOrFail();
            $credit = $r->credit()->lockForUpdate()->firstOrFail();
            $apercu = $this->apercu($r);

            if (! $apercu['possible']) {
                throw new RuntimeException($apercu['motif_refus']);
            }

            $report = round($apercu['report_interet'] + $apercu['report_capital'], 3);
            $instantane = $r->only(['penalty', 'paid_penalty', 'paid_interest', 'paid_principal', 'total_due', 'paid_amount', 'is_paid', 'paid_date']);
            $instantane['credit_marque_paye'] = false;

            $r->paid_interest = round((float) $r->paid_interest + $apercu['report_interet'], 3);
            $r->paid_principal = round((float) $r->paid_principal + $apercu['report_capital'], 3);
            $r->paid_penalty = round((float) $r->paid_penalty - $report, 3);
            $r->penalty = $r->paid_penalty;
            $r->total_due = round($this->capital($r) + $this->interet($r) + (float) $r->penalty, 3);
            $r->paid_amount = round((float) $r->paid_principal + (float) $r->paid_interest + (float) $r->paid_penalty, 3);
            $r->is_paid = true;
            $r->paid_date = $datePaiement->toDateString();

            $this->mouvements($credit, $r, -$report, $apercu['report_interet'], 'Clôture');

            if (! Repayment::where('credit_id', $credit->id)->where('id', '!=', $r->id)->where('is_paid', false)->exists() && ! $credit->is_paid) {
                $credit->is_paid = true;
                $credit->save();
                $instantane['credit_marque_paye'] = true;
            }

            $r->forceFill([
                'closed_at' => now(),
                'closed_by' => $auteur->id,
                'closure_reason' => $motif,
                'closure_reallocated' => $report,
                'closure_penalty_cancelled' => $apercu['penalite_annulee'],
                'closure_snapshot' => json_encode($instantane),
            ])->save();

            return $r;
        });
    }

    public function annuler(Repayment $repayment, User $auteur): Repayment
    {
        return DB::transaction(function () use ($repayment, $auteur) {
            $r = Repayment::whereKey($repayment->id)->lockForUpdate()->firstOrFail();
            if (! $r->closed_at || ! $r->closure_snapshot) {
                throw new RuntimeException("Cette échéance n'a pas été clôturée par la gérance.");
            }
            $credit = $r->credit()->lockForUpdate()->firstOrFail();
            $avant = json_decode($r->closure_snapshot, true);
            $reportInteret = round((float) $r->paid_interest - (float) $avant['paid_interest'], 3);
            $report = (float) $r->closure_reallocated;

            $r->forceFill([
                'penalty' => $avant['penalty'],
                'paid_penalty' => $avant['paid_penalty'],
                'paid_interest' => $avant['paid_interest'],
                'paid_principal' => $avant['paid_principal'],
                'total_due' => $avant['total_due'],
                'paid_amount' => $avant['paid_amount'],
                'is_paid' => (bool) $avant['is_paid'],
                'paid_date' => $avant['paid_date'],
            ]);

            $this->mouvements($credit, $r, $report, -$reportInteret, 'Annulation de la clôture');

            if (! empty($avant['credit_marque_paye']) && $credit->is_paid) {
                $credit->is_paid = false;
                $credit->save();
            }

            $r->forceFill([
                'closed_at' => null, 'closed_by' => null, 'closure_reason' => null,
                'closure_reallocated' => null, 'closure_penalty_cancelled' => null, 'closure_snapshot' => null,
            ])->save();

            return $r;
        });
    }

    /** Correction des comptes internes : pénalités (± report) et intérêts (± part reportée sur l'intérêt). */
    private function mouvements($credit, Repayment $r, float $penalites, float $interets, string $libelle): void
    {
        $client = $credit->user;
        $suffixe = "échéance n°{$r->id} du crédit #{$credit->id} - client {$client?->code} {$client?->name} {$client?->postnom}";

        if (abs($penalites) >= 0.001) {
            $this->ecrire(self::COMPTE_PENALITES, $credit->currency, $penalites, 'Pénalité du credit',
                ($penalites < 0 ? 'Annulation pénalité (décision gérance)' : 'Rétablissement pénalité')
                . " - {$libelle} - " . number_format(abs($penalites), 3, '.', '') . " {$credit->currency} - {$suffixe}");
        }
        if (abs($interets) >= 0.001) {
            $this->ecrire(self::COMPTE_INTERETS, $credit->currency, $interets, 'Interêt du credit',
                ($interets > 0 ? 'Intérêt reporté depuis la pénalité' : 'Intérêt retiré (annulation de clôture)')
                . " - {$libelle} - " . number_format(abs($interets), 3, '.', '') . " {$credit->currency} - {$suffixe}");
        }
    }

    private function ecrire(int $userId, string $devise, float $montant, string $type, string $description): void
    {
        $compte = AgentAccount::firstOrCreate(['user_id' => $userId, 'currency' => $devise], ['balance' => 0]);
        $compte = AgentAccount::whereKey($compte->id)->lockForUpdate()->firstOrFail();
        $compte->balance = round((float) $compte->balance + $montant, 3);
        $compte->save();

        Transaction::create([
            'account_id' => null,
            'agent_account_id' => $compte->id,
            'user_id' => $userId,
            'type' => $type,
            'currency' => $devise,
            'amount' => round($montant, 3),
            'balance_after' => $compte->balance,
            'description' => $description,
        ]);
    }

    private function capital(Repayment $r): float
    {
        return (float) ($r->principal_amount ?? $r->expected_amount);
    }

    private function interet(Repayment $r): float
    {
        return (float) ($r->interest_amount ?? 0);
    }
}
