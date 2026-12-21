<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Domain\Exceptions\BorrowerIneligibleException;
use App\Domain\Exceptions\CirculationResourceNotFoundException;
use App\Domain\Exceptions\ItemNotAvailableException;
use App\Domain\Exceptions\LoanReturnConflictException;
use App\Domain\Services\CirculationService;
use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CirculationServiceTest extends TestCase
{
    #[Test]
    public function it_issues_loan_for_available_item_by_dni_and_email_and_transitions_status_to_loaned(): void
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
                11 => [
                    'id' => 11,
                    'barcode' => 'RAY-N1',
                    'status' => 'available',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
            ],
            borrowers: [
                6 => [
                    'id' => 6,
                    'name' => 'Lector Prueba',
                    'email' => 'reader@folium.org',
                    'dni' => '00600700',
                    'suspended_until' => null,
                ],
            ]
        );

        $service = new CirculationService($repo, maxActiveLoans: 5, defaultLoanDays: 14);
        $now = new DateTimeImmutable('2026-12-03 10:00:00');

        // Resolve by DNI
        $loan = $service->issueLoan('CAS-N1', '00600700', now: $now);

        $this->assertSame(10, $loan['item_id']);
        $this->assertSame('CAS-N1', $loan['barcode']);
        $this->assertSame(6, $loan['user_id']);
        $this->assertSame('Lector Prueba', $loan['borrower']['name']);
        $this->assertSame('00600700', $loan['borrower']['dni']);
        $this->assertSame('reader@folium.org', $loan['borrower']['email']);
        $this->assertSame(1, $loan['checkout_branch_id']);
        $this->assertSame('2026-12-17', $loan['due_date']);
        $this->assertNull($loan['returned_at']);
        $this->assertSame('loaned', $loan['item_status']);
        $this->assertSame('loaned', $repo->items[10]['status']);

        // Resolve by email (case-insensitive)
        $loanByEmail = $service->issueLoan('RAY-N1', '  READER@FOLIUM.ORG  ', now: $now);

        $this->assertSame(11, $loanByEmail['item_id']);
        $this->assertSame(6, $loanByEmail['user_id']);
        $this->assertSame('loaned', $repo->items[11]['status']);
        $this->assertCount(2, $repo->loans);
    }

    #[Test]
    public function it_throws_not_found_when_barcode_does_not_exist(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [],
            borrowers: [6 => ['id' => 6, 'dni' => '00600700', 'email' => 'reader@folium.org', 'suspended_until' => null]]
        );
        $service = new CirculationService($repo);

        $this->expectException(CirculationResourceNotFoundException::class);

        try {
            $service->issueLoan('NO-EXISTE', '00600700');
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
                borrowers: [6 => ['id' => 6, 'dni' => '00600700', 'email' => 'reader@folium.org', 'suspended_until' => null]]
            );

            $service = new CirculationService($repo);

            try {
                $service->issueLoan("ITEM-{$status}", '00600700');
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
            $service->issueLoan('CAS-N1', '99999999');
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
                6 => ['id' => 6, 'dni' => '00600700', 'email' => 'reader@folium.org', 'suspended_until' => null],
            ],
            loans: [
                ['id' => 101, 'item_id' => 90, 'user_id' => 6, 'returned_at' => null],
                ['id' => 102, 'item_id' => 91, 'user_id' => 6, 'returned_at' => null],
                ['id' => 103, 'item_id' => 92, 'user_id' => 6, 'returned_at' => '2026-11-01T10:00:00Z'],
            ]
        );

        $service = new CirculationService($repo, maxActiveLoans: 3, defaultLoanDays: 14);

        // 2 active loans (< 3) -> allowed
        $loan = $service->issueLoan('B-1', '00600700');
        $this->assertSame('loaned', $loan['item_status']);
        $this->assertSame('loaned', $repo->items[1]['status']);

        // Now 3 active loans (=== 3) -> rejected
        try {
            $service->issueLoan('B-2', '00600700');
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
                6 => ['id' => 6, 'dni' => '00600700', 'email' => 'suspended@folium.org', 'suspended_until' => '2026-12-10T23:59:59+00:00'],
                7 => ['id' => 7, 'dni' => '00700800', 'email' => 'expired@folium.org', 'suspended_until' => '2026-12-01T00:00:00+00:00'],
            ]
        );

        $service = new CirculationService($repo);

        // Actively suspended user -> rejected
        try {
            $service->issueLoan('B-1', '00600700', now: $now);
            $this->fail('Expected BorrowerIneligibleException for suspended user');
        } catch (BorrowerIneligibleException) {
            $this->assertSame('available', $repo->items[1]['status']);
            $this->assertCount(0, $repo->loans);
        }

        // Expired suspension -> allowed
        $loan = $service->issueLoan('B-2', 'expired@folium.org', now: $now);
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
            borrowers: [6 => ['id' => 6, 'dni' => '00600700', 'email' => 'reader@folium.org', 'suspended_until' => null]]
        );
        $repo->failConditionalTransition = true;

        $service = new CirculationService($repo);

        try {
            $service->issueLoan('RACE-1', '00600700');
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
            borrowers: [6 => ['id' => 6, 'dni' => '00600700', 'email' => 'reader@folium.org', 'suspended_until' => null]]
        );

        $service = new CirculationService($repo);
        $checkedBranchId = null;

        try {
            $service->issueLoan('CAS-C1', '00600700', function (int|string $branchId) use (&$checkedBranchId): void {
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

    #[Test]
    public function it_returns_loan_at_home_branch_and_marks_item_available(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'CAS-N1',
                    'status' => 'loaned',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
            ],
            borrowers: [
                6 => ['id' => 6, 'suspended_until' => null],
            ],
            loans: [
                [
                    'id' => 1,
                    'item_id' => 10,
                    'user_id' => 6,
                    'checkout_branch_id' => 1,
                    'return_branch_id' => null,
                    'due_date' => '2026-12-10',
                    'returned_at' => null,
                ],
            ]
        );

        $service = new CirculationService($repo);
        $now = new DateTimeImmutable('2026-12-05 15:00:00');

        $result = $service->returnLoanByBarcode('CAS-N1', receivingBranchId: 1, actorUserId: 3, now: $now);

        $this->assertSame('returned', $result['status']);
        $this->assertSame('available', $result['item_status']);
        $this->assertFalse($result['repatriation_required']);
        $this->assertSame(0, $result['overdue_days']);
        $this->assertFalse($result['suspension_applied']);
        $this->assertNull($result['suspended_until']);
        $this->assertNull($result['transfer']);
        $this->assertSame('available', $repo->items[10]['status']);
        $this->assertSame(1, $repo->loans[0]['return_branch_id']);
        $this->assertNotNull($repo->loans[0]['returned_at']);
        $this->assertCount(0, $repo->transfers);
    }

    #[Test]
    public function it_returns_loan_at_other_branch_marks_in_transit_and_creates_repatriation_transfer(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'IT-8802',
                    'status' => 'loaned',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
            ],
            borrowers: [
                6 => ['id' => 6, 'suspended_until' => null],
            ],
            loans: [
                [
                    'id' => 1,
                    'item_id' => 10,
                    'user_id' => 6,
                    'checkout_branch_id' => 1,
                    'return_branch_id' => null,
                    'due_date' => '2026-12-20',
                    'returned_at' => null,
                ],
            ]
        );

        $service = new CirculationService($repo);
        $now = new DateTimeImmutable('2026-12-05 15:00:00');

        // Home branch is 1 (Lima), returned at branch 3 (Cusco)
        $result = $service->returnLoanByBarcode('IT-8802', receivingBranchId: 3, actorUserId: 4, now: $now);

        $this->assertTrue($result['repatriation_required']);
        $this->assertSame('in_transit', $result['item_status']);
        $this->assertSame(3, $result['receiving_branch_id']);
        $this->assertSame(1, $result['home_branch_id']);
        $this->assertSame('in_transit', $repo->items[10]['status']);
        $this->assertSame(3, $repo->items[10]['current_branch_id']);
        $this->assertCount(1, $repo->transfers);
        $this->assertSame(3, $repo->transfers[0]['origin_branch_id']);
        $this->assertSame(1, $repo->transfers[0]['destination_branch_id']);
        $this->assertSame('repatriation', $repo->transfers[0]['reason']);
        $this->assertSame('in_transit', $repo->transfers[0]['status']);
    }

    #[Test]
    public function it_applies_proportional_suspension_on_overdue_return_and_preserves_longer_existing_suspension(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => ['id' => 10, 'barcode' => 'LATE-1', 'status' => 'loaned', 'home_branch_id' => 1, 'current_branch_id' => 1],
                11 => ['id' => 11, 'barcode' => 'LATE-2', 'status' => 'loaned', 'home_branch_id' => 1, 'current_branch_id' => 1],
            ],
            borrowers: [
                6 => ['id' => 6, 'suspended_until' => null],
                7 => ['id' => 7, 'suspended_until' => '2026-09-20T00:00:00+00:00'],
            ],
            loans: [
                [
                    'id' => 1,
                    'item_id' => 10,
                    'user_id' => 6,
                    'due_date' => '2026-08-20',
                    'returned_at' => null,
                ],
                [
                    'id' => 2,
                    'item_id' => 11,
                    'user_id' => 7,
                    'due_date' => '2026-08-20',
                    'returned_at' => null,
                ],
            ]
        );

        $service = new CirculationService($repo, overdueSuspensionMultiplier: 1);
        $returnDate = new DateTimeImmutable('2026-08-25 12:00:00+00:00');

        // US3-03: due 2026-08-20, returned 2026-08-25 -> 5 days overdue -> suspended until 2026-08-30
        $res1 = $service->returnLoanByBarcode('LATE-1', receivingBranchId: 1, now: $returnDate);
        $this->assertSame(5, $res1['overdue_days']);
        $this->assertTrue($res1['suspension_applied']);
        $this->assertStringStartsWith('2026-08-30', (string) $res1['suspended_until']);
        $this->assertStringStartsWith('2026-08-30', (string) $repo->borrowers[6]['suspended_until']);

        // Borrower 7 already has a longer suspension (2026-09-20) -> must NOT be shortened
        $res2 = $service->returnLoanByBarcode('LATE-2', receivingBranchId: 1, now: $returnDate);
        $this->assertSame(5, $res2['overdue_days']);
        $this->assertTrue($res2['suspension_applied']);
        $this->assertStringStartsWith('2026-09-20', (string) $repo->borrowers[7]['suspended_until']);
    }

    #[Test]
    public function it_throws_conflict_when_returning_item_without_active_loan(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => ['id' => 10, 'barcode' => 'FREE-1', 'status' => 'available', 'home_branch_id' => 1, 'current_branch_id' => 1],
            ],
            borrowers: [],
            loans: []
        );

        $service = new CirculationService($repo);

        $this->expectException(LoanReturnConflictException::class);
        $service->returnLoanByBarcode('FREE-1', receivingBranchId: 1);
    }

    #[Test]
    public function it_marks_item_reserved_when_home_branch_return_has_pending_reservations(): void
    {
        $repo = new InMemoryCirculationRepository(
            items: [
                10 => ['id' => 10, 'barcode' => 'RES-1', 'status' => 'loaned', 'home_branch_id' => 1, 'current_branch_id' => 1],
            ],
            borrowers: [
                6 => ['id' => 6, 'suspended_until' => null],
            ],
            loans: [
                ['id' => 1, 'item_id' => 10, 'user_id' => 6, 'due_date' => '2026-12-20', 'returned_at' => null],
            ]
        );
        $repo->simulateActiveReservations = true;

        $service = new CirculationService($repo);
        $result = $service->returnLoanByBarcode('RES-1', receivingBranchId: 1, now: new DateTimeImmutable('2026-12-05'));

        $this->assertSame('reserved', $result['item_status']);
        $this->assertSame('reserved', $repo->items[10]['status']);
    }
}

/**
 * Pure-PHP in-memory double of CirculationRepositoryInterface for framework-free unit tests (RNF2.1).
 */
class InMemoryCirculationRepository implements CirculationRepositoryInterface
{
    public bool $failConditionalTransition = false;

    public bool $simulateActiveReservations = false;

    public array $transfers = [];

    private int $nextLoanId = 1;

    private int $nextTransferId = 1;

    public function __construct(
        public array $items = [],
        public array $borrowers = [],
        public array $loans = []
    ) {}

    public function transaction(callable $callback): mixed
    {
        $itemsSnapshot = $this->items;
        $borrowersSnapshot = $this->borrowers;
        $loansSnapshot = $this->loans;
        $transfersSnapshot = $this->transfers;

        try {
            return $callback();
        } catch (\Throwable $e) {
            $this->items = $itemsSnapshot;
            $this->borrowers = $borrowersSnapshot;
            $this->loans = $loansSnapshot;
            $this->transfers = $transfersSnapshot;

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

    public function findBorrowerByIdentifier(string $identifier): ?array
    {
        $normalized = trim($identifier);
        if ($normalized === '') {
            return null;
        }

        $isEmail = str_contains($normalized, '@');
        $lower = strtolower($normalized);

        foreach ($this->borrowers as $borrower) {
            if ($isEmail) {
                if (strtolower((string) ($borrower['email'] ?? '')) === $lower) {
                    return $borrower;
                }
            } elseif (($borrower['dni'] ?? null) === $normalized) {
                return $borrower;
            }
        }

        return null;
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

    public function findActiveLoanByItemId(string|int $itemId): ?array
    {
        foreach ($this->loans as $loan) {
            if ($loan['item_id'] === $itemId && ($loan['returned_at'] ?? null) === null) {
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

    public function markReturned(string|int $loanId, DateTimeInterface $returnedAt, string|int|null $returnBranchId = null): bool
    {
        foreach ($this->loans as $index => $loan) {
            if ($loan['id'] === $loanId && ($loan['returned_at'] ?? null) === null) {
                $this->loans[$index]['returned_at'] = $returnedAt->format('Y-m-d H:i:s');
                if ($returnBranchId !== null) {
                    $this->loans[$index]['return_branch_id'] = (int) $returnBranchId;
                }

                return true;
            }
        }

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

    public function updateItemState(string|int $itemId, string $status, string|int|null $currentBranchId = null): bool
    {
        if (! isset($this->items[$itemId])) {
            return false;
        }

        $this->items[$itemId]['status'] = $status;
        if ($currentBranchId !== null) {
            $this->items[$itemId]['current_branch_id'] = (int) $currentBranchId;
        }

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

    public function suspendBorrowerUntil(string|int $userId, DateTimeInterface $suspendedUntil): bool
    {
        if (! isset($this->borrowers[$userId])) {
            return false;
        }

        $this->borrowers[$userId]['suspended_until'] = $suspendedUntil->format(DateTimeInterface::ATOM);

        return true;
    }

    public function createRepatriationTransfer(array $transferData): array
    {
        $record = array_merge($transferData, [
            'id' => $this->nextTransferId++,
        ]);
        $this->transfers[] = $record;

        return $record;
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
        return $this->simulateActiveReservations;
    }

    public function getOldestPendingReservation(string|int $workId): ?array
    {
        return null;
    }

    public function assignItemToNextEligibleReservation(
        string|int $workId,
        string|int $itemId,
        DateTimeInterface $assignedAt,
        DateTimeInterface $expiresAt
    ): ?array {
        return null;
    }

    public function findReadyReservationForItemAndUser(
        string|int $itemId,
        string|int $userId,
        DateTimeInterface $now
    ): ?array {
        return null;
    }

    public function markReservationFulfilled(string|int $reservationId): bool
    {
        return false;
    }
}
