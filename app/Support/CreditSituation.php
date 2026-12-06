<?php

namespace App\Support;

use App\Models\Credit;
use App\Models\Repayment;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Situation d'un crédit vue par le CLIENT : reste à payer, échéances en
 * retard, prochaine échéance.
 *
 * Règles reprises de l'écran « Situation des crédits » (ClientCreditSituation) :
 * - reste d'une échéance = total_due − paid_amount ;
 * - les paiements couvrent dans l'ordre pénalité → intérêt → capital
 *   (ManageRepayments), d'où le détail paid_penalty / paid_interest / paid_principal.
 *
 * Différence volontaire : une échéance marquée payée (is_paid) ne doit plus
 * rien au client, même si total_due > paid_amount. C'est le cas quand l'IMF
 * a renoncé au reste (crédit soldé sans intérêt, clôture par la gérance).
 */
class CreditSituation
{
    public const PAID = 'paid';

    public const OVERDUE = 'overdue';

    public const PARTIAL = 'partial';

    public const UPCOMING = 'upcoming';

    private const STATUS_LABELS = [
        self::PAID => 'Payée',
        self::OVERDUE => 'En retard',
        self::PARTIAL => 'Partiellement payée',
        self::UPCOMING => 'À venir',
    ];

    /**
     * Ce qu'il reste à payer sur une échéance, détaillé.
     * principal / interest valent null pour une ancienne échéance sans détail.
     *
     * @return array{total: float, principal: ?float, interest: ?float, penalty: float}
     */
    public static function remaining(Repayment $repayment): array
    {
        if ($repayment->is_paid) {
            return ['total' => 0.0, 'principal' => 0.0, 'interest' => 0.0, 'penalty' => 0.0];
        }

        return [
            'total' => max(0.0, (float) $repayment->total_due - (float) $repayment->paid_amount),
            'principal' => $repayment->principal_amount === null
                ? null
                : max(0.0, (float) $repayment->principal_amount - (float) $repayment->paid_principal),
            'interest' => $repayment->interest_amount === null
                ? null
                : max(0.0, (float) $repayment->interest_amount - (float) $repayment->paid_interest),
            'penalty' => max(0.0, (float) $repayment->penalty - (float) $repayment->paid_penalty),
        ];
    }

    public static function status(Repayment $repayment, ?CarbonInterface $today = null): string
    {
        $today ??= Carbon::today();

        if ($repayment->is_paid) {
            return self::PAID;
        }

        if ($repayment->due_date->lt($today)) {
            return self::OVERDUE; // le retard passe avant le paiement partiel
        }

        return (float) $repayment->paid_amount > 0 ? self::PARTIAL : self::UPCOMING;
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    /**
     * Jours de retard : jusqu'à aujourd'hui si l'échéance est impayée,
     * jusqu'à la date de paiement si elle a été payée en retard.
     */
    public static function daysLate(Repayment $repayment, ?CarbonInterface $today = null): int
    {
        $today ??= Carbon::today();
        $due = $repayment->due_date->copy()->startOfDay();

        if (! $repayment->is_paid) {
            return $due->lt($today) ? (int) $due->diffInDays($today) : 0;
        }

        if ($repayment->paid_date) {
            $paid = Carbon::parse($repayment->paid_date)->startOfDay();

            return $paid->gt($due) ? (int) $due->diffInDays($paid) : 0;
        }

        return 0;
    }

    /**
     * Échéances triées par date (puis par id pour les égalités).
     */
    public static function schedule(Credit $credit)
    {
        return $credit->repayments
            ->sortBy([['due_date', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * Chiffres clés d'un crédit pour la liste et l'en-tête du détail.
     */
    public static function summary(Credit $credit, ?CarbonInterface $today = null): array
    {
        $today ??= Carbon::today();
        $schedule = self::schedule($credit);
        $unpaid = $schedule->where('is_paid', false);
        $overdue = $unpaid->filter(fn (Repayment $r) => $r->due_date->lt($today));
        $next = $unpaid->first();

        return [
            'total_paid' => (float) $schedule->sum('paid_amount'),
            'remaining' => (float) $schedule->sum(fn (Repayment $r) => self::remaining($r)['total']),
            'penalties_due' => (float) $schedule->sum(fn (Repayment $r) => self::remaining($r)['penalty']),
            'installments_total' => $schedule->count(),
            'installments_paid' => $schedule->where('is_paid', true)->count(),
            'overdue_count' => $overdue->count(),
            'overdue_amount' => (float) $overdue->sum(fn (Repayment $r) => self::remaining($r)['total']),
            'next_due' => $next ? [
                'date' => $next->due_date->toDateString(),
                'amount' => self::remaining($next)['total'],
                'status' => self::status($next, $today),
            ] : null,
        ];
    }
}
