<?php

namespace App\Http\Resources\Api\V1\Client;

use App\Models\Repayment;
use App\Support\CreditSituation;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un crédit du membre, avec ses chiffres clés.
 * L'échéancier complet n'est ajouté que sur la page de détail (withSchedule()).
 *
 * @mixin \App\Models\Credit
 */
class CreditResource extends JsonResource
{
    private const METHOD_LABELS = [
        'degressif' => 'Dégressif',
        'constant' => 'Constant',
    ];

    private const FREQUENCY_LABELS = [
        'daily' => 'Quotidien',
        'weekly' => 'Hebdomadaire',
        'monthly' => 'Mensuel',
    ];

    private bool $withSchedule = false;

    public function withSchedule(): static
    {
        $this->withSchedule = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $summary = CreditSituation::summary($this->resource);

        return [
            'id' => $this->id,
            'status' => $this->is_paid ? 'paid' : 'active',
            'status_label' => $this->is_paid ? 'Remboursé' : 'En cours',
            'currency' => $this->currency,
            'amount' => Money::format($this->amount),
            'interest_rate' => Money::format($this->interest_rate), // en %
            'method' => $this->credit_type,
            'method_label' => self::METHOD_LABELS[$this->credit_type] ?? ucfirst((string) $this->credit_type),
            'frequency' => $this->repayment_type,
            'frequency_label' => self::FREQUENCY_LABELS[$this->repayment_type] ?? ucfirst((string) $this->repayment_type),
            'installments' => (int) $this->installments,
            'start_date' => Carbon::parse($this->start_date)->toDateString(),
            'end_date' => Carbon::parse($this->due_date)->toDateString(),
            'fees' => [
                'credit_fee' => Money::format($this->frais_credit),
                'mutuelle' => Money::format($this->mutuelle),
            ],

            // Agent qui suit le crédit : le client sait qui contacter
            'agent' => $this->agent ? [
                'full_name' => trim("{$this->agent->name} {$this->agent->postnom}"),
                'telephone' => $this->agent->telephone,
            ] : null,

            'summary' => [
                'total_paid' => Money::format($summary['total_paid']),
                'remaining' => Money::format($summary['remaining']),
                'penalties_due' => Money::format($summary['penalties_due']),
                'installments_total' => $summary['installments_total'],
                'installments_paid' => $summary['installments_paid'],
                'overdue_count' => $summary['overdue_count'],
                'overdue_amount' => Money::format($summary['overdue_amount']),
                'next_due' => $summary['next_due'] ? [
                    'date' => $summary['next_due']['date'],
                    'amount' => Money::format($summary['next_due']['amount']),
                    'status' => $summary['next_due']['status'],
                ] : null,
            ],

            'schedule' => $this->when($this->withSchedule, fn () => CreditSituation::schedule($this->resource)
                ->map(fn (Repayment $r, int $i) => (new RepaymentResource($r))->number($i + 1)->toArray($request))
                ->all()),
        ];
    }
}
