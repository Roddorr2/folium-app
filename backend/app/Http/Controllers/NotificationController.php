<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * GET /api/v1/notifications - Fetch authenticated user's in-app notifications inbox.
     */
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        $notifications = UserNotification::select([
            'id',
            'user_id',
            'type',
            'title',
            'message',
            'payload',
            'read_at',
            'created_at',
        ])
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $unreadCount = UserNotification::where('user_id', $userId)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'status' => 'success',
            'unreadCount' => $unreadCount,
            'data' => NotificationResource::collection($notifications)->resolve($request),
        ]);
    }

    /**
     * POST /api/v1/notifications/{id}/read - Mark a single notification as read (owner-only).
     */
    public function markAsRead(Request $request, string|int $id): JsonResponse
    {
        $notification = UserNotification::where('id', (int) $id)
            ->where('user_id', (int) $request->user()->id)
            ->first();

        if (! $notification) {
            return response()->json([
                'status' => 'error',
                'code' => 'resource_not_found',
                'message' => 'Notificación no encontrada.',
            ], 404);
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json([
            'status' => 'updated',
            'data' => (new NotificationResource($notification))->resolve($request),
        ]);
    }

    /**
     * POST /api/v1/notifications/read-all - Mark all unread notifications for the authenticated user as read.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        UserNotification::where('user_id', (int) $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'status' => 'updated',
            'message' => 'Todas las notificaciones fueron marcadas como leídas.',
        ]);
    }
}
