<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

interface BarcodeRepositoryInterface
{
    /**
     * Return all existing barcodes matching the given prefix pattern (e.g. "FOL-"),
     * acquiring a write lock when inside an active transaction.
     *
     * @return array<int, string>
     */
    public function findBarcodesByPrefixForUpdate(string $prefixPattern): array;

    /**
     * Check whether the exact barcode is already persisted.
     */
    public function barcodeExists(string $barcode): bool;
}
