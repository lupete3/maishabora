<?php

namespace App\Console\Commands;

use App\Models\Repayment;
use App\Services\MemberNotifier;
use Illuminate\Console\Command;

/**
 * Rappelle aux membres leurs échéances de crédit des 3 prochains jours.
 * Relancer la commande ne crée pas de doublon.
 */
class RemindUpcomingRepayments extends Command
{
    protected $signature = 'mobile:remind-repayments';

    protected $description = 'Notifie les membres dont une échéance de crédit approche';

    public function handle(MemberNotifier $notifier): int
    {
        Repayment::query()
            ->with('credit.user')
            ->where('is_paid', false)
            ->whereBetween('due_date', [today()->addDay()->toDateString(), today()->addDays(3)->toDateString()])
            ->whereHas('credit', fn ($q) => $q->where('is_paid', false))
            ->chunkById(200, fn ($repayments) => $repayments->each(
                fn (Repayment $repayment) => $notifier->repaymentDue($repayment)
            ));

        return self::SUCCESS;
    }
}
