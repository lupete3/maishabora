<?php

namespace App\Services;

use App\Models\Credit;
use App\Models\MembershipCard;
use App\Models\Repayment;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class WeeklyManagementReportService
{
    private const ACCOUNT_RETENU_MISE = 195;
    private const ACCOUNT_ADHESION_MEMBER = 951;
    private const ACCOUNT_INTERET_CREDIT = 95;
    private const ACCOUNT_CHARGES = 452;

    private const DEPOSIT_TYPES = ['dépôt', 'mise_quotidienne'];
    private const WITHDRAWAL_TYPES = ['retrait', 'retrait_carte_adhesion'];
    private const CURRENCIES = ['CDF', 'USD'];

    /**
     * Rapport de la période $startDate - $endDate (par défaut : la dernière semaine terminée),
     * comparée à $compareStartDate - $compareEndDate (par défaut : la période juste avant).
     */
    public function build(
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $compareStartDate = null,
        ?string $compareEndDate = null
    ): array {
        [$start, $end] = $this->resolvePeriod($startDate, $endDate);
        if ($compareStartDate && $compareEndDate) {
            $previousStart = Carbon::parse($compareStartDate)->startOfDay();
            $previousEnd = Carbon::parse($compareEndDate)->endOfDay();
        } else {
            // Recul d'un nombre entier de semaines : mêmes jours de la semaine, sans chevauchement.
            $days = (int) $start->diffInDays($end->copy()->startOfDay()) + 1;
            $shift = (int) ceil($days / 7) * 7;
            $previousStart = $start->copy()->subDays($shift);
            $previousEnd = $end->copy()->subDays($shift);
        }

        $current = $this->periodData($start, $end);
        $previous = $this->periodData($previousStart, $previousEnd);

        return [
            'period' => [
                'start' => $start,
                'end' => $end,
                'label' => $this->periodLabel($start, $end),
                'business_days' => $this->businessDays($start, $end),
            ],
            'comparison_period' => [
                'start' => $previousStart,
                'end' => $previousEnd,
                'label' => $this->periodLabel($previousStart, $previousEnd),
                'business_days' => $this->businessDays($previousStart, $previousEnd),
            ],
            'current' => $current,
            'previous' => $previous,
            'variations' => $this->variations($current, $previous),
            'warnings' => $this->warnings($start, $end, $previousStart, $previousEnd),
        ];
    }

    /** Ce qui peut fausser la lecture de l'évolution entre les deux périodes. */
    private function warnings(Carbon $start, Carbon $end, Carbon $previousStart, Carbon $previousEnd): array
    {
        if ($start->equalTo($previousStart) && $end->isSameDay($previousEnd)) {
            return ['Les deux périodes choisies sont identiques : aucune évolution ne peut apparaître.'];
        }

        $warnings = [];
        if ($start->lte($previousEnd) && $previousStart->lte($end)) {
            $warnings[] = 'Les deux périodes ont des jours en commun, comptés dans chacune.';
        }

        // Jours ouvrables réellement écoulés : une période en cours n'est pas encore complète.
        $today = now()->endOfDay();
        $days = $this->businessDays($start, $end->copy()->min($today));
        $previousDays = $this->businessDays($previousStart, $previousEnd->copy()->min($today));
        if ($end->gt($today) || $previousEnd->gt($today)) {
            $warnings[] = "Une des périodes n'est pas terminée : {$days} jours ouvrables écoulés pour la période analysée, {$previousDays} pour la période de comparaison.";
        } elseif (abs($days - $previousDays) > 0.1 * max($days, $previousDays)) {
            $warnings[] = "Les périodes n'ont pas la même durée : {$days} jours ouvrables pour la période analysée, {$previousDays} pour la période de comparaison.";
        }

        return $warnings;
    }

    private function periodData(Carbon $start, Carbon $end): array
    {
        $data = [
            'new_clients' => $this->newClients($start, $end),
            'membership_cards' => $this->membershipCards($start, $end),
            'retenu_mise' => $this->agentAccountTotals(self::ACCOUNT_RETENU_MISE, $start, $end),
            'deposits_withdrawals' => $this->depositsWithdrawals($start, $end),
            'granted_credits' => $this->grantedCredits($start, $end),
            'overdue_credits' => $this->overdueCredits($end),
            'repayments' => $this->repayments($start, $end),
            'adhesion_member' => $this->agentAccountTotals(self::ACCOUNT_ADHESION_MEMBER, $start, $end),
            'charges' => $this->agentAccountTotals(self::ACCOUNT_CHARGES, $start, $end),
            'interet_credit' => $this->agentAccountTotals(self::ACCOUNT_INTERET_CREDIT, $start, $end),
        ];

        $data['profitability'] = $this->profitability($data);

        return $data;
    }

    private function resolvePeriod(?string $startDate, ?string $endDate): array
    {
        if ($startDate && $endDate) {
            return [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ];
        }

        $end = now()->previous(Carbon::FRIDAY)->endOfDay();
        $start = $end->copy()->subDays(6)->startOfDay();

        return [$start, $end];
    }

    private function newClients(Carbon $start, Carbon $end): array
    {
        $clients = User::query()
            ->where('role', 'membre')
            ->where('created_at', '>=', $start->toDateString())
            ->where('created_at', '<', $end->copy()->addDay()->toDateString())
            ->get(['id', 'name', 'postnom', 'prenom', 'sexe', 'created_at']);

        $men = $clients->filter(fn (User $user) => $this->isMale($user->sexe))->count();
        $women = $clients->filter(fn (User $user) => $this->isFemale($user->sexe))->count();
        $target = $this->businessDays($start, $end) * 5;

        return [
            'men' => $men,
            'women' => $women,
            'total' => $clients->count(),
            'target' => $target,
            'target_rate' => $target > 0 ? round($clients->count() * 100 / $target, 1) : 0,
        ];
    }

    private function membershipCards(Carbon $start, Carbon $end): array
    {
        // Carnets vendus sur la période, hors ventes annulées (scope global de MembershipCard).
        // On ne lit plus les écritures du compte 97 : les annulations y sont enregistrées
        // au nom de la personne qui annule, elles n'étaient donc pas déduites.
        // Le prix est encaissé en CDF (carnet épargne) ou en USD (carnet simple),
        // même règle que ObjectifProgressService.
        $cardSales = MembershipCard::query()
            ->where('created_at', '>=', $start->toDateString())
            ->where('created_at', '<', $end->copy()->addDay()->toDateString())
            ->selectRaw(ObjectifProgressService::CARNET_PRICE_CURRENCY_SQL . ' AS currency, price AS amount')
            ->get();

        return [
            'count' => $this->countsByCurrency($cardSales, 'currency'),
            'price_total' => $this->sumByCurrency($cardSales, 'amount'),
        ];
    }

    private function agentAccountTotals(int $accountId, Carbon $start, Carbon $end): array
    {
        return $this->moneyTotals(
            Transaction::query()
                ->where('user_id', $accountId)
                ->where('created_at', '>=', $start->toDateString())
                ->where('created_at', '<', $end->copy()->addDay()->toDateString())
        );
    }

    private function depositsWithdrawals(Carbon $start, Carbon $end): array
    {
        $memberTransactions = Transaction::query()
            ->whereHas('user', fn (Builder $query) => $query->where('role', 'membre'))
            ->where('created_at', '>=', $start->toDateString())
            ->where('created_at', '<', $end->copy()->addDay()->toDateString());

        $deposits = $this->moneyTotals(
            (clone $memberTransactions)->whereIn('type', self::DEPOSIT_TYPES)
        );
        $withdrawals = $this->moneyTotals(
            (clone $memberTransactions)->whereIn('type', self::WITHDRAWAL_TYPES)
        );

        return [
            'deposits' => $deposits,
            'withdrawals' => $withdrawals,
            'net' => $this->subtractMoney($deposits, $withdrawals),
        ];
    }

    private function grantedCredits(Carbon $start, Carbon $end): array
    {
        $credits = Credit::query()
            ->with('user:id,code,name,postnom,prenom')
            // start_date is the first repayment date; created_at records the grant.
            ->where('created_at', '>=', $start->toDateString())
            ->where('created_at', '<', $end->copy()->addDay()->toDateString())
            ->orderBy('created_at')
            ->get();

        return [
            'items' => $credits,
            'count' => $this->countsByCurrency($credits, 'currency'),
            'amount_total' => $this->sumByCurrency($credits, 'amount'),
            'fees_total' => $this->creditFeesByCurrency($credits),
            'mutuelle_total' => $this->sumByCurrency($credits, 'mutuelle'),
        ];
    }

    /**
     * Crédits en retard à la fin de la période (ou aujourd'hui si elle n'est pas terminée).
     * Une échéance payée depuis compte encore comme en retard à cette date : sans cela, plus une
     * période est ancienne, moins elle aurait de retards, et la comparaison serait faussée.
     * Même règle que DecisionDashboardService::encoursAu.
     */
    private function overdueCredits(Carbon $end): array
    {
        $asOf = $end->copy()->min(now()->endOfDay());
        $day = $asOf->toDateString();
        $unpaidAtDate = fn ($query) => $query->where(fn ($q) => $q
            ->where('is_paid', false)
            ->orWhereRaw('COALESCE(paid_date, DATE(updated_at)) > ?', [$day]));

        $credits = Credit::query()
            ->with([
                'user:id,code,name,postnom,prenom,telephone',
                'repayments' => $unpaidAtDate,
            ])
            // Un crédit soldé sans que ses échéances soient cochées n'est plus en retard.
            ->where(fn (Builder $query) => $query
                ->where('is_paid', false)
                ->orWhereRaw('DATE(updated_at) > ?', [$day]))
            ->whereHas('repayments', function (Builder $query) use ($day, $unpaidAtDate) {
                $unpaidAtDate($query)->whereDate('due_date', '<', $day);
            })
            ->get();

        $details = $credits->map(function (Credit $credit) use ($asOf) {
            $overdueRepayments = $credit->repayments
                ->filter(fn (Repayment $repayment) => Carbon::parse($repayment->due_date)->lt($asOf));

            $maxDaysLate = (int) ($overdueRepayments
                ->map(fn (Repayment $repayment) => Carbon::parse($repayment->due_date)->diffInDays($asOf))
                ->max() ?? 0);

            return [
                'credit' => $credit,
                'days_late' => $maxDaysLate,
                'overdue_installments' => $overdueRepayments->count(),
                'remaining_principal' => $overdueRepayments->sum(fn (Repayment $repayment) => max(0, (float) ($repayment->principal_amount ?? $repayment->expected_amount) - (float) $repayment->paid_principal)),
                'remaining_interest' => $overdueRepayments->sum(fn (Repayment $repayment) => max(0, (float) ($repayment->interest_amount ?? 0) - (float) $repayment->paid_interest)),
                'remaining_penalty' => $overdueRepayments->sum(fn (Repayment $repayment) => max(0, (float) $repayment->penalty - (float) $repayment->paid_penalty)),
            ];
        })->values();

        return [
            'items' => $details,
            'count' => $this->countDetailsByCurrency($details),
            'over_30_count' => $this->countDetailsByCurrency($details->filter(fn (array $row) => $row['days_late'] > 30)),
            'remaining_principal' => $this->sumDetailsByCurrency($details, 'remaining_principal'),
            'remaining_interest' => $this->sumDetailsByCurrency($details, 'remaining_interest'),
            'remaining_penalty' => $this->sumDetailsByCurrency($details, 'remaining_penalty'),
        ];
    }

    private function repayments(Carbon $start, Carbon $end): array
    {
        $repayments = Repayment::query()
            ->with('credit:id,currency,user_id')
            ->where('is_paid', true)
            ->where('paid_date', '>=', $start->toDateString())
            ->where('paid_date', '<', $end->copy()->addDay()->toDateString())
            ->get();

        return [
            'count' => $this->countRepaymentsByCurrency($repayments),
            'paid_total' => $this->sumRepaymentsByCurrency($repayments, 'paid_amount'),
            'principal_total' => $this->sumRepaymentsByCurrency($repayments, 'paid_principal'),
            'interest_total' => $this->sumRepaymentsByCurrency($repayments, 'paid_interest'),
            'penalty_total' => $this->sumRepaymentsByCurrency($repayments, 'paid_penalty'),
        ];
    }

    private function moneyTotals(Builder $query): array
    {
        $totals = $query
            ->selectRaw('currency, SUM(amount) as total')
            ->groupBy('currency')
            ->pluck('total', 'currency')
            ->map(fn ($value) => (float) $value)
            ->toArray();

        return $this->withCurrencies($totals);
    }

    private function sumByCurrency(Collection $rows, string $field): array
    {
        $totals = [];
        foreach (self::CURRENCIES as $currency) {
            $totals[$currency] = (float) $rows
                ->where('currency', $currency)
                ->sum(fn ($row) => (float) ($row->{$field} ?? 0));
        }

        return $totals;
    }

    private function creditFeesByCurrency(Collection $credits): array
    {
        $totals = [];
        foreach (self::CURRENCIES as $currency) {
            // frais_credit stores the percentage applied to the granted principal.
            $totals[$currency] = (float) $credits
                ->where('currency', $currency)
                ->sum(fn (Credit $credit) => round((float) $credit->amount * (float) $credit->frais_credit / 100, 2));
        }

        return $totals;
    }

    private function countsByCurrency(Collection $rows, string $field): array
    {
        $counts = [];
        foreach (self::CURRENCIES as $currency) {
            $counts[$currency] = $rows->where($field, $currency)->count();
        }

        return $counts;
    }

    private function countRepaymentsByCurrency(Collection $repayments): array
    {
        $counts = ['CDF' => 0, 'USD' => 0];
        foreach ($repayments as $repayment) {
            $currency = $repayment->credit->currency ?? null;
            if (isset($counts[$currency])) {
                $counts[$currency]++;
            }
        }

        return $counts;
    }

    private function sumRepaymentsByCurrency(Collection $repayments, string $field): array
    {
        $totals = ['CDF' => 0.0, 'USD' => 0.0];
        foreach ($repayments as $repayment) {
            $currency = $repayment->credit->currency ?? null;
            if (isset($totals[$currency])) {
                $totals[$currency] += (float) ($repayment->{$field} ?? 0);
            }
        }

        return $totals;
    }

    private function countDetailsByCurrency(Collection $details): array
    {
        $counts = ['CDF' => 0, 'USD' => 0];
        foreach ($details as $detail) {
            $currency = $detail['credit']->currency ?? null;
            if (isset($counts[$currency])) {
                $counts[$currency]++;
            }
        }

        return $counts;
    }

    private function sumDetailsByCurrency(Collection $details, string $field): array
    {
        $totals = ['CDF' => 0.0, 'USD' => 0.0];
        foreach ($details as $detail) {
            $currency = $detail['credit']->currency ?? null;
            if (isset($totals[$currency])) {
                $totals[$currency] += (float) ($detail[$field] ?? 0);
            }
        }

        return $totals;
    }

    private function subtractMoney(array $left, array $right): array
    {
        return [
            'CDF' => ($left['CDF'] ?? 0) - ($right['CDF'] ?? 0),
            'USD' => ($left['USD'] ?? 0) - ($right['USD'] ?? 0),
        ];
    }

    private function addMoney(array ...$items): array
    {
        $totals = ['CDF' => 0.0, 'USD' => 0.0];

        foreach ($items as $item) {
            foreach (self::CURRENCIES as $currency) {
                $totals[$currency] += (float) ($item[$currency] ?? 0);
            }
        }

        return $totals;
    }

    private function profitability(array $data): array
    {
        $products = [
            'membership_cards' => $data['membership_cards']['price_total'],
            'retenu_mise' => $data['retenu_mise'],
            'mutuelle_credit' => $data['granted_credits']['mutuelle_total'],
            'credit_fees' => $data['granted_credits']['fees_total'],
            'adhesion_member' => $data['adhesion_member'],
            'interet_credit' => $data['interet_credit'],
        ];

        $productTotals = $this->addMoney(...array_values($products));

        return [
            'products' => $products,
            'products_total' => $productTotals,
            'charges_total' => $data['charges'],
            'net_profit' => $this->subtractMoney($productTotals, $data['charges']),
        ];
    }

    private function withCurrencies(array $totals): array
    {
        return [
            'CDF' => (float) ($totals['CDF'] ?? 0),
            'USD' => (float) ($totals['USD'] ?? 0),
        ];
    }

    private function variations(array $current, array $previous): array
    {
        return [
            'new_clients_total' => $this->percentChange($current['new_clients']['total'], $previous['new_clients']['total']),
            'new_clients_men' => $this->percentChange($current['new_clients']['men'], $previous['new_clients']['men']),
            'new_clients_women' => $this->percentChange($current['new_clients']['women'], $previous['new_clients']['women']),
            'membership_cards_count' => $this->currencyPercentChange($current['membership_cards']['count'], $previous['membership_cards']['count']),
            'membership_cards_price_total' => $this->currencyPercentChange($current['membership_cards']['price_total'], $previous['membership_cards']['price_total']),
            'retenu_mise' => $this->currencyPercentChange($current['retenu_mise'], $previous['retenu_mise']),
            'deposits' => $this->currencyPercentChange($current['deposits_withdrawals']['deposits'], $previous['deposits_withdrawals']['deposits']),
            'withdrawals' => $this->currencyPercentChange($current['deposits_withdrawals']['withdrawals'], $previous['deposits_withdrawals']['withdrawals']),
            'net' => $this->currencyPercentChange($current['deposits_withdrawals']['net'], $previous['deposits_withdrawals']['net']),
            'granted_credits' => $this->currencyPercentChange($current['granted_credits']['amount_total'], $previous['granted_credits']['amount_total']),
            'credit_fees' => $this->currencyPercentChange($current['granted_credits']['fees_total'], $previous['granted_credits']['fees_total']),
            'mutuelle_credit' => $this->currencyPercentChange($current['granted_credits']['mutuelle_total'], $previous['granted_credits']['mutuelle_total']),
            'repayments' => $this->currencyPercentChange($current['repayments']['paid_total'], $previous['repayments']['paid_total']),
            'adhesion_member' => $this->currencyPercentChange($current['adhesion_member'], $previous['adhesion_member']),
            'interet_credit' => $this->currencyPercentChange($current['interet_credit'], $previous['interet_credit']),
            'charges' => $this->currencyPercentChange($current['charges'], $previous['charges']),
            'granted_credits_count' => $this->currencyPercentChange($current['granted_credits']['count'], $previous['granted_credits']['count']),
            'overdue_credits' => $this->currencyPercentChange($current['overdue_credits']['count'], $previous['overdue_credits']['count']),
            'overdue_credits_over_30' => $this->currencyPercentChange($current['overdue_credits']['over_30_count'], $previous['overdue_credits']['over_30_count']),
            'profitability_products' => $this->currencyPercentChange($current['profitability']['products_total'], $previous['profitability']['products_total']),
            'profitability_charges' => $this->currencyPercentChange($current['profitability']['charges_total'], $previous['profitability']['charges_total']),
            'profitability_net_profit' => $this->currencyPercentChange($current['profitability']['net_profit'], $previous['profitability']['net_profit']),
        ];
    }

    private function currencyPercentChange(array $current, array $previous): array
    {
        return [
            'CDF' => $this->percentChange($current['CDF'] ?? 0, $previous['CDF'] ?? 0),
            'USD' => $this->percentChange($current['USD'] ?? 0, $previous['USD'] ?? 0),
        ];
    }

    private function percentChange(float|int $current, float|int $previous): ?float
    {
        if ((float) $previous === 0.0) {
            return (float) $current === 0.0 ? 0.0 : null;
        }

        return round((($current - $previous) / abs($previous)) * 100, 1);
    }

    private function businessDays(Carbon $start, Carbon $end): int
    {
        $days = 0;
        $cursor = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();

        while ($cursor->lte($last)) {
            if (!$cursor->isSunday()) {
                $days++;
            }
            $cursor->addDay();
        }

        return $days;
    }

    private function periodLabel(Carbon $start, Carbon $end): string
    {
        return 'Du ' . $start->format('d/m/Y') . ' au ' . $end->format('d/m/Y');
    }

    private function isMale(?string $value): bool
    {
        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['m', 'male', 'masculin', 'homme', 'h'], true);
    }

    private function isFemale(?string $value): bool
    {
        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['f', 'female', 'feminin', 'féminin', 'femme'], true);
    }
}
