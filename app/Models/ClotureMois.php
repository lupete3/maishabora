<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Clôture d'un mois (à ne pas confondre avec Cloture, celle des caisses).
 * Une réouverture garde la ligne ; une nouvelle clôture en crée une autre.
 */
class ClotureMois extends Model
{
    public $timestamps = false;

    protected $table = 'clotures_mois';

    protected $guarded = ['id'];

    protected $casts = [
        'mois' => 'date',
        'chiffres' => 'array',
        'close_a' => 'datetime',
        'rouverte_a' => 'datetime',
    ];

    public function capture()
    {
        return $this->belongsTo(Capture::class);
    }

    public function scopeActives($query)
    {
        return $query->whereNull('rouverte_a');
    }
}
