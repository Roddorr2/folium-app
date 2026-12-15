<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Contracts\TransferRepositoryInterface;
use App\Domain\Exceptions\TransferConflictException;
use App\Domain\Exceptions\TransferNotFoundException;
use App\Domain\Services\TransferService;
use App\Domain\Strategies\InterBranchTransfer;
use App\Domain\Strategies\SameBranchTransfer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class TransferServiceTest extends TestCase
{
    private function makeService(InMemoryTransferRepository $repo): TransferService
    {
        return new TransferService($repo, [
            new InterBranchTransfer,
            new SameBranchTransfer,
        ]);
    }

    #[Test]
    public function it_initiates_inter_branch_transfer_and_marks_item_in_transit(): void
    {
        $repo = new InMemoryTransferRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'CAS-N1',
                    'status' => 'available',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                    'shelf_location' => 'ESTANTE-A04',
                ],
            ]
        );

        $service = $this->makeService($repo);
        $transfer = $service->initiateTransfer(
            itemId: 10,
            originBranchId: 1,
            destinationBranchId: 3,
            requestedByUserId: 6,
            reason: 'Solicitado para lectura en Cusco'
        );

        $this->assertSame(10, $transfer['item_id']);
        $this->assertSame(1, $transfer['origin_branch_id']);
        $this->assertSame(3, $transfer['destination_branch_id']);
        $this->assertSame('in_transit', $transfer['status']);
        $this->assertSame('in_transit', $transfer['item_status']);
        $this->assertSame('in_transit', $repo->items[10]['status']);
        $this->assertCount(1, $repo->transfers);
    }

    #[Test]
    public function it_initiates_same_branch_relocation_as_completed_keeping_item_available(): void
    {
        $repo = new InMemoryTransferRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'CAS-N1',
                    'status' => 'available',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                    'shelf_location' => 'ESTANTE-A04',
                ],
            ]
        );

        $service = $this->makeService($repo);
        $transfer = $service->initiateTransfer(10, 1, 1, requestedByUserId: 3);

        $this->assertSame('completed', $transfer['status']);
        $this->assertSame('available', $transfer['item_status']);
        $this->assertSame('available', $repo->items[10]['status']);
        $this->assertNotNull($transfer['resolved_at']);
    }

    #[Test]
    public function it_rejects_transfer_when_item_is_missing_unavailable_or_origin_mismatches(): void
    {
        $repo = new InMemoryTransferRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'LOANED-1',
                    'status' => 'loaned',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
                11 => [
                    'id' => 11,
                    'barcode' => 'AVAIL-1',
                    'status' => 'available',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
            ]
        );

        $service = $this->makeService($repo);

        // Missing item -> TransferNotFoundException
        try {
            $service->initiateTransfer(999, 1, 2);
            $this->fail('Expected TransferNotFoundException');
        } catch (TransferNotFoundException) {
            $this->assertCount(0, $repo->transfers);
        }

        // Unavailable item -> TransferConflictException
        try {
            $service->initiateTransfer(10, 1, 2);
            $this->fail('Expected TransferConflictException for loaned item');
        } catch (TransferConflictException) {
            $this->assertCount(0, $repo->transfers);
        }

        // Mismatched origin branch -> TransferConflictException
        try {
            $service->initiateTransfer(11, 3, 2);
            $this->fail('Expected TransferConflictException for wrong origin branch');
        } catch (TransferConflictException) {
            $this->assertSame('available', $repo->items[11]['status']);
            $this->assertCount(0, $repo->transfers);
        }
    }

    #[Test]
    public function it_rejects_concurrent_transfer_when_conditional_item_transition_fails(): void
    {
        $repo = new InMemoryTransferRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'RACE-1',
                    'status' => 'available',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                ],
            ]
        );
        $repo->failConditionalItemTransition = true;

        $service = $this->makeService($repo);

        try {
            $service->initiateTransfer(10, 1, 3);
            $this->fail('Expected TransferConflictException');
        } catch (TransferConflictException) {
            $this->assertCount(0, $repo->transfers);
        }
    }

    #[Test]
    public function it_confirms_receipt_updates_branch_shelf_and_status_to_available_once(): void
    {
        $repo = new InMemoryTransferRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'CAS-N1',
                    'status' => 'in_transit',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                    'shelf_location' => 'ESTANTE-A04',
                ],
            ],
            transfers: [
                1 => [
                    'id' => 1,
                    'item_id' => 10,
                    'barcode' => 'CAS-N1',
                    'origin_branch_id' => 1,
                    'destination_branch_id' => 3,
                    'status' => 'in_transit',
                    'reason' => 'ill_request',
                    'resolved_at' => null,
                ],
            ]
        );

        $service = $this->makeService($repo);
        $result = $service->confirmReceipt(1, destinationBranchId: 3, shelfLocation: 'ESTANTE-C09');

        $this->assertSame('completed', $result['status']);
        $this->assertSame('available', $result['item_status']);
        $this->assertSame(3, $repo->items[10]['current_branch_id']);
        $this->assertSame('available', $repo->items[10]['status']);
        $this->assertSame('ESTANTE-C09', $repo->items[10]['shelf_location']);
        $this->assertSame('completed', $repo->transfers[1]['status']);

        // ILL-01: Receipt cannot be applied twice
        $this->expectException(TransferConflictException::class);
        $service->confirmReceipt(1, destinationBranchId: 3);
    }

    #[Test]
    public function it_aborts_receipt_before_mutation_when_destination_authorization_throws(): void
    {
        $repo = new InMemoryTransferRepository(
            items: [
                10 => [
                    'id' => 10,
                    'barcode' => 'CAS-N1',
                    'status' => 'in_transit',
                    'home_branch_id' => 1,
                    'current_branch_id' => 1,
                    'shelf_location' => 'ESTANTE-A04',
                ],
            ],
            transfers: [
                1 => [
                    'id' => 1,
                    'item_id' => 10,
                    'origin_branch_id' => 1,
                    'destination_branch_id' => 3,
                    'status' => 'in_transit',
                    'reason' => 'ill_request',
                    'resolved_at' => null,
                ],
            ]
        );

        $service = $this->makeService($repo);

        try {
            $service->confirmReceipt(1, authorizeDestination: function (): void {
                throw new RuntimeException('Forbidden destination');
            });
            $this->fail('Expected authorization exception');
        } catch (RuntimeException $e) {
            $this->assertSame('Forbidden destination', $e->getMessage());
            $this->assertSame('in_transit', $repo->transfers[1]['status']);
            $this->assertSame('in_transit', $repo->items[10]['status']);
        }
    }
}

class InMemoryTransferRepository implements TransferRepositoryInterface
{
    public bool $failConditionalItemTransition = false;

    private int $nextId = 100;

    public function __construct(
        public array $items = [],
        public array $transfers = []
    ) {}

    public function transaction(callable $callback): mixed
    {
        $itemsSnap = $this->items;
        $transfersSnap = $this->transfers;

        try {
            return $callback();
        } catch (\Throwable $e) {
            $this->items = $itemsSnap;
            $this->transfers = $transfersSnap;

            throw $e;
        }
    }

    public function listTransfers(?string $status = null, string|int|null $branchId = null): array
    {
        return array_values($this->transfers);
    }

    public function createTransferRequest(array $transferData): array
    {
        $id = $this->nextId++;
        $record = array_merge($transferData, [
            'id' => $id,
            'barcode' => $this->items[$transferData['item_id']]['barcode'] ?? null,
            'shelf_location' => $this->items[$transferData['item_id']]['shelf_location'] ?? null,
        ]);
        $this->transfers[$id] = $record;

        return $record;
    }

    public function updateTransferStatus(string|int $transferId, string $status): bool
    {
        if (! isset($this->transfers[$transferId])) {
            return false;
        }
        $this->transfers[$transferId]['status'] = $status;

        return true;
    }

    public function transitionTransferStatusFrom(
        string|int $transferId,
        string $expectedStatus,
        string $newStatus,
        ?string $resolvedAt = null
    ): bool {
        if (! isset($this->transfers[$transferId]) || $this->transfers[$transferId]['status'] !== $expectedStatus) {
            return false;
        }
        $this->transfers[$transferId]['status'] = $newStatus;
        if ($resolvedAt !== null) {
            $this->transfers[$transferId]['resolved_at'] = $resolvedAt;
        }

        return true;
    }

    public function updateTransferStatusWithAudit(string|int $transferId, string $status, array $auditData): bool
    {
        return $this->updateTransferStatus($transferId, $status);
    }

    public function findById(string|int $transferId): ?array
    {
        if (! isset($this->transfers[$transferId])) {
            return null;
        }
        $t = $this->transfers[$transferId];
        $item = $this->items[$t['item_id']] ?? null;
        if ($item) {
            $t['shelf_location'] = $item['shelf_location'] ?? null;
            $t['item_status'] = $item['status'] ?? null;
        }

        return $t;
    }

    public function findByIdForUpdate(string|int $transferId): ?array
    {
        return $this->findById($transferId);
    }

    public function findItemByIdForUpdate(string|int $itemId): ?array
    {
        return $this->items[$itemId] ?? null;
    }

    public function transitionItemStatusFrom(string|int $itemId, string $expectedStatus, string $newStatus): bool
    {
        if ($this->failConditionalItemTransition) {
            return false;
        }
        if (! isset($this->items[$itemId]) || $this->items[$itemId]['status'] !== $expectedStatus) {
            return false;
        }
        $this->items[$itemId]['status'] = $newStatus;

        return true;
    }

    public function updateItemBranchAndStatus(
        string|int $itemId,
        string|int $newBranchId,
        string $newStatus,
        ?string $shelfLocation = null
    ): bool {
        if (! isset($this->items[$itemId])) {
            return false;
        }
        $this->items[$itemId]['current_branch_id'] = (int) $newBranchId;
        $this->items[$itemId]['status'] = $newStatus;
        if ($shelfLocation !== null) {
            $this->items[$itemId]['shelf_location'] = $shelfLocation;
        }

        return true;
    }
}
