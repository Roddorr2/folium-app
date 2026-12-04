<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Exceptions\BorrowerIneligibleException;
use App\Domain\Exceptions\CirculationResourceNotFoundException;
use App\Domain\Exceptions\ItemNotAvailableException;
use App\Domain\Services\CirculationService;
use App\Http\Requests\IssueLoanRequest;
use App\Http\Resources\LoanResource;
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
                userId: $dto->userId,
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
            'data' => (new LoanResource($loan))->resolve($request),
        ], 201);
    }
}
