<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Domain\Exceptions\BorrowerIneligibleException;
use App\Domain\Exceptions\CirculationResourceNotFoundException;
use App\Domain\Exceptions\ItemNotAvailableException;
use DateTimeImmutable;
use DomainException;

class CirculationService
{
    public const DEFAULT_MAX_ACTIVE_LOANS = 5;

    public const DEFAULT_LOAN_DAYS = 14;

    public function __construct(
        private CirculationRepositoryInterface $repository,
        private int $maxActiveLoans = self::DEFAULT_MAX_ACTIVE_LOANS,
        private int $defaultLoanDays = self::DEFAULT_LOAN_DAYS
    ) {}

    /**
     * Create a new checkout loan for an item (RF2.1 / RF2.2 / US3-01).
     *
     * @param  (callable(int|string): void)|null  $authorizeBranch
     */
    public function issueLoan(string $barcode, string|int $userId, ?callable $authorizeBranch = null, ?DateTimeImmutable $now = null): array
    {
        $issuedAt = $now ?? new DateTimeImmutable;

        return $this->repository->transaction(function () use ($barcode, $userId, $authorizeBranch, $issuedAt): array {
            $item = $this->repository->findItemByBarcodeForUpdate($barcode);
            if (! $item) {
                throw new CirculationResourceNotFoundException("El ejemplar con código de barras {$barcode} no existe.");
            }

            $checkoutBranchId = $item['current_branch_id'] ?? $item['home_branch_id'] ?? null;
            if ($authorizeBranch !== null && $checkoutBranchId !== null) {
                $authorizeBranch($checkoutBranchId);
            }

            $currentStatus = (string) ($item['status'] ?? '');
            if ($currentStatus !== 'available') {
                throw new ItemNotAvailableException("El ejemplar no se encuentra disponible para préstamo (Estado: {$currentStatus}).");
            }

            $borrower = $this->repository->findBorrowerById($userId);
            if (! $borrower) {
                throw new CirculationResourceNotFoundException("El usuario ID {$userId} no existe.");
            }

            $suspendedUntilRaw = $borrower['suspended_until'] ?? null;
            if ($suspendedUntilRaw !== null && $suspendedUntilRaw !== '') {
                $suspendedUntil = $suspendedUntilRaw instanceof DateTimeImmutable
                    ? $suspendedUntilRaw
                    : new DateTimeImmutable((string) $suspendedUntilRaw);

                if ($suspendedUntil > $issuedAt) {
                    throw new BorrowerIneligibleException(
                        'El usuario se encuentra suspendido hasta '.$suspendedUntil->format('Y-m-d').' y no puede recibir préstamos.'
                    );
                }
            }

            $activeLoansCount = $this->repository->countUserActiveLoans($userId);
            if ($activeLoansCount >= $this->maxActiveLoans) {
                throw new BorrowerIneligibleException(
                    'El usuario ha alcanzado el límite máximo de '.$this->maxActiveLoans.' préstamos activos.'
                );
            }

            $transitioned = $this->repository->transitionItemStatusFrom($item['id'], 'available', 'loaned');
            if (! $transitioned) {
                throw new ItemNotAvailableException(
                    "El ejemplar con código de barras {$barcode} ya no se encuentra disponible para préstamo."
                );
            }

            $dueDate = $issuedAt->modify('+'.$this->defaultLoanDays.' days');

            $loan = $this->repository->createLoan([
                'item_id' => $item['id'],
                'user_id' => $borrower['id'],
                'checkout_branch_id' => $checkoutBranchId,
                'due_date' => $dueDate->format('Y-m-d'),
                'returned_at' => null,
            ]);

            return array_merge($loan, [
                'barcode' => $item['barcode'] ?? $barcode,
                'item_status' => 'loaned',
            ]);
        });
    }

    /**
     * Process return of a loaned item with cross-branch repatriation handling (RF2.5 / US3-04).
     */
    public function returnLoan(string|int $loanId, string|int|null $receivingBranchId = null): array
    {
        return $this->repository->transaction(function () use ($loanId, $receivingBranchId): array {
            $now = new DateTimeImmutable;

            $loan = $this->repository->findLoanById($loanId);
            if (! $loan) {
                throw new DomainException("El préstamo ID {$loanId} no existe.");
            }

            $item = $this->repository->findItemById($loan['item_id']);
            if (! $item) {
                throw new DomainException('El ejemplar asociado al préstamo no fue encontrado.');
            }

            // 1. Close current loan
            $success = $this->repository->markReturned($loanId, $now);
            if (! $success) {
                throw new DomainException("No fue posible procesar la devolución del préstamo {$loanId}.");
            }

            // 2. Check cross-branch return (receiving branch != home branch)
            $homeBranchId = $item['home_branch_id'] ?? $item['branch_id'] ?? null;
            $isCrossBranchReturn = $receivingBranchId !== null
                && $homeBranchId !== null
                && (int) $receivingBranchId !== (int) $homeBranchId;

            if ($isCrossBranchReturn) {
                // RF2.5: Transición automática a 'in_transit' hacia la sede propietaria
                $this->repository->updateItemStatus($item['id'], 'in_transit');

                $repatriationTransfer = $this->repository->createRepatriationTransfer([
                    'item_id' => $item['id'],
                    'origin_branch_id' => $receivingBranchId,
                    'destination_branch_id' => $homeBranchId,
                    'status' => 'in_transit',
                    'reason' => 'repatriation',
                ]);

                return [
                    'loan_id' => $loanId,
                    'item_id' => $item['id'],
                    'returned_at' => $now->format('Y-m-d H:i:s'),
                    'status' => 'returned',
                    'item_status' => 'in_transit',
                    'repatriation_required' => true,
                    'receiving_branch_id' => $receivingBranchId,
                    'home_branch_id' => $homeBranchId,
                    'transfer' => $repatriationTransfer,
                    'message' => 'Devolución registrada. El ejemplar debe ser repatriado a su sede de origen.',
                ];
            }

            // Flujo habitual en sede propia: evaluar reservas FIFO o marcar disponible
            $workId = $item['work_id'] ?? $item['manifestation_id'] ?? $item['id'];
            $hasReservations = $this->repository->hasActiveReservations($workId);

            if ($hasReservations) {
                $this->repository->updateItemStatus($item['id'], 'reserved');
            } else {
                $this->repository->updateItemStatus($item['id'], 'available');
            }

            return [
                'loan_id' => $loanId,
                'item_id' => $item['id'],
                'returned_at' => $now->format('Y-m-d H:i:s'),
                'status' => 'returned',
                'item_status' => $hasReservations ? 'reserved' : 'available',
                'repatriation_required' => false,
                'message' => 'Devolución procesada exitosamente en sede de origen.',
            ];
        });
    }
}
