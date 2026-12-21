<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Exceptions\ReservationConflictException;
use App\Domain\Exceptions\ReservationIneligibleException;
use App\Domain\Exceptions\ReservationNotFoundException;
use App\Domain\Services\ReservationService;
use App\Http\Requests\CreateReservationRequest;
use App\Http\Resources\ReservationDetailResource;
use App\Http\Resources\ReservationSummaryResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReservationController extends Controller
{
    public function __construct(
        private ReservationService $reservationService
    ) {}

    /**
     * GET /api/v1/reservations
     * - scope=mine (or non-circulation user): authenticated user's own reservations (ReservationSummaryResource)
     * - scope=staff (admin/network_librarian/branch-scoped librarian): pickup queue with borrower metadata (ReservationDetailResource)
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'in:active,pending,ready,fulfilled,cancelled,expired,all'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'scope' => ['sometimes', 'nullable', 'string', 'in:mine,staff'],
        ]);

        $user = $request->user();
        $status = $validated['status'] ?? 'active';
        $requestedScope = $validated['scope'] ?? null;

        $isStaffView = $requestedScope === 'staff'
            || ($requestedScope === null && Gate::forUser($user)->allows('view-staff-reservations'));

        if ($requestedScope === 'staff') {
            Gate::authorize('view-staff-reservations');
        }

        if ($isStaffView) {
            $branchId = ($user->isAdmin() || $user->isNetworkLibrarian())
                ? ($validated['branch_id'] ?? null)
                : $user->branch_id;

            $reservations = $this->reservationService->listReservations(
                status: $status,
                userId: null,
                branchId: $branchId
            );

            return response()->json([
                'status' => 'success',
                'data' => ReservationDetailResource::collection($reservations)->resolve($request),
            ]);
        }

        $reservations = $this->reservationService->listReservations(
            status: $status,
            userId: $user->id,
            branchId: null
        );

        return response()->json([
            'status' => 'success',
            'data' => ReservationSummaryResource::collection($reservations)->resolve($request),
        ]);
    }

    /**
     * POST /api/v1/reservations - Place authenticated user onto FIFO reservation queue (RF2.4 / US3-02).
     */
    public function store(CreateReservationRequest $request): JsonResponse
    {
        $actor = $request->user();
        $pickupBranchId = $request->pickupBranchId()
            ?? $actor->branch_id
            ?? (int) (Branch::orderBy('id')->value('id') ?? 1);

        try {
            $reservation = $this->reservationService->createReservation(
                workId: $request->workId(),
                userId: $actor->id,
                pickupBranchId: $pickupBranchId
            );
        } catch (ReservationNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'resource_not_found',
                'message' => $e->getMessage(),
            ], 404);
        } catch (ReservationConflictException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'reservation_conflict',
                'message' => $e->getMessage(),
            ], 409);
        } catch (ReservationIneligibleException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'borrower_ineligible',
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'created',
            'message' => 'Reserva registrada exitosamente en la cola FIFO.',
            'data' => (new ReservationDetailResource($reservation))->resolve($request),
        ], 201);
    }

    /**
     * DELETE /api/v1/reservations/{id} - Cancel active reservation (cascades FIFO reassignment if item was ready).
     */
    public function destroy(Request $request, string|int $id): JsonResponse
    {
        try {
            $result = $this->reservationService->cancelReservation(
                reservationId: $id,
                authorizeReservation: fn (array $reservation) => Gate::authorize('cancel-reservation', [
                    $reservation['user_id'],
                    $reservation['pickup_branch_id'] ?? null,
                ]),
            );
        } catch (ReservationNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'resource_not_found',
                'message' => $e->getMessage(),
            ], 404);
        } catch (ReservationConflictException $e) {
            return response()->json([
                'status' => 'error',
                'code' => 'reservation_conflict',
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'cancelled',
            'message' => 'Reserva cancelada correctamente.',
            'data' => (new ReservationDetailResource($result))->resolve($request),
        ], 200);
    }
}
