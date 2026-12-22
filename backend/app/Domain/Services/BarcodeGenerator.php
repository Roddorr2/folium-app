<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Models\Item;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BarcodeGenerator
{
    public const DEFAULT_PREFIX = 'FOL';

    /**
     * Generate N sequential, guaranteed-unique barcodes (RF1.3 / US2-02).
     * Must be called inside an active database transaction for race-free allocation.
     *
     * @return array<int, string>
     */
    public function generateBatch(int $quantity, string $prefix = self::DEFAULT_PREFIX): array
    {
        if ($quantity < 1 || $quantity > 50) {
            throw new InvalidArgumentException('La cantidad de códigos de barras a generar debe estar entre 1 y 50.');
        }

        $cleanPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($prefix)) ?: self::DEFAULT_PREFIX);
        $cleanPrefix = substr($cleanPrefix, 0, 12);
        $pattern = $cleanPrefix.'-';

        $existingBarcodes = DB::table('items')
            ->where('barcode', 'like', $pattern.'%')
            ->lockForUpdate()
            ->pluck('barcode')
            ->all();

        $maxSequence = 0;
        $existingLookup = [];
        foreach ($existingBarcodes as $code) {
            $codeStr = (string) $code;
            $existingLookup[$codeStr] = true;
            $suffix = substr($codeStr, strlen($pattern));
            if (ctype_digit($suffix)) {
                $num = (int) $suffix;
                if ($num > $maxSequence) {
                    $maxSequence = $num;
                }
            }
        }

        $generated = [];
        $cursor = $maxSequence;

        while (count($generated) < $quantity) {
            $cursor++;
            $candidate = sprintf('%s-%06d', $cleanPrefix, $cursor);
            if (! isset($existingLookup[$candidate]) && ! Item::where('barcode', $candidate)->exists()) {
                $existingLookup[$candidate] = true;
                $generated[] = $candidate;
            }
        }

        return $generated;
    }

    public function generateSingle(string $prefix = self::DEFAULT_PREFIX): string
    {
        return $this->generateBatch(1, $prefix)[0];
    }
}
