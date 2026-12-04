<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Domain\Exceptions\BorrowerIneligibleException;
use App\Domain\Exceptions\CirculationResourceNotFoundException;
use App\Domain\Exceptions\ItemNotAvailableException;
use App\Domain\Services\CirculationService;
use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CirculationServiceTest extends TestCase
{
    #[Test]
    public function it_issues_loan_for_available_item_and_transitions_status_to_loaned(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'CAS-N1',
                    'status' => 'available',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
            ],
            borrowers: [
                6 => [
                    'id' => 6,
                    'name' => 'Lector Prueba',
                    'suspended_until' => null,
                ],
            ]
        );

        $service = new CirculationService($repo, maxActiveLoans: 5, defaultLoanDays: 14);
        $now = new DateTimeImmutable('2026-12-03 10:00:00');

        $loan = $service->issueLoan('CAS-N1', 6, now: $now);

        $this->assertSame(10, $loan['item_id']);
        $this->assertSame('CAS-N1', $loan['barcode']);
        $this->assertSame(6, $loan['user_id']);
        $this->assertSame(1, $loan['checkout_branch_id']);
        $this->assertSame('2026-12-17', $loan['due_date']);
        $this->assertNull($loan['returned_at']);
        $this->assertSame('loaned', $loan['item_status']);
        $this->assertSame('loaned', $repo->items[10]['status']);
        $this->assertCount(1, $repo->loans);
    }

    #[Test]
    public function it_throws_not_found_when_barcode_does_not_exist(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [],
            borrowers: [6 => ['id' => 6, 'suspended_until' => null]]
        );
        $service = new CirculationService($repo);

        $this->expectException(CirculationResourceNotFoundException::class);

        try {
            $service->issueLoan('NO-EXISTE', 6);
        } finally {
            $this->assertCount(0, $repo->loans);
        }
    }

    #[Test]
    public function it_rejects_items_in_every_non_available_status(): void
    {
        foreach (['loaned', 'reserved', 'in_transit', 'lost'] as $status) {
            $repo = new InMemoryCirculationRepository(
                items: [
                    1 => [
                        'id' => 1,
                        'barcode' => "ITEM-{$status}",
                        'status' => $status,
                        'home_branch_id' => 1,
                        'current_branch_id' => 1,
                    ],
                ],
                borrowers: [6 => ['id' => 6, 'suspended_until' => null]]
            );

            $service = new CirculationService($repo);

            try {
                $service->issueLoan("ITEM-{$status}", 6);
                $this->fail("Expected ItemNotAvailableException for status {$status}");
            } catch (ItemNotAvailableException) {
                $this->assertSame($status, $repo->items[1]['status']);
                $this->assertCount(0, $repo->loans);
            }
        }
    }

    #[Test]
    public function it_throws_not_found_when_borrower_does_not_exist_without_mutating_item(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'CAS-N1',
                    'status' => 'available',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
            ],
            borrowers: []
        );
        $service = new CirculationService($repo);

        try {
            $service->issueLoan('CAS-N1', 9999);
            $this->fail('Expected CirculationResourceNotFoundException');
        } catch (CirculationResourceNotFoundException) {
            $this->assertSame('available', $repo->items[10]['status']);
            $this->assertCount(0, $repo->loans);
        }
    }

    #[Test]
    public function it_enforces_active_loan_limit_at_exact_boundary(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                1 => ['id' => 1, 'barcode' => 'B-1', 'status' => 'available', 'home_branch_id' => 1, 'current_branch_id' => 1],
                2 => ['id' => 2, 'barcode' => 'B-2', 'status' => 'available', 'home_branch_id' => 1, 'current_branch_id' => 1],
            ],
            borrowers: [
                6 => ['id' => 6, 'suspended_until' => null],
            ],
            loans: [
                ['id' => 101, 'item_id' => 90, 'user_id' => 6, 'returned_at' => null],
                ['id' => 102, 'item_id' => 91, 'user_id' => 6, 'returned_at' => null],
                ['id' => 103, 'item_id' => 92, 'user_id' => 6, 'returned_at' => '2026-11-01T10:00:00Z'],
            ]
        );

        $service = new CirculationService($repo, maxActiveLoans: 3, defaultLoanDays: 14);

        // 2 active loans (< 3) -> allowed
        $loan = $service->issueLoan('B-1', 6);
        $this->assertSame('loaned', $loan['item_status']);
        $this->assertSame('loaned', $repo->items[1]['status']);

        // Now 3 active loans (=== 3) -> rejected
        try {
            $service->issueLoan('B-2', 6);
            $this->fail('Expected BorrowerIneligibleException at active loan cap');
        } catch (BorrowerIneligibleException) {
            $this->assertSame('available', $repo->items[2]['status']);
            $this->assertCount(4, $repo->loans);
        }
    }

    #[Test]
    public function it_rejects_suspended_borrower_and_allows_expired_suspension(): void
    {
        $now = new DateTimeImmutable('2026-12-03 10:00:00');
        $repo = new InMemoryCirculationRepository(
            items: [
                1 => ['id' => 1, 'barcode' => 'B-1', 'status' => 'available', 'home_branch_id' => 1, 'current_branch_id' => 1],
                2 => ['id' => 2, 'barcode' => 'B-2', 'status' => 'available', 'home_branch_id' => 1, 'current_branch_id' => 1],
            ],
            borrowers: [
                6 => ['id' => 6, 'suspended_until' => '2026-12-10T23:59:59+00:00'],
                7 => ['id' => 7, 'suspended_until' => '2026-12-01T00:00:00+00:00'],
            ]
        );

        $service = new CirculationService($repo);

        // Actively suspended user -> rejected
        try {
            $service->issueLoan('B-1', 6, now: $now);
            $this->fail('Expected BorrowerIneligibleException for suspended user');
        } catch (BorrowerIneligibleException) {
            $this->assertSame('available', $repo->items[1]['status']);
            $this->assertCount(0, $repo->loans);
        }

        // Expired suspension -> allowed
        $loan = $service->issueLoan('B-2', 7, now: $now);
        $this->assertSame(7, $loan['user_id']);
        $this->assertSame('loaned', $repo->items[2]['status']);
    }

    #[Test]
    public function it_rejects_concurrent_checkout_when_conditional_transition_fails(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'RACE-1',
                    'status' => 'available',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
            ],
            borrowers: [6 => ['id' => 6, 'suspended_until' => null]]
        );
        $repo->failConditionalTransition = true;

        $service = new CirculationService($repo);

        try {
            $service->issueLoan('RACE-1', 6);
            $this->fail('Expected ItemNotAvailableException when conditional transition fails');
        } catch (ItemNotAvailableException) {
            $this->assertCount(0, $repo->loans);
        }
    }

    #[Test]
    public function it_aborts_before_mutation_when_branch_authorization_callback_throws(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'CAS-C1',
                    'status' => 'available',
                    'home_branch_id' => 3,
                    'current_branch_id' => 3,
                ],
            ],
            borrowers: [6 => ['id' => 6, 'suspended_until' => null]]
        );

        $service = new CirculationService($repo);
        $checkedBranchId = null;

        try {
            $service->issueLoan('CAS-C1', 6, function (int|string $branchId) use (&$checkedBranchId): void {
                $checkedBranchId = $branchId;
                throw new RuntimeException('Forbidden branch');
            });
            $this->fail('Expected authorization exception to bubble up');
        } catch (RuntimeException $e) {
            $this->assertSame('Forbidden branch', $e->getMessage());
            $this->assertSame(3, $checkedBranchId);
            $this->assertSame('available', $repo->items[10]['status']);
            $this->assertCount(0, $repo->loans);
        }
    }
}

/**
 * Pure-PHP in-memory double of CirculationRepositoryInterface for framework-free unit tests (RNF2.1).
 */
class InMemoryCirculationRepository implements CirculationRepositoryInterface
{
    public bool $failConditionalTransition = false;

    private int $nextLoanId = 1;

    public function __construct(
        public array $items = [],
        public array $borrowers = [],
        public array $loans = []
    ) {}

    public function transaction(callable $callback): mixed
    {
        $itemsSnapshot = $this->items;
        $loansSnapshot = $this->loans;

        try {
            return $callback();
        } catch (\Throwable $e) {
            $this->items = $itemsSnapshot;
            $this->loans = $loansSnapshot;

            throw $e;
        }
    }

    public function findItemByBarcode(string $barcode): ?array
    {
        foreach ($this->items as $item) {
            if (($item['barcode'] ?? null) === $barcode) {
                return $item;
            }
        }

        return null;
    }

    public function findItemByBarcodeForUpdate(string $barcode): ?array
    {
        return $this->findItemByBarcode($barcode);
    }

    public function findItemById(string|int $itemId): ?array
    {
        return $this->items[$itemId] ?? null;
    }

    public function findBorrowerById(string|int $userId): ?array
    {
        return $this->borrowers[$userId] ?? null;
    }

    public function findLoanById(string|int $loanId): ?array
    {
        foreach ($this->loans as $loan) {
            if (($loan['id'] ?? null) === $loanId) {
                return $loan;
            }
        }

        return null;
    }

    public function findActiveLoan(string|int $itemId, string|int $userId): ?array
    {
        foreach ($this->loans as $loan) {
            if ($loan['item_id'] === $itemId && $loan['user_id'] === $userId && $loan['returned_at'] === null) {
                return $loan;
            }
        }

        return null;
    }

    public function createLoan(array $loanData): array
    {
        $record = array_merge($loanData, [
            'id' => $this->nextLoanId++,
            'created_at' => '2026-12-03T10:00:00+00:00',
        ]);
        $this->loans[] = $record;

        return $record;
    }

    public function markReturned(string|int $loanId, DateTimeInterface $returnedAt): bool
    {
        return false;
    }

    public function updateItemStatus(string|int $itemId, string $status): bool
    {
        if (! isset($this->items[$itemId])) {
            return false;
        }

        $this->items[$itemId]['status'] = $status;

        return true;
    }

    public function transitionItemStatusFrom(string|int $itemId, string $expectedCurrentStatus, string $newStatus): bool
    {
        if ($this->failConditionalTransition) {
            return false;
        }

        if (! isset($this->items[$itemId]) || $this->items[$itemId]['status'] !== $expectedCurrentStatus) {
            return false;
        }

        $this->items[$itemId]['status'] = $newStatus;

        return true;
    }

    public function createRepatriationTransfer(array $transferData): array
    {
        return $transferData;
    }

    public function countUserActiveLoans(string|int $userId): int
    {
        $count = 0;
        foreach ($this->loans as $loan) {
            if ((int) $loan['user_id'] === (int) $userId && ($loan['returned_at'] ?? null) === null) {
                $count++;
            }
        }

        return $count;
    }

    public function hasActiveReservations(string|int $workId): bool
    {
        return false;
    }

    public function getOldestPendingReservation(string|int $workId): ?array
    {
        return null;
    }
}
