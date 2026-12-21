<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use DateTimeInterface;

interface ReservationRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listReservations(
        ?string $status = null,
        string|int|null $userId = null,
        string|int|null $branchId = null
    ): array;

    public function findById(string|int $reservationId): ?array;

    public function findByIdForUpdate(string|int $reservationId): ?array;

    public function workExists(string|int $workId): bool;

    public function branchExists(string|int $branchId): bool;

    public function findUserById(string|int $userId): ?array;

    public function countAvailableItemsForWork(string|int $workId): int;

    public function userHasActiveReservationForWork(string|int $userId, string|int $workId): bool;

    public function countUserActiveReservations(string|int $userId): int;

    public function userHasActiveLoanForWork(string|int $userId, string|int $workId): bool;

    public function createReservation(array $data): array;

    public function cancelReservation(string|int $reservationId, DateTimeInterface $cancelledAt): bool;

    public function assignItemToNextEligibleReservation(
        string|int $workId,
        string|int $itemId,
        DateTimeInterface $assignedAt,
        DateTimeInterface $expiresAt
    ): ?array;

    public function releaseItemToAvailable(string|int $itemId): bool;
}
