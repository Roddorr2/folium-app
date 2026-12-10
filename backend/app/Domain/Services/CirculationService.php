<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Domain\Exceptions\BorrowerIneligibleException;
use App\Domain\Exceptions\CirculationResourceNotFoundException;
use App\Domain\Exceptions\ItemNotAvailableException;
use App\Domain\Exceptions\LoanReturnConflictException;
use DateTimeImmutable;
use DateTimeInterface;

class CirculationService
{
    public const DEFAULT_MAX_ACTIVE_LOANS = 5;

    public const DEFAULT_LOAN_DAYS = 14;

    public const DEFAULT_OVERDUE_SUSPENSION_MULTIPLIER = 1;

    public function __construct(
        private CirculationRepositoryInterface $repository,
        private int $maxActiveLoans = self::DEFAULT_MAX_ACTIVE_LOANS,
        private int $defaultLoanDays = self::DEFAULT_LOAN_DAYS,
        private int $overdueSuspensionMultiplier = self::DEFAULT_OVERDUE_SUSPENSION_MULTIPLIER
    ) {}

    /**
     * Create a new checkout loan for an item (RF2.1 / RF2.2 / US3-01).
     *
     * @param  (callable(int|string): void)|null  $authorizeBranch
     */
    public function issueLoan(string $barcode, string $borrowerIdentifier, ?callable $authorizeBranch = null, ?DateTimeImmutable $now = null): array
    {
        $issuedAt = $now ?? new DateTimeImmutable;
        $normalizedIdentifier = trim($borrowerIdentifier);

        return $this->repository->transaction(function () use ($barcode, $normalizedIdentifier, $authorizeBranch, $issuedAt): array {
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

            $borrower = $this->repository->findBorrowerByIdentifier($normalizedIdentifier);
            if (! $borrower) {
                throw new CirculationResourceNotFoundException("No se encontró ningún usuario registrado con el DNI o correo '{$normalizedIdentifier}'.");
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

            $activeLoansCount = $this->repository->countUserActiveLoans($borrower['id']);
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
                'borrower' => [
                    'id' => $borrower['id'],
                    'name' => $borrower['name'] ?? null,
                    'email' => $borrower['email'] ?? null,
                    'dni' => $borrower['dni'] ?? null,
                ],
            ]);
        });
    }

    /**
     * Process return of a loaned item scanned by barcode with cross-branch repatriation (RF2.5 / US3-04)
     * and automatic overdue suspension calculation (US3-03).
     */
    public function returnLoanByBarcode(
        string $barcode,
        string|int|null $receivingBranchId = null,
        string|int|null $actorUserId = null,
        ?DateTimeImmutable $now = null
    ): array {
        $returnedAt = $now ?? new DateTimeImmutable;

        return $this->repository->transaction(function () use ($barcode, $receivingBranchId, $actorUserId, $returnedAt): array {
            $item = $this->repository->findItemByBarcodeForUpdate($barcode);
            if (! $item) {
                throw new CirculationResourceNotFoundException("El ejemplar con código de barras {$barcode} no existe.");
            }

            $loan = $this->repository->findActiveLoanByItemId($item['id']);
            if (! $loan) {
                throw new LoanReturnConflictException("El ejemplar con código de barras {$barcode} no tiene un préstamo activo para devolver.");
            }

            return $this->processLockedLoanReturn($loan, $item, $receivingBranchId, $actorUserId, $returnedAt);
        });
    }

    /**
     * Process return of a loaned item by loan ID with cross-branch repatriation handling (RF2.5 / US3-04)
     * and automatic overdue suspension calculation (US3-03).
     */
    public function returnLoan(
        string|int $loanId,
        string|int|null $receivingBranchId = null,
        string|int|null $actorUserId = null,
        ?DateTimeImmutable $now = null
    ): array {
        $returnedAt = $now ?? new DateTimeImmutable;

        return $this->repository->transaction(function () use ($loanId, $receivingBranchId, $actorUserId, $returnedAt): array {
            $loan = $this->repository->findLoanById($loanId);
            if (! $loan) {
                throw new CirculationResourceNotFoundException("El préstamo ID {$loanId} no existe.");
            }

            if (($loan['returned_at'] ?? null) !== null) {
                throw new LoanReturnConflictException("El préstamo ID {$loanId} ya fue devuelto anteriormente.");
            }

            $item = $this->repository->findItemById($loan['item_id']);
            if (! $item) {
                throw new CirculationResourceNotFoundException('El ejemplar asociado al préstamo no fue encontrado.');
            }

            return $this->processLockedLoanReturn($loan, $item, $receivingBranchId, $actorUserId, $returnedAt);
        });
    }

    /**
     * Shared atomic return processor for both barcode and loan-ID entry points.
     */
    private function processLockedLoanReturn(
        array $loan,
        array $item,
        string|int|null $receivingBranchId,
        string|int|null $actorUserId,
        DateTimeImmutable $returnedAt
    ): array {
        $loanId = $loan['id'];

        // 1. Atomically close the active loan (guards against double-return race conditions)
        $closed = $this->repository->markReturned($loanId, $returnedAt, $receivingBranchId);
        if (! $closed) {
            throw new LoanReturnConflictException("No fue posible procesar la devolución del préstamo {$loanId} porque ya fue cerrado.");
        }

        // 2. US3-03: Automatic overdue suspension calculation
        $overdueDays = 0;
        $suspensionApplied = false;
        $suspendedUntilIso = null;

        if (! empty($loan['due_date'])) {
            $dueDateOnly = new DateTimeImmutable((string) $loan['due_date'], $returnedAt->getTimezone());
            $returnDateOnly = $returnedAt->setTime(0, 0, 0);

            if ($returnDateOnly > $dueDateOnly) {
                $overdueDays = (int) $dueDateOnly->diff($returnDateOnly)->days;
            }
        }

        if ($overdueDays > 0 && $this->overdueSuspensionMultiplier > 0 && ! empty($loan['user_id'])) {
            $suspensionDays = $overdueDays * $this->overdueSuspensionMultiplier;
            $proposedSuspendedUntil = $returnedAt->modify("+{$suspensionDays} days");

            $effectiveSuspendedUntil = $proposedSuspendedUntil;
            $borrower = $this->repository->findBorrowerById($loan['user_id']);
            $existingRaw = $borrower['suspended_until'] ?? null;

            if ($existingRaw !== null && $existingRaw !== '') {
                $existingSuspendedUntil = $existingRaw instanceof DateTimeImmutable
                    ? $existingRaw
                    : new DateTimeImmutable((string) $existingRaw);

                if ($existingSuspendedUntil > $proposedSuspendedUntil) {
                    $effectiveSuspendedUntil = $existingSuspendedUntil;
                }
            }

            $this->repository->suspendBorrowerUntil($loan['user_id'], $effectiveSuspendedUntil);
            $suspensionApplied = true;
            $suspendedUntilIso = $effectiveSuspendedUntil->format(DateTimeInterface::ATOM);
        }

        // 3. RF2.5: Cross-branch return check (receiving branch != home branch)
        $homeBranchId = $item['home_branch_id'] ?? $item['branch_id'] ?? null;
        $effectiveReceivingBranchId = $receivingBranchId ?? $homeBranchId;
        $isCrossBranchReturn = $effectiveReceivingBranchId !== null
            && $homeBranchId !== null
            && (int) $effectiveReceivingBranchId !== (int) $homeBranchId;

        if ($isCrossBranchReturn) {
            // Item physically arrives at receiving branch in 'in_transit', NEVER 'available'
            $this->repository->updateItemState($item['id'], 'in_transit', $effectiveReceivingBranchId);

            $repatriationTransfer = $this->repository->createRepatriationTransfer([
                'item_id' => $item['id'],
                'origin_branch_id' => $effectiveReceivingBranchId,
                'destination_branch_id' => $homeBranchId,
                'user_id' => $loan['user_id'] ?? null,
                'requested_by_user_id' => $actorUserId,
                'status' => 'in_transit',
                'reason' => 'repatriation',
            ]);

            return [
                'loan_id' => $loanId,
                'item_id' => $item['id'],
                'barcode' => $item['barcode'] ?? null,
                'user_id' => $loan['user_id'] ?? null,
                'due_date' => $loan['due_date'] ?? null,
                'returned_at' => $returnedAt->format(DateTimeInterface::ATOM),
                'status' => 'returned',
                'item_status' => 'in_transit',
                'repatriation_required' => true,
                'receiving_branch_id' => $effectiveReceivingBranchId !== null ? (int) $effectiveReceivingBranchId : null,
                'home_branch_id' => $homeBranchId !== null ? (int) $homeBranchId : null,
                'overdue_days' => $overdueDays,
                'suspension_applied' => $suspensionApplied,
                'suspended_until' => $suspendedUntilIso,
                'transfer' => $repatriationTransfer,
                'message' => 'Devolución registrada. El ejemplar fue puesto en tránsito para repatriación a su sede de origen.',
            ];
        }

        // 4. Home-branch return: check pending reservations (RF2.4 hook) or mark available
        $workId = $item['work_id'] ?? $item['manifestation_id'] ?? $item['id'];
        $hasReservations = $this->repository->hasActiveReservations($workId);
        $nextItemStatus = $hasReservations ? 'reserved' : 'available';

        $this->repository->updateItemState($item['id'], $nextItemStatus, $homeBranchId);

        return [
            'loan_id' => $loanId,
            'item_id' => $item['id'],
            'barcode' => $item['barcode'] ?? null,
            'user_id' => $loan['user_id'] ?? null,
            'due_date' => $loan['due_date'] ?? null,
            'returned_at' => $returnedAt->format(DateTimeInterface::ATOM),
            'status' => 'returned',
            'item_status' => $nextItemStatus,
            'repatriation_required' => false,
            'receiving_branch_id' => $effectiveReceivingBranchId !== null ? (int) $effectiveReceivingBranchId : null,
            'home_branch_id' => $homeBranchId !== null ? (int) $homeBranchId : null,
            'overdue_days' => $overdueDays,
            'suspension_applied' => $suspensionApplied,
            'suspended_until' => $suspendedUntilIso,
            'transfer' => null,
            'message' => 'Devolución procesada exitosamente en sede de origen.',
        ];
    }
}
