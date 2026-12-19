<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

interface TransferRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    public function listTransfers(?string $status = null, string|int|null $branchId = null): array;

    public function createTransferRequest(array $transferData): array;

    public function updateTransferStatus(string|int $transferId, string $status): bool;

    public function transitionTransferStatusFrom(
        string|int $transferId,
        string $expectedStatus,
        string $newStatus,
        ?string $resolvedAt = null
    ): bool;

    public function updateTransferStatusWithAudit(string|int $transferId, string $status, array $auditData): bool;

    public function findById(string|int $transferId): ?array;

    public function findByIdForUpdate(string|int $transferId): ?array;

    public function findItemByIdForUpdate(string|int $itemId): ?array;

    public function transitionItemStatusFrom(string|int $itemId, string $expectedStatus, string $newStatus): bool;

    public function updateItemBranchAndStatus(
        string|int $itemId,
        string|int $newBranchId,
        string $newStatus,
        ?string $shelfLocation = null
    ): bool;

    /**
     * Cancel any active/pending reservations attached to a lost item and return affected user IDs.
     *
     * @return array<int, int|string>
     */
    public function cancelActiveReservationsForItem(string|int $itemId, string $reason): array;
}
