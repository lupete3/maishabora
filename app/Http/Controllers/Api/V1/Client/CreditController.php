<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Client\CreditResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class CreditController extends Controller
{
    /**
     * GET /api/v1/client/credits?status=active|paid
     *
     * Crédits du membre connecté (credits.user_id = bénéficiaire) :
     * en cours d'abord, puis du plus récent au plus ancien.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'paid'])],
        ], [
            'status.in' => 'Le statut doit être « active » ou « paid ».',
        ]);

        $credits = $request->user()
            ->credits()                       // uniquement les crédits de CE membre
            ->with(['repayments', 'agent'])   // évite une requête par crédit
            ->when($validated['status'] ?? null, fn ($q, $status) => $q->where('is_paid', $status === 'paid'))
            ->orderBy('is_paid')              // en cours (0) avant remboursés (1)
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        return CreditResource::collection($credits);
    }

    /**
     * GET /api/v1/client/credits/{id}
     *
     * Détail d'un crédit avec son échéancier complet.
     */
    public function show(Request $request, int $credit): CreditResource|JsonResponse
    {
        // Recherche limitée aux crédits du membre : le crédit d'un autre
        // membre répond 404, comme un crédit qui n'existe pas.
        $model = $request->user()->credits()->with(['repayments', 'agent'])->find($credit);

        if (! $model) {
            return response()->json([
                'code' => 'credit_not_found',
                'message' => 'Crédit introuvable.',
            ], 404);
        }

        return (new CreditResource($model))->withSchedule();
    }
}
