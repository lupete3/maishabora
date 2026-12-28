<?php

namespace App\Models;

use App\Services\RemboursementsRecusService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Repayment extends Model
{
    /** @use HasFactory<\Database\Factories\RepaymentFactory> */
    use HasFactory;

    protected $fillable = [
        'credit_id', 'due_date', 'paid_date',
        'expected_amount', 'penalty', 'total_due',
        'paid_amount', 'is_paid',
        'principal_amount', 'interest_amount',
        'paid_principal', 'paid_interest', 'paid_penalty',
        'last_penalty_calculation_date'
    ];

    protected $casts = [
        'due_date' => 'date',
        'last_penalty_calculation_date' => 'date',
    ];

    protected static function booted(): void
    {
        $noter = fn (self $echeance) => app(RemboursementsRecusService::class)->noter($echeance);
        static::created($noter);
        static::updated($noter);
    }

    public function credit()
    {
        return $this->belongsTo(Credit::class);
    }
}
