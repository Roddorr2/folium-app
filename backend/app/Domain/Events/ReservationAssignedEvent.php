<?php

declare(strict_types=1);

namespace App\Domain\Events;

class ReservationAssignedEvent
{
    public function __construct(
        public readonly string|int $reservationId,
        public readonly string|int $workId,
        public readonly string|int $itemId,
        public readonly string|int $userId,
        public readonly string|int $pickupBranchId,
        public readonly string $expiresAt
    ) {}
}
