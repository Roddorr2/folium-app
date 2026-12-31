<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Contracts\BarcodeRepositoryInterface;
use App\Models\Item;
use Illuminate\Support\Facades\DB;

class EloquentBarcodeRepository implements BarcodeRepositoryInterface
{
    /**
     * @return array<int, string>
     */
    public function findBarcodesByPrefixForUpdate(string $prefixPattern): array
    {
        return DB::table('items')
            ->where('barcode', 'like', $prefixPattern.'%')
            ->lockForUpdate()
            ->pluck('barcode')
            ->map(static fn (mixed $code): string => (string) $code)
            ->all();
    }

    public function barcodeExists(string $barcode): bool
    {
        return Item::where('barcode', $barcode)->exists();
    }
}
