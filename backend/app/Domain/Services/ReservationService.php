<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Contracts\NotifierInterface;
use App\Domain\Contracts\ReservationRepositoryInterface;
use App\Domain\Events\ReservationAssignedEvent;
use App\Domain\Exceptions\ReservationConflictException;
use App\Domain\Exceptions\ReservationIneligibleException;
use App\Domain\Exceptions\ReservationNotFoundException;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;

class ReservationService
{
    public const DEFAULT_HOLD_HOURS = 48;

    public const DEFAULT_MAX_ACTIVE_RESERVATIONS = 5;

    /**
     * @param  (Closure(object): void)|null  $eventDispatcher
     */
    public function __construct(
        private ReservationRepositoryInterface $repository,
        private ?NotifierInterface $notifier = null,
        private ?Closure $eventDispatcher = null,
        private int $holdHours = self::DEFAULT_HOLD_HOURS,
        private int $maxActiveReservations = self::DEFAULT_MAX_ACTIVE_RESERVATIONS
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listReservations(
        ?string $status = null,
        string|int|null $userId = null,
        string|int|null $branchId = null
    ): array {
        return $this->repository->listReservations($status, $userId, $branchId);
    }

    /**
     * Place a reader onto the Work-level FIFO reservation queue (RF2.4 / US3-02).
     */
    public function createReservation(
        string|int $workId,
        string|int $userId,
        string|int $pickupBranchId,
        ?DateTimeImmutable $now = null
    ): array {
        $createdAt = $now ?? new DateTimeImmutable;

        return $this->repository->transaction(function () use ($workId, $userId, $pickupBranchId, $createdAt): array {
            if (! $this->repository->workExists($workId)) {
                throw new ReservationNotFoundException("La obra ID {$workId} no existe en el catálogo.");
            }

            if (! $this->repository->branchExists($pickupBranchId)) {
                throw new ReservationNotFoundException("La sede de retiro ID {$pickupBranchId} no existe.");
            }

            $user = $this->repository->findUserById($userId);
            if (! $user) {
                throw new ReservationNotFoundException("El usuario ID {$userId} no existe.");
            }

            $suspendedRaw = $user['suspended_until'] ?? null;
            if ($suspendedRaw !== null && $suspendedRaw !== '') {
                $suspendedUntil = $suspendedRaw instanceof DateTimeImmutable
                    ? $suspendedRaw
                    : new DateTimeImmutable((string) $suspendedRaw);

                if ($suspendedUntil > $createdAt) {
                    throw new ReservationIneligibleException(
                        'Tu cuenta se encuentra suspendida hasta '.$suspendedUntil->format('Y-m-d').' y no puedes registrar reservas.'
                    );
                }
            }

            if ($this->repository->userHasActiveReservationForWork($userId, $workId)) {
                throw new ReservationConflictException('Ya tienes una reserva activa registrada para esta obra.');
            }

            if ($this->repository->userHasActiveLoanForWork($userId, $workId)) {
                throw new ReservationConflictException('Ya cuentas con un préstamo activo de esta obra.');
            }

            if ($this->repository->countUserActiveReservations($userId) >= $this->maxActiveReservations) {
                throw new ReservationIneligibleException(
                    'Has alcanzado el límite máximo de '.$this->maxActiveReservations.' reservas activas simultáneas.'
                );
            }

            if ($this->repository->countAvailableItemsForWork($workId) > 0) {
                throw new ReservationConflictException(
                    'Existen ejemplares disponibles actualmente en la red; puedes solicitar préstamo en sala o traslado intersede.'
                );
            }

            return $this->repository->createReservation([
                'work_id' => $workId,
                'user_id' => $userId,
                'pickup_branch_id' => $pickupBranchId,
                'status' => 'pending',
            ]);
        });
    }

    /**
     * Cancel an active reservation; if it held a 'ready' item, cascade FIFO assignment or release item to available.
     *
     * @param  (callable(array<string, mixed>): void)|null  $authorizeReservation
     */
    public function cancelReservation(
        string|int $reservationId,
        ?callable $authorizeReservation = null,
        ?DateTimeImmutable $now = null
    ): array {
        $cancelledAt = $now ?? new DateTimeImmutable;

        return $this->repository->transaction(function () use ($reservationId, $authorizeReservation, $cancelledAt): array {
            $reservation = $this->repository->findByIdForUpdate($reservationId);
            if (! $reservation) {
                throw new ReservationNotFoundException("La reserva ID {$reservationId} no fue encontrada.");
            }

            if ($authorizeReservation !== null) {
                $authorizeReservation($reservation);
            }

            $previousStatus = (string) ($reservation['status'] ?? '');
            if (! in_array($previousStatus, ['pending', 'ready'], true)) {
                throw new ReservationConflictException(
                    "Solo se pueden cancelar reservas en estado 'pending' o 'ready' (Estado actual: {$previousStatus})."
                );
            }

            $cancelled = $this->repository->cancelReservation($reservationId, $cancelledAt);
            if (! $cancelled) {
                throw new ReservationConflictException("La reserva ID {$reservationId} ya fue cerrada o cancelada anteriormente.");
            }

            $reassignedReservation = null;
            if ($previousStatus === 'ready' && ! empty($reservation['item_id'])) {
                $expiresAt = $cancelledAt->modify('+'.$this->holdHours.' hours');
                $reassignedReservation = $this->repository->assignItemToNextEligibleReservation(
                    $reservation['work_id'],
                    $reservation['item_id'],
                    $cancelledAt,
                    $expiresAt
                );

                if ($reassignedReservation !== null) {
                    $this->notifyAssignedReservation($reassignedReservation, $expiresAt);
                } else {
                    $this->repository->releaseItemToAvailable($reservation['item_id']);
                }
            }

            $updated = $this->repository->findById($reservationId) ?? array_merge($reservation, [
                'status' => 'cancelled',
                'cancelled_at' => $cancelledAt->format(DateTimeInterface::ATOM),
            ]);

            return array_merge($updated, [
                'reassigned_reservation' => $reassignedReservation,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $reservation
     */
    private function notifyAssignedReservation(array $reservation, DateTimeImmutable $expiresAt): void
    {
        $workTitle = (string) ($reservation['work_title'] ?? "Obra #{$reservation['work_id']}");
        $barcode = (string) ($reservation['item_barcode'] ?? "#{$reservation['item_id']}");
        $branchName = (string) ($reservation['pickup_branch_name'] ?? "Sede #{$reservation['pickup_branch_id']}");
        $expiresLabel = $expiresAt->format('Y-m-d H:i');

        if ($this->notifier !== null && ! empty($reservation['user_id'])) {
            $this->notifier->notifyUser(
                $reservation['user_id'],
                "Tu reserva de \"{$workTitle}\" ya tiene el ejemplar {$barcode} asignado para retiro en {$branchName}. Disponible hasta {$expiresLabel}.",
                [
                    'type' => 'reservation_ready',
                    'title' => 'Ejemplar Disponible para Retiro',
                    'reservation_id' => (int) $reservation['id'],
                    'work_id' => (int) $reservation['work_id'],
                    'item_id' => (int) $reservation['item_id'],
                    'barcode' => $barcode,
                    'pickup_branch_id' => (int) $reservation['pickup_branch_id'],
                    'expires_at' => $expiresAt->format(DateTimeInterface::ATOM),
                ]
            );
        }

        if ($this->eventDispatcher !== null) {
            ($this->eventDispatcher)(new ReservationAssignedEvent(
                reservationId: $reservation['id'],
                workId: $reservation['work_id'],
                itemId: $reservation['item_id'],
                userId: $reservation['user_id'],
                pickupBranchId: $reservation['pickup_branch_id'],
                expiresAt: $expiresAt->format(DateTimeInterface::ATOM)
            ));
        }
    }
}
