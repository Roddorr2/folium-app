<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\BranchDetailResource;
use App\Http\Resources\BranchSummaryResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BranchController extends Controller
{
    /**
     * GET /api/v1/branches - List all library branches with item counts (never exposes user PII).
     */
    public function index(Request $request): JsonResponse
    {
        $branches = Branch::select(['id', 'name', 'city', 'address', 'phone'])
            ->withCount('items')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => BranchSummaryResource::collection($branches)->resolve($request),
        ]);
    }

    /**
     * GET /api/v1/branches/{id} - Get single branch details with physical inventory summaries (never exposes user PII).
     */
    public function show(Request $request, string|int $id): JsonResponse
    {
        $branch = Branch::select(['id', 'name', 'city', 'address', 'phone'])
            ->withCount('items')
            ->with([
                'items:id,manifestation_id,current_branch_id,barcode,shelf_location,status',
                'items.manifestation:id,expression_id,format',
                'items.manifestation.expression:id,work_id',
                'items.manifestation.expression.work:id,title',
            ])
            ->find($id);

        if (! $branch) {
            return response()->json([
                'status' => 'error',
                'message' => 'Sede no encontrada',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => (new BranchDetailResource($branch))->resolve($request),
        ]);
    }

    /**
     * POST /api/v1/branches - Create a new library branch.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Branch::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'city' => 'nullable|string|max:100',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
        ]);

        $branch = Branch::create($validated);
        $branch->setAttribute('items_count', 0);

        return response()->json([
            'status' => 'created',
            'message' => 'Sede bibliotecaria registrada exitosamente',
            'data' => (new BranchSummaryResource($branch))->resolve($request),
        ], 201);
    }

    /**
     * PUT /api/v1/branches/{id} - Update an existing branch.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $branch = Branch::select(['id', 'name', 'city', 'address', 'phone'])
            ->withCount('items')
            ->find($id);

        if (! $branch) {
            return response()->json([
                'status' => 'error',
                'message' => 'Sede no encontrada',
            ], 404);
        }

        Gate::authorize('update', $branch);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'city' => 'sometimes|nullable|string|max:100',
            'address' => 'sometimes|nullable|string|max:255',
            'phone' => 'sometimes|nullable|string|max:50',
        ]);

        $branch->update($validated);

        return response()->json([
            'status' => 'updated',
            'message' => "Sede \"{$branch->name}\" actualizada correctamente.",
            'data' => (new BranchSummaryResource($branch))->resolve($request),
        ]);
    }

    /**
     * DELETE /api/v1/branches/{id} - Delete a branch.
     */
    public function destroy(string|int $id): JsonResponse
    {
        $branch = Branch::find($id);

        if (! $branch) {
            return response()->json([
                'status' => 'error',
                'message' => 'Sede no encontrada',
            ], 404);
        }

        Gate::authorize('delete', $branch);

        if ($branch->items()->count() > 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'No se puede eliminar la sede porque cuenta con ejemplares físicos asignados.',
            ], 422);
        }

        $branchName = $branch->name;
        $branch->delete();

        return response()->json([
            'status' => 'deleted',
            'message' => "Sede \"{$branchName}\" eliminada correctamente.",
        ]);
    }
}
