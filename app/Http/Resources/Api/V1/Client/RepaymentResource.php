<?php

namespace App\Http\Resources\Api\V1\Client;

use App\Support\CreditSituation;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une échéance de l'échéancier d'un crédit.
 *
 * Le motif d'une clôture par la gérance est une note interne : il n'est
 * pas envoyé, seule l'information « clôturée par la gérance » l'est.
 *
 * @mixin \App\Models\Repayment
 */
class RepaymentResource extends JsonResource
{
    /** Numéro de l'échéance dans le crédit (1, 2, 3…), fixé par CreditResource. */
    public ?int $number = null;

    public function number(int $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $status = CreditSituation::status($this->resource);
        $remaining = CreditSituation::remaining($this->resource);

        return [
            'id' => $this->id,
            'number' => $this->number,
            'due_date' => $this->due_date->toDateString(),
            'paid_date' => $this->paid_date ? Carbon::parse($this->paid_date)->toDateString() : null,
            'status' => $status,
            'status_label' => CreditSituation::statusLabel($status),
            'days_late' => CreditSituation::daysLate($this->resource),
            'closed_by_management' => $this->closed_at !== null,

            // Ce qui était dû : capital + intérêt (= expected), + pénalité (= total_due)
            'principal' => Money::format($this->principal_amount),
            'interest' => Money::format($this->interest_amount),
            'expected' => Money::format($this->expected_amount),
            'penalty' => Money::format($this->penalty),
            'total_due' => Money::format($this->total_due),

            'paid' => [
                'total' => Money::format($this->paid_amount),
                'principal' => Money::format($this->paid_principal),
                'interest' => Money::format($this->paid_interest),
                'penalty' => Money::format($this->paid_penalty),
            ],
            'remaining' => [
                'total' => Money::format($remaining['total']),
                'principal' => Money::format($remaining['principal']),
                'interest' => Money::format($remaining['interest']),
                'penalty' => Money::format($remaining['penalty']),
            ],
        ];
    }
}
