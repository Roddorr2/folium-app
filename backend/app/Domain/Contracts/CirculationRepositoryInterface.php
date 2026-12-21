<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use DateTimeInterface;

interface CirculationRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    public function findItemByBarcode(string $barcode): ?array;

    public function findItemByBarcodeForUpdate(string $barcode): ?array;

    public function findItemById(string|int $itemId): ?array;

    public function findBorrowerById(string|int $userId): ?array;

    public function findBorrowerByIdentifier(string $identifier): ?array;

    public function findLoanById(string|int $loanId): ?array;

    public function findActiveLoan(string|int $itemId, string|int $userId): ?array;

    public function findActiveLoanByItemId(string|int $itemId): ?array;

    public function createLoan(array $loanData): array;

    public function markReturned(string|int $loanId, DateTimeInterface $returnedAt, string|int|null $returnBranchId = null): bool;

    public function updateItemStatus(string|int $itemId, string $status): bool;

    public function updateItemState(string|int $itemId, string $status, string|int|null $currentBranchId = null): bool;

    public function transitionItemStatusFrom(string|int $itemId, string $expectedCurrentStatus, string $newStatus): bool;

    public function suspendBorrowerUntil(string|int $userId, DateTimeInterface $suspendedUntil): bool;

    public function createRepatriationTransfer(array $transferData): array;

    public function countUserActiveLoans(string|int $userId): int;

    public function hasActiveReservations(string|int $workId): bool;

    public function getOldestPendingReservation(string|int $workId): ?array;

    public function assignItemToNextEligibleReservation(
        string|int $workId,
        string|int $itemId,
        DateTimeInterface $assignedAt,
        DateTimeInterface $expiresAt
    ): ?array;

    public function findReadyReservationForItemAndUser(
        string|int $itemId,
        string|int $userId,
        DateTimeInterface $now
    ): ?array;

    public function markReservationFulfilled(string|int $reservationId): bool;
}
