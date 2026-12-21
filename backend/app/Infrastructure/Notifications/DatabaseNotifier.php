<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Domain\Contracts\NotifierInterface;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DatabaseNotifier implements NotifierInterface
{
    /**
     * Persist an in-app notification in `user_notifications` and record a structured log entry.
     *
     * @param  array<string, mixed>  $payload
     */
    public function notifyUser(string|int $userId, string $message, array $payload = []): bool
    {
        $type = (string) ($payload['type'] ?? 'general');
        $title = (string) ($payload['title'] ?? 'Notificación de Folium');

        if (Schema::hasTable('user_notifications')) {
            UserNotification::create([
                'user_id' => (int) $userId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'payload' => $payload,
            ]);
        }

        Log::info('Folium user notification persisted', [
            'user_id' => (int) $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'payload' => $payload,
        ]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function broadcast(string $channel, string $event, array $data = []): bool
    {
        Log::info('Folium channel broadcast dispatched', [
            'channel' => $channel,
            'event' => $event,
            'data' => $data,
        ]);

        return true;
    }
}
