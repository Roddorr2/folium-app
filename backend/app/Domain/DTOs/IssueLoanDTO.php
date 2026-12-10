<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

readonly class IssueLoanDTO
{
    public function __construct(
        public string $barcode,
        public string $borrowerIdentifier
    ) {}
}
