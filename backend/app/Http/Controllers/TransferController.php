<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Exceptions\TransferConflictException;
use App\Domain\Exceptions\TransferNotFoundException;
use App\Domain\Services\TransferService;
use App\Http\Requests\InitiateTransferRequest;
use App\Http\Requests\MarkTransferLostRequest;
use App\Http\Requests\ReceiveTransferRequest;
use App\Http\Resources\TransferDetailResource;
use App\Http\Resources\TransferSummaryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TransferController extends Controller
{
    public function __construct(
        private TransferService $transferService
    ) {}

    /**
     * GET /api/v1/transfers - List transfer requests (branch-scoped for local librarians).
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('view-transfers');

        $validated = $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'in:pending,in_transit,completed,failed,lost,all'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
        ]);

        $user = $request->user();
        $status = $validated['status'] ?? null;

        // Branch isolation (RNF2.4): local librarians only see transfers involving their assigned branch
        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            $branchId = $validated['branch_id'] ?? null;
        } else {
            $branchId = $user->branch_id;
        }

        $transfers = $this->transferService->listTransfers($status, $branchId);

        return response()->json([
            'status' => 'success',
            'data' => TransferSummaryResource::collection($transfers)->resolve($request),
        ]);
    }

    /**
     * POST /api/v1/transfers - Initiate an interlibrary transfer (RF5.2 / US4-02).
     */
    public function store(InitiateTransferRequest $request): JsonResponse
    {
        $dto = $request->toDTO();
        $actor = $request->user();

        try {
            $transfer = $this->transferService->initiateTransfer(
                itemId: $dto->itemId,
                originBranchId: $dto->originBranchId,
                destinationBranchId: $dto->destinationBranchId,
                requestedByUserId: $actor?->id,
                beneficiaryUserId: $actor?->id,
                reason: $dto->reason,
            );
        } catch (TransferNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'resource_not_found',
                'message' => $e->getMessage(),
            ], 404);
        } catch (TransferConflictException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'transfer_conflict',
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'created',
            'message' => $transfer['detail'] ?? 'Transferencia registrada exitosamente.',
            'data' => (new TransferDetailResource($transfer))->resolve($request),
        ], 201);
    }

    /**
     * POST /api/v1/transfers/{id}/receive - Confirm receipt at destination branch (RF5.3 / US4-03 / ILL-01).
     */
    public function receive(ReceiveTransferRequest $request, string|int $id): JsonResponse
    {
        try {
            $result = $this->transferService->confirmReceipt(
                transferId: $id,
                destinationBranchId: $request->explicitDestinationBranchId(),
                shelfLocation: $request->normalizedShelfLocation(),
                authorizeDestination: fn (int|string $destinationBranchId) => Gate::authorize('receive-transfer', $destinationBranchId),
            );
        } catch (TransferNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'resource_not_found',
                'message' => $e->getMessage(),
            ], 404);
        } catch (TransferConflictException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'transfer_conflict',
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'completed',
            'message' => $result['message'] ?? 'Recepción de transferencia confirmada exitosamente.',
            'data' => (new TransferDetailResource($result))->resolve($request),
        ], 200);
    }

    /**
     * POST /api/v1/transfers/{id}/mark-lost - Declare transit loss / incident (RF5.6 / US4-04 / ILL-02).
     */
    public function markLost(MarkTransferLostRequest $request, string|int $id): JsonResponse
    {
        try {
            $result = $this->transferService->markAsLost(
                transferId: $id,
                reason: $request->normalizedReason(),
                reportedByUserId: $request->user()->id,
            );
        } catch (TransferNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'resource_not_found',
                'message' => $e->getMessage(),
            ], 404);
        } catch (TransferConflictException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'transfer_conflict',
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'failed',
            'message' => $result['message'] ?? 'Incidencia en transporte procesada. El ejemplar ha sido marcado como extraviado.',
            'data' => (new TransferDetailResource($result))->resolve($request),
        ], 200);
    }
}
