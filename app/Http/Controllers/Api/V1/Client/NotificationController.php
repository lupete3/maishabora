<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Client\MemberNotificationResource;
use App\Models\MemberNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    /**
     * GET /api/v1/client/notifications
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'between:1,50']]);

        $notifications = $this->own($request)
            ->latest('id')
            ->paginate($request->integer('per_page') ?: 20)
            ->withQueryString();

        return MemberNotificationResource::collection($notifications)
            ->additional(['unread_count' => $this->unreadCount($request)]);
    }

    /**
     * POST /api/v1/client/notifications/{id}/read
     */
    public function read(Request $request, int $id): JsonResponse
    {
        $notification = $this->own($request)->find($id);

        // Même réponse si elle appartient à un autre membre
        if (! $notification) {
            return response()->json([
                'code' => 'notification_not_found',
                'message' => 'Notification introuvable.',
            ], 404);
        }

        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json(['unread_count' => $this->unreadCount($request)]);
    }

    /**
     * POST /api/v1/client/notifications/read-all
     */
    public function readAll(Request $request): JsonResponse
    {
        $this->own($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }

    private function own(Request $request)
    {
        return MemberNotification::query()->where('user_id', $request->user()->id);
    }

    private function unreadCount(Request $request): int
    {
        return $this->own($request)->whereNull('read_at')->count();
    }
}
