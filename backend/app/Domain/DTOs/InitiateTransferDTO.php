<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

readonly class InitiateTransferDTO
{
    public function __construct(
        public int|string $itemId,
        public int|string|null $originBranchId,
        public int|string $destinationBranchId,
        public ?string $reason = null
    ) {}
}
