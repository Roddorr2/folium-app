<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Exceptions\BorrowerIneligibleException;
use App\Domain\Exceptions\CirculationResourceNotFoundException;
use App\Domain\Exceptions\ItemNotAvailableException;
use App\Domain\Exceptions\LoanReturnConflictException;
use App\Domain\Services\CirculationService;
use App\Http\Requests\IssueLoanRequest;
use App\Http\Requests\ReturnLoanRequest;
use App\Http\Resources\LoanDetailResource;
use App\Http\Resources\LoanReturnResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class LoanController extends Controller
{
    public function __construct(
        private CirculationService $circulationService
    ) {}

    /**
     * POST /api/v1/loans - Issue a physical item loan (RF2.1 / RF2.2 / US3-01).
     */
    public function store(IssueLoanRequest $request): JsonResponse
    {
        $dto = $request->toDTO();

        try {
            $loan = $this->circulationService->issueLoan(
                barcode: $dto->barcode,
                borrowerIdentifier: $dto->borrowerIdentifier,
                authorizeBranch: fn (int|string $branchId) => Gate::authorize('issue-loan', $branchId),
            );
        } catch (CirculationResourceNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'resource_not_found',
                'message' => $e->getMessage(),
            ], 404);
        } catch (ItemNotAvailableException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'item_not_available',
                'message' => $e->getMessage(),
            ], 409);
        } catch (BorrowerIneligibleException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'borrower_ineligible',
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'created',
            'message' => 'Préstamo registrado exitosamente',
            'data' => (new LoanDetailResource($loan))->resolve($request),
        ], 201);
    }

    /**
     * POST /api/v1/loans/return - Return an active loan by item barcode (RF2.5 / US3-03 / US3-04).
     */
    public function returnByBarcode(ReturnLoanRequest $request): JsonResponse
    {
        $receivingBranchId = $request->resolveReceivingBranchId();
        if ($receivingBranchId === null) {
            return response()->json([
                'status' => 'error',
                'code' => 'receiving_branch_required',
                'message' => 'Debe especificar la sede receptora para procesar la devolución.',
            ], 422);
        }

        Gate::authorize('return-loan', $receivingBranchId);

        try {
            $result = $this->circulationService->returnLoanByBarcode(
                barcode: $request->normalizedBarcode(),
                receivingBranchId: $receivingBranchId,
                actorUserId: $request->user()?->id,
            );
        } catch (CirculationResourceNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'resource_not_found',
                'message' => $e->getMessage(),
            ], 404);
        } catch (LoanReturnConflictException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'no_active_loan',
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'returned',
            'message' => $result['message'] ?? 'Devolución procesada exitosamente.',
            'data' => (new LoanReturnResource($result))->resolve($request),
        ], 200);
    }
}
