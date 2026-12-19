<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Domain\Contracts\NotifierInterface;
use Illuminate\Support\Facades\Log;

class LogNotifier implements NotifierInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function notifyUser(string|int $userId, string $message, array $payload = []): bool
    {
        Log::info('Folium user notification dispatched', [
            'user_id' => $userId,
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
