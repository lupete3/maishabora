<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\MobileDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeviceController extends Controller
{
    /**
     * PUT /api/v1/client/device
     *
     * Enregistre l'adresse Firebase du téléphone. À appeler après chaque
     * connexion et chaque changement de mot de passe : l'adresse est liée au
     * jeton de connexion utilisé.
     */
    public function update(Request $request): Response
    {
        $data = $request->validate([
            'fcm_token' => ['required', 'string', 'max:4096'],
            'platform' => ['required', 'in:android,ios'],
        ]);

        $accessTokenId = $request->user()->currentAccessToken()->id;

        // Un même téléphone n'a qu'une adresse : l'ancienne est oubliée
        MobileDevice::where('access_token_id', $accessTokenId)->delete();

        // Si un autre membre utilisait ce téléphone, il ne reçoit plus rien dessus
        MobileDevice::updateOrCreate(
            ['fcm_token_hash' => hash('sha256', $data['fcm_token'])],
            $data + ['user_id' => $request->user()->id, 'access_token_id' => $accessTokenId],
        );

        return response()->noContent();
    }
}
