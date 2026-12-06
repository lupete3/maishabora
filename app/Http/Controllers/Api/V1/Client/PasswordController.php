<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Client\ChangePasswordRequest;
use App\Http\Resources\Api\V1\Client\ClientProfileResource;
use App\Services\ClientTokenIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class PasswordController extends Controller
{
    /**
     * PUT /api/v1/client/password
     *
     * Accessible avec un jeton limité (premier changement obligatoire)
     * comme avec un jeton complet (changement volontaire).
     */
    public function update(ChangePasswordRequest $request, ClientTokenIssuer $tokens): JsonResponse
    {
        $user = $request->user();

        // 1. Code provisoire expiré : le membre doit repasser en agence
        if ($user->temporaryPasswordExpired()) {
            $user->currentAccessToken()->delete();

            return response()->json([
                'code' => 'temporary_password_expired',
                'message' => 'Votre code provisoire a expiré. Demandez-en un nouveau à votre agence.',
            ], 403);
        }

        // 2. Vérifie le mot de passe actuel (ou le code provisoire)
        if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
            return response()->json([
                'code' => 'invalid_current_password',
                'message' => 'Mot de passe actuel incorrect.',
                'errors' => ['current_password' => ['Mot de passe actuel incorrect.']],
            ], 422);
        }

        $deviceName = $user->currentAccessToken()->name;

        // 3. Enregistre le nouveau mot de passe et déconnecte TOUS les appareils
        DB::transaction(function () use ($user, $request) {
            $user->forceFill([
                'password' => Hash::make($request->string('password')->toString()),
                'must_change_password' => false,
                'temporary_password_expires_at' => null,
            ])->saveQuietly();

            $user->tokens()->delete();
        });

        // 4. L'appareil actuel reçoit un nouveau jeton complet : le membre
        //    reste connecté et accède enfin à ses données.
        $token = $tokens->issue($user, $deviceName, fullAccess: true);

        Log::channel('daily')->warning('API mobile : mot de passe changé', [
            'user_id' => $user->id,
            'device' => $deviceName,
            'ip' => $request->ip(),
        ]);

        return response()->json(ClientTokenIssuer::payload($token) + [
            'message' => 'Mot de passe modifié avec succès.',
            'must_change_password' => false,
            'client' => new ClientProfileResource($user->fresh()->load('agent')),
        ]);
    }

    /**
     * POST /api/v1/client/password/confirm
     *
     * Vérifie le mot de passe du membre déjà connecté, sans rien modifier.
     * L'application l'appelle avant d'afficher les soldes : un téléphone
     * laissé déverrouillé ne suffit pas pour les voir.
     *
     * Protégé contre les essais en série par la route (throttle:5,1).
     */
    public function confirm(Request $request): JsonResponse
    {
        $request->validate(
            ['password' => ['required', 'string', 'max:64']],
            ['password.required' => 'Saisissez votre mot de passe.'],
        );

        $user = $request->user();

        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            Log::channel('daily')->warning('API mobile : confirmation du mot de passe refusée', [
                'user_id' => $user->id,
                'device' => $user->currentAccessToken()->name,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'code' => 'invalid_password',
                'message' => 'Mot de passe incorrect.',
                'errors' => ['password' => ['Mot de passe incorrect.']],
            ], 422);
        }

        return response()->json(['confirmed' => true]);
    }
}
