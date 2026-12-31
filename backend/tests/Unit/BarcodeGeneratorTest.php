<?php

declare(strict_types=1);

use App\Domain\Contracts\BarcodeRepositoryInterface;
use App\Domain\Services\BarcodeGenerator;

function makeInMemoryBarcodeRepo(array $existing = [], array $extraTaken = []): BarcodeRepositoryInterface
{
    return new class($existing, $extraTaken) implements BarcodeRepositoryInterface
    {
        /**
         * @param  array<int, string>  $existing
         * @param  array<int, string>  $extraTaken
         */
        public function __construct(
            private array $existing,
            private array $extraTaken,
        ) {}

        public function findBarcodesByPrefixForUpdate(string $prefixPattern): array
        {
            return array_values(array_filter(
                $this->existing,
                static fn (string $code): bool => str_starts_with($code, $prefixPattern)
            ));
        }

        public function barcodeExists(string $barcode): bool
        {
            return in_array($barcode, $this->existing, true)
                || in_array($barcode, $this->extraTaken, true);
        }
    };
}

test('generates sequential barcodes starting after highest existing numeric suffix', function () {
    $generator = new BarcodeGenerator(makeInMemoryBarcodeRepo([
        'FOL-000001',
        'FOL-000005',
        'FOL-LEGACY',
        'OTR-000099',
    ]));

    expect($generator->generateBatch(3))->toBe([
        'FOL-000006',
        'FOL-000007',
        'FOL-000008',
    ]);
});

test('skips barcodes reported as existing by repository and normalizes prefix', function () {
    $generator = new BarcodeGenerator(makeInMemoryBarcodeRepo(
        existing: ['LIB-000002'],
        extraTaken: ['LIB-000003'],
    ));

    expect($generator->generateBatch(2, ' lib- '))->toBe([
        'LIB-000004',
        'LIB-000005',
    ]);
});

test('generates a single barcode and rejects out-of-range quantities', function () {
    $generator = new BarcodeGenerator(makeInMemoryBarcodeRepo());

    expect($generator->generateSingle())->toBe('FOL-000001');
    expect(fn () => $generator->generateBatch(0))->toThrow(InvalidArgumentException::class);
    expect(fn () => $generator->generateBatch(51))->toThrow(InvalidArgumentException::class);
});
