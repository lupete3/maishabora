<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Photo datée de la situation (voir docs/captures-situation.md). Jamais modifiée après sa création. */
class Capture extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'date_situation' => 'date',
        'prise_a' => 'datetime',
        'taux_date' => 'datetime',
        'taux_usd_cdf' => 'float',
    ];

    public function indicateurs()
    {
        return $this->hasMany(CaptureIndicateur::class);
    }

    public function releves()
    {
        return $this->hasMany(CaptureReleve::class);
    }
}
