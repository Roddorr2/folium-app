<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Contracts\NotifierInterface;
use App\Domain\Contracts\TransferRepositoryInterface;
use App\Domain\Contracts\TransferStrategyInterface;
use App\Domain\Events\ItemLostInTransitEvent;
use App\Domain\Exceptions\TransferConflictException;
use App\Domain\Exceptions\TransferNotFoundException;
use Closure;
use DateTimeImmutable;
use DomainException;

class TransferService
{
    /**
     * @param  array<TransferStrategyInterface>  $strategies
     * @param  (Closure(object): void)|null  $eventDispatcher
     */
    public function __construct(
        private TransferRepositoryInterface $repository,
        private array $strategies,
        private ?NotifierInterface $notifier = null,
        private ?Closure $eventDispatcher = null
    ) {}

    /**
     * List transfer requests with optional status and branch visibility filter.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listTransfers(?string $status = null, string|int|null $branchId = null): array
    {
        return $this->repository->listTransfers($status, $branchId);
    }

    /**
     * Initiate transfer process for an item between branches (RF5.2 / US4-02).
     */
    public function initiateTransfer(
        string|int $itemId,
        string|int|null $originBranchId,
        string|int $destinationBranchId,
        string|int|null $requestedByUserId = null,
        string|int|null $beneficiaryUserId = null,
        ?string $reason = null
    ): array {
        return $this->repository->transaction(function () use (
            $itemId,
            $originBranchId,
            $destinationBranchId,
            $requestedByUserId,
            $beneficiaryUserId,
            $reason
        ): array {
            $item = $this->repository->findItemByIdForUpdate($itemId);
            if (! $item) {
                throw new TransferNotFoundException("El ejemplar ID {$itemId} no existe.");
            }

            $currentStatus = (string) ($item['status'] ?? '');
            if ($currentStatus !== 'available') {
                throw new TransferConflictException("El ejemplar no está disponible para traslado (Estado actual: {$currentStatus}).");
            }

            $actualOriginBranchId = $item['current_branch_id'] ?? $item['home_branch_id'] ?? null;
            if ($actualOriginBranchId === null) {
                throw new TransferConflictException('El ejemplar no tiene una sede de origen asignada.');
            }

            if ($originBranchId !== null && (int) $originBranchId !== (int) $actualOriginBranchId) {
                throw new TransferConflictException('La sede de origen indicada no coincide con la ubicación actual del ejemplar.');
            }

            $selectedStrategy = null;

            foreach ($this->strategies as $strategy) {
                if ($strategy instanceof TransferStrategyInterface && $strategy->supports($actualOriginBranchId, $destinationBranchId)) {
                    $selectedStrategy = $strategy;
                    break;
                }
            }

            if (! $selectedStrategy) {
                throw new DomainException('No se encontró una estrategia válida para la transferencia solicitada.');
            }

            $transferResult = $selectedStrategy->executeTransfer($item['id'], $actualOriginBranchId, $destinationBranchId);
            $isInTransit = (bool) ($transferResult['in_transit'] ?? false);

            if ($isInTransit) {
                $transitioned = $this->repository->transitionItemStatusFrom($item['id'], 'available', 'in_transit');
                if (! $transitioned) {
                    throw new TransferConflictException('El ejemplar ya no se encuentra disponible para iniciar el traslado.');
                }
            }

            $now = (new DateTimeImmutable)->format('Y-m-d H:i:s');
            $trimmedReason = $reason !== null ? trim($reason) : '';

            $record = $this->repository->createTransferRequest([
                'item_id' => $item['id'],
                'origin_branch_id' => (int) $actualOriginBranchId,
                'destination_branch_id' => (int) $destinationBranchId,
                'user_id' => $beneficiaryUserId ?? $requestedByUserId,
                'requested_by_user_id' => $requestedByUserId,
                'status' => $transferResult['status'],
                'reason' => $trimmedReason !== '' ? $trimmedReason : ($isInTransit ? 'ill_request' : 'same_branch_relocation'),
                'resolved_at' => $isInTransit ? null : $now,
            ]);

            return array_merge($record, [
                'item_status' => $isInTransit ? 'in_transit' : 'available',
                'detail' => $transferResult['message'],
            ]);
        });
    }

    /**
     * Confirm receipt of an in-transit item at its destination branch (RF5.3 / US4-03 / ILL-01).
     *
     * @param  (callable(int|string): void)|null  $authorizeDestination
     */
    public function confirmReceipt(
        string|int $transferId,
        string|int|null $destinationBranchId = null,
        ?string $shelfLocation = null,
        ?callable $authorizeDestination = null
    ): array {
        return $this->repository->transaction(function () use (
            $transferId,
            $destinationBranchId,
            $shelfLocation,
            $authorizeDestination
        ): array {
            $transfer = $this->repository->findByIdForUpdate($transferId);
            if (! $transfer) {
                throw new TransferNotFoundException("La solicitud de transferencia {$transferId} no existe.");
            }

            $expectedDestinationBranchId = (int) $transfer['destination_branch_id'];

            if ($authorizeDestination !== null) {
                $authorizeDestination($expectedDestinationBranchId);
            }

            if ($destinationBranchId !== null && (int) $destinationBranchId !== $expectedDestinationBranchId) {
                throw new TransferConflictException('La sede receptora no coincide con la sede de destino registrada en la transferencia.');
            }

            if (($transfer['status'] ?? '') !== 'in_transit') {
                throw new TransferConflictException("La transferencia debe estar en estado 'in_transit' para confirmar recepción (Estado actual: {$transfer['status']}).");
            }

            $now = (new DateTimeImmutable)->format('Y-m-d H:i:s');
            $transitioned = $this->repository->transitionTransferStatusFrom($transferId, 'in_transit', 'completed', $now);
            if (! $transitioned) {
                throw new TransferConflictException("La transferencia {$transferId} ya fue confirmada o cerrada anteriormente.");
            }

            $cleanShelfLocation = $shelfLocation !== null && trim($shelfLocation) !== '' ? trim($shelfLocation) : null;
            $this->repository->updateItemBranchAndStatus(
                $transfer['item_id'],
                $expectedDestinationBranchId,
                'available',
                $cleanShelfLocation
            );

            $updated = $this->repository->findById($transferId) ?? $transfer;

            return array_merge($updated, [
                'transfer_id' => (int) $transferId,
                'item_id' => (int) $transfer['item_id'],
                'new_branch_id' => $expectedDestinationBranchId,
                'status' => 'completed',
                'item_status' => 'available',
                'shelf_location' => $cleanShelfLocation ?? ($updated['shelf_location'] ?? null),
                'resolved_at' => $updated['resolved_at'] ?? $now,
                'message' => 'Ejemplar recibido exitosamente en la sede de destino y disponible para préstamo.',
            ]);
        });
    }

    /**
     * Resolution of ILL transit failures and item losses (RF5.6 / US4-04 / ILL-02).
     */
    public function markAsLost(string|int $transferId, string $reason, string|int $reportedByUserId): array
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new DomainException('Debes indicar un motivo para declarar el extravío del ejemplar.');
        }

        return $this->repository->transaction(function () use ($transferId, $cleanReason, $reportedByUserId): array {
            $transfer = $this->repository->findByIdForUpdate($transferId);
            if (! $transfer) {
                throw new TransferNotFoundException("La solicitud de transferencia ID {$transferId} no fue encontrada.");
            }

            $currentStatus = (string) ($transfer['status'] ?? '');
            if (! in_array($currentStatus, ['in_transit', 'pending'], true)) {
                throw new TransferConflictException("Solo se pueden declarar extravíos para transferencias en estado 'in_transit' o 'pending' (Estado actual: {$currentStatus}).");
            }

            $now = (new DateTimeImmutable)->format('Y-m-d H:i:s');

            // 1. Conditionally transition transfer log to 'failed' with audit detail
            $transferUpdated = $this->repository->updateTransferStatusWithAudit($transferId, 'failed', [
                'reason' => $cleanReason,
                'reported_by_user_id' => $reportedByUserId,
                'resolved_at' => $now,
            ]);

            if (! $transferUpdated) {
                throw new TransferConflictException("La transferencia {$transferId} ya fue resuelta o cerrada anteriormente.");
            }

            // 2. Transition Item status to 'lost' atomically inside the same transaction
            $itemUpdated = $this->repository->updateItemBranchAndStatus(
                $transfer['item_id'],
                $transfer['origin_branch_id'],
                'lost'
            );

            if (! $itemUpdated) {
                throw new TransferConflictException("No fue posible actualizar el ejemplar ID {$transfer['item_id']} a estado 'lost'.");
            }

            // 3. Detach/cancel any active reservations associated with the lost item
            $cancelledReservationUserIds = $this->repository->cancelActiveReservationsForItem(
                $transfer['item_id'],
                $cleanReason
            );

            // 4. Notify affected reader(s) if associated
            $primaryAffectedUserId = $transfer['user_id'] ?? $transfer['requested_by_user_id'] ?? null;
            $recipientIds = array_values(array_unique(array_filter(
                array_merge([$primaryAffectedUserId], $cancelledReservationUserIds),
                fn ($id) => $id !== null && $id !== ''
            )));

            $notifiedUserIds = [];
            if ($this->notifier !== null) {
                foreach ($recipientIds as $recipientId) {
                    $sent = $this->notifier->notifyUser(
                        $recipientId,
                        'Tu solicitud de préstamo intersede fue cancelada debido a una incidencia en transporte. El ejemplar fue reportado como extraviado.',
                        [
                            'type' => 'transfer_lost',
                            'title' => 'Incidencia en Transferencia ILL',
                            'transfer_id' => (int) $transferId,
                            'item_id' => (int) $transfer['item_id'],
                            'reason' => $cleanReason,
                            'reported_by_user_id' => (int) $reportedByUserId,
                        ]
                    );

                    if ($sent) {
                        $notifiedUserIds[] = $recipientId;
                    }
                }
            }

            // 5. Dispatch pure domain event via injected dispatcher (framework-agnostic)
            if ($this->eventDispatcher !== null) {
                ($this->eventDispatcher)(new ItemLostInTransitEvent(
                    transferId: $transferId,
                    itemId: $transfer['item_id'],
                    affectedUserId: $primaryAffectedUserId,
                    reportedByUserId: $reportedByUserId,
                    reason: $cleanReason,
                    reportedAt: $now
                ));
            }

            $updated = $this->repository->findById($transferId) ?? $transfer;

            return array_merge($updated, [
                'transfer_id' => (int) $transferId,
                'item_id' => (int) $transfer['item_id'],
                'status' => 'failed',
                'transfer_status' => 'failed',
                'item_status' => 'lost',
                'reason' => $cleanReason,
                'reported_by_user_id' => (int) $reportedByUserId,
                'resolved_at' => $updated['resolved_at'] ?? $now,
                'cancelled_reservations_count' => count($cancelledReservationUserIds),
                'notified_user_ids' => $notifiedUserIds,
                'message' => 'Incidencia en transporte procesada. El ejemplar ha sido marcado como extraviado.',
            ]);
        });
    }
}
