<?php

namespace App\Livewire\Credit;

use Livewire\Component;
use App\Helpers\UserLogHelper;
use App\Models\User;
use App\Models\Credit;
use App\Models\Repayment;
use App\Services\RepaymentClosureService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ClientCreditSituation extends Component
{
    public $user;
    public $selectedRepayments = [];
    public $selectedCreditId;
    public $selectedCredit;
    public $paidTotal = 0;
    public $remaining = 0;
    public $selectedRepaymentEdit = [];
    public $edit_due_date;
    public $edit_paid_date;
    public $edit_expected_amount;
    public $edit_penalty;
    public $edit_total_due;

    // Clôture d'une échéance sur décision de la gérance (pénalité annulée)
    public $closureRepaymentId;
    public $closureApercu = [];
    public $closure_date;
    public $closure_reason = '';

    public function mount($userId)
    {
        $this->user = User::with(['credits.repayments'])->findOrFail($userId);
    }

    /** Ouvre la confirmation avec l'aperçu chiffré de la clôture. */
    public function prepareClosure($repaymentId, RepaymentClosureService $closures)
    {
        Gate::authorize('cloturer-echeance-credit');

        $repayment = Repayment::findOrFail($repaymentId);
        $this->closureRepaymentId = $repayment->id;
        $this->closureApercu = $closures->apercu($repayment);
        $this->closure_date = now()->toDateString();
        $this->closure_reason = '';
        $this->resetErrorBag();
        // Deux fenêtres Bootstrap superposées se gênent (la seconde reste derrière) :
        // on masque la liste des remboursements, puis on ouvre la confirmation.
        $this->dispatch('closeModal', name: 'repaymentsModal');
        $this->dispatch('openModal', name: 'closeRepaymentModal');
    }

    public function confirmClosure(RepaymentClosureService $closures)
    {
        Gate::authorize('cloturer-echeance-credit');

        $this->validate([
            'closure_date' => 'required|date|before_or_equal:today',
            'closure_reason' => 'required|string|min:5|max:500',
        ], [], ['closure_date' => 'date réelle du paiement', 'closure_reason' => 'motif']);

        $repayment = Repayment::findOrFail($this->closureRepaymentId);

        try {
            $repayment = $closures->cloturer($repayment, Carbon::parse($this->closure_date), trim($this->closure_reason), Auth::user());
        } catch (\RuntimeException $e) {
            notyf()->error($e->getMessage());

            return;
        }

        UserLogHelper::log_user_activity(
            action: 'Cloture_echeance_credit',
            description: "Clôture de l'échéance n°{$repayment->id} du crédit #{$repayment->credit_id} ({$this->user->code}) sur décision de la gérance : "
                . "pénalité annulée {$repayment->closure_penalty_cancelled}, reportée {$repayment->closure_reallocated}, payée le {$this->closure_date}. Motif : {$repayment->closure_reason}",
        );

        notyf()->success($repayment->credit->fresh()->is_paid
            ? "Échéance clôturée. C'était la dernière : le crédit est marqué payé."
            : 'Échéance clôturée.');

        $this->dispatch('closeModal', name: 'closeRepaymentModal');
        $this->refreshAfterClosure($repayment->credit_id);
    }

    public function cancelClosure($repaymentId, RepaymentClosureService $closures)
    {
        Gate::authorize('cloturer-echeance-credit');

        try {
            $repayment = $closures->annuler(Repayment::findOrFail($repaymentId), Auth::user());
        } catch (\RuntimeException $e) {
            notyf()->error($e->getMessage());

            return;
        }

        UserLogHelper::log_user_activity(
            action: 'Annulation_cloture_echeance',
            description: "Annulation de la clôture de l'échéance n°{$repayment->id} du crédit #{$repayment->credit_id} ({$this->user->code}) : valeurs d'origine rétablies.",
        );

        notyf()->success("Clôture annulée : l'échéance est revenue à son état d'origine.");
        $this->refreshAfterClosure($repayment->credit_id);
    }

    public function closeClosureModal()
    {
        // Retour à la liste des remboursements du même crédit
        $this->dispatch('closeModal', name: 'closeRepaymentModal');
        $this->dispatch('openModal', name: 'repaymentsModal');
    }

    private function refreshAfterClosure(int $creditId): void
    {
        $this->user = User::with(['credits.repayments'])->findOrFail($this->user->id);
        $this->showRepayments($creditId);
    }

    public function closeRepaymentsModal()
    {
        $this->dispatch('closeModal', name: 'repaymentsModal');
    }

    public function closeRepaymentsEditModal()
    {
        $this->dispatch('closeModal', name: 'editRepaymentModal');
    }

    public function showRepayments($creditId)
    {
        $credit = Credit::with('repayments')->findOrFail($creditId);

        $this->selectedCreditId = $creditId;
        $this->selectedCredit = $credit;
        $this->paidTotal = $credit->repayments->sum('paid_amount');
        $this->remaining = max(0.0, $credit->repayments->sum(fn ($repayment) => floatval($repayment->total_due) - floatval($repayment->paid_amount)));

        $this->selectedRepayments = $credit->repayments->map(function ($repayment) {
            $daysLate = 0;
            if (!$repayment->is_paid && $repayment->due_date < now()) {
                $daysLate = intval(Carbon::parse($repayment->due_date)->diffInDays(now()));
            } elseif ($repayment->is_paid && $repayment->paid_date && $repayment->paid_date > $repayment->due_date) {
                $daysLate = intval(Carbon::parse($repayment->due_date)->diffInDays($repayment->paid_date));
            }

            return [
                'id' => $repayment->id,
                'due_date' => $repayment->due_date,
                'expected_amount' => $repayment->expected_amount,
                'paid_amount' => $repayment->paid_amount,
                'penalty' => $repayment->penalty,
                'total_due' => $repayment->total_due,
                'is_paid' => $repayment->is_paid,
                'paid_date' => $repayment->paid_date,
                'days_late' => $daysLate,
                'principal_amount' => floatval($repayment->principal_amount ?? $repayment->expected_amount),
                'interest_amount' => floatval($repayment->interest_amount ?? 0),
                'paid_principal' => floatval($repayment->paid_principal),
                'paid_interest' => floatval($repayment->paid_interest),
                'paid_penalty' => floatval($repayment->paid_penalty),
            ];
        })->toArray();

        $this->dispatch('openModal', name: 'repaymentsModal');

    }

    public function showEditRepaymentMaodal($repaymentId)
    {
        $repayment = Repayment::findOrFail($repaymentId);
        $this->selectedRepaymentEdit = $repayment;
        $this->edit_due_date = \Carbon\Carbon::parse($repayment->due_date)->format('Y-m-d');
        $this->edit_paid_date = \Carbon\Carbon::parse($repayment->paid_date)->format('Y-m-d');
        $this->edit_expected_amount = $repayment->expected_amount;
        $this->edit_penalty = $repayment->penalty;
        $this->edit_total_due = $repayment->total_due;
        $this->dispatch('openModal', name: 'editRepaymentModal');
    }

    public function updateRepayment($repaymentId)
    {
        $repayment = Repayment::findOrFail($repaymentId);

        $this->validate([
            'edit_due_date' => 'required|date',
            'edit_paid_date' => 'nullable|date',
            'edit_expected_amount' => 'required|numeric|min:0',
            'edit_penalty' => 'nullable|numeric|min:0',
            'edit_total_due' => 'nullable|numeric|min:0',
        ]);

        $repayment->update([
            'due_date' => $this->edit_due_date,
            'paid_date' => $this->edit_paid_date,
            'expected_amount' => $this->edit_expected_amount,
            'penalty' => $this->edit_penalty,
            'total_due' => (float)$this->edit_expected_amount + (float)$this->edit_penalty,
        ]);

        notyf()->success("Remboursement mis à jour avec succès.");

        // Refresh the selected repayments after update
        $this->showRepayments($repayment->credit_id);

        $this->closeRepaymentsEditModal();
    }

    public function render()
    {
        $credits = $this->user->credits->map(function ($credit) {
            $totalPaid = $credit->repayments->sum('paid_amount');
            $penalties = $credit->repayments->sum('penalty');
            
            // Le montant restant est la somme des restants dus par échéance (total_due - paid_amount)
            $remaining = $credit->repayments->sum(fn($r) => max(0.0, floatval($r->total_due) - floatval($r->paid_amount)));

            $lateCount = $credit->repayments->where('is_paid', false)
                ->where('due_date', '<', now())
                ->count();

            return [
                'id' => $credit->id,
                'amount' => $credit->amount,
                'currency' => $credit->currency,
                'interest_rate' => $credit->interest_rate,
                'start_date' => $credit->start_date,
                'due_date' => $credit->due_date,
                'total_paid' => $totalPaid,
                'remaining' => $remaining,
                'penalties' => $penalties,
                'late_count' => $lateCount,
                'is_paid' => $credit->is_paid,
            ];
        });

        return view('livewire.credit.client-credit-situation', [
            'credits' => $credits,
        ]);
    }
}


