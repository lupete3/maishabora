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
     * Enregistre l'identifiant Firebase (FID) du téléphone. À appeler après chaque
     * connexion et chaque changement de mot de passe : l'identifiant est lié au
     * jeton de connexion utilisé.
     */
    public function update(Request $request): Response
    {
        $data = $request->validate([
            'fid' => ['required', 'string', 'max:100'],
            'platform' => ['required', 'in:android,ios'],
        ]);

        $accessTokenId = $request->user()->currentAccessToken()->id;

        // Un même téléphone n'a qu'un identifiant : l'ancien est oublié
        MobileDevice::where('access_token_id', $accessTokenId)->delete();

        // Si un autre membre utilisait ce téléphone, il ne reçoit plus rien dessus
        MobileDevice::updateOrCreate(
            ['fid' => $data['fid']],
            ['user_id' => $request->user()->id, 'access_token_id' => $accessTokenId, 'platform' => $data['platform']],
        );

        return response()->noContent();
    }
}
