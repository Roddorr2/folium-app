<?php

declare(strict_types=1);

namespace App\Domain\Events;

class ItemLostInTransitEvent
{
    public function __construct(
        public readonly string|int $transferId,
        public readonly string|int $itemId,
        public readonly string|int|null $affectedUserId,
        public readonly string|int $reportedByUserId,
        public readonly string $reason,
        public readonly string $reportedAt
    ) {}
}
