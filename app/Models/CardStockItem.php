<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CardStockItem extends Model
{
    protected $guarded = ['id'];

    public function batch()
    {
        return $this->belongsTo(CardBatch::class, 'card_batch_id');
    }

    public function collector()
    {
        return $this->belongsTo(User::class, 'collector_id');
    }

    public function sale()
    {
        return $this->hasOne(MembershipCard::class)->withoutGlobalScope('not_cancelled');
    }

    public function cancelledSales()
    {
        // Les ventes annulees restent accessibles apres reaffectation ou nouvelle vente.
        return $this->hasMany(MembershipCard::class, 'archived_card_stock_item_id')
            ->withoutGlobalScope('not_cancelled')->whereNotNull('cancelled_at');
    }

    public function movements()
    {
        return $this->hasMany(CardStockMovement::class);
    }

    /**
     * Code final du carnet : numéro imprimé + code généré (ex. 3001/EP-2612-0001).
     * Un carnet simple n'a pas de numéro imprimé : son code généré suffit.
     */
    public function getReferenceAttribute(): string
    {
        if ($this->printed_number && $this->code) {
            return $this->printed_number.'/'.$this->code;
        }

        return $this->code ?? $this->printed_number ?? (string) $this->id;
    }
}
