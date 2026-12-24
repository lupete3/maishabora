<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Téléphone d'un membre, avec son adresse Firebase (FCM).
 */
class MobileDevice extends Model
{
    protected $fillable = ['user_id', 'access_token_id', 'fcm_token_hash', 'fcm_token', 'platform'];

    /**
     * Téléphones encore connectés. Une déconnexion, un changement de mot de
     * passe ou une désactivation en agence supprime le jeton de connexion :
     * le téléphone ne reçoit alors plus rien.
     */
    public function scopeConnected(Builder $query): void
    {
        $query->whereIn('access_token_id', PersonalAccessToken::query()
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->select('id'));
    }
}
