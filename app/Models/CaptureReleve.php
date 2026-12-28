<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Montant constaté hors de l'application (argent compté, banque, mobile money). */
class CaptureReleve extends Model
{
    public const NATURES = [
        'caisse_centrale' => 'Caisse centrale comptée',
        'caisse_agent' => 'Caisse d\'agent comptée',
        'banque' => 'Compte bancaire',
        'mobile_money' => 'Mobile money',
    ];

    public $timestamps = false;

    protected $table = 'capture_releves';

    protected $guarded = ['id'];

    protected $casts = ['montant' => 'float', 'saisi_a' => 'datetime', 'annule_a' => 'datetime'];
}
