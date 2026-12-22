<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Services\BarcodeGenerator;
use App\Http\Requests\BatchStoreItemsRequest;
use App\Http\Requests\StoreExpressionRequest;
use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\StoreManifestationRequest;
use App\Http\Resources\ExpressionResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\ManifestationResource;
use App\Models\Expression;
use App\Models\Item;
use App\Models\Manifestation;
use App\Models\Work;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WemiCatalogController extends Controller
{
    private const PROTECTED_ITEM_STATUSES = ['loaned', 'in_transit', 'reserved'];

    public function __construct(
        private BarcodeGenerator $barcodeGenerator
    ) {}

    /**
     * POST /api/v1/works/{workId}/expressions - Add a new Expression to an existing Work (RF1.1).
     */
    public function storeExpression(StoreExpressionRequest $request, string|int $workId): JsonResponse
    {
        $work = Work::find($workId);
        if (! $work) {
            return response()->json(['status' => 'error', 'message' => 'Obra no encontrada.'], 404);
        }

        $validated = $request->validated();

        $expression = $work->expressions()->create([
            'language_id' => (int) $validated['language_id'],
            'type' => $validated['type'] ?? 'Texto Impreso',
            'revision_year' => isset($validated['revision_year']) ? (int) $validated['revision_year'] : null,
            'description' => $validated['description'] ?? null,
        ]);

        $expression->load([
            'language:id,code,name,native_name',
            'manifestations:id,expression_id,isbn,publisher,publication_year,format',
        ]);

        return response()->json([
            'status' => 'created',
            'message' => 'Expresión registrada correctamente.',
            'data' => (new ExpressionResource($expression))->resolve($request),
        ], 201);
    }

    /**
     * PUT /api/v1/expressions/{id} - Update an existing Expression (RF1.1).
     */
    public function updateExpression(Request $request, string|int $id): JsonResponse
    {
        Gate::authorize('manage-catalog');

        $expression = Expression::find($id);
        if (! $expression) {
            return response()->json(['status' => 'error', 'message' => 'Expresión no encontrada.'], 404);
        }

        $validated = $request->validate([
            'language_id' => ['sometimes', 'required', 'integer', 'exists:languages,id'],
            'type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'revision_year' => ['sometimes', 'nullable', 'integer', 'min:1000', 'max:'.((int) date('Y') + 5)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $expression->update($validated);
        $expression->load([
            'language:id,code,name,native_name',
            'manifestations:id,expression_id,isbn,publisher,publication_year,format',
            'manifestations.items:id,manifestation_id,home_branch_id,current_branch_id,barcode,shelf_location,status',
            'manifestations.items.currentBranch:id,name',
        ]);

        return response()->json([
            'status' => 'updated',
            'message' => 'Expresión actualizada correctamente.',
            'data' => (new ExpressionResource($expression))->resolve($request),
        ]);
    }

    /**
     * DELETE /api/v1/expressions/{id} - Delete an Expression if no child items are actively circulating.
     */
    public function destroyExpression(string|int $id): JsonResponse
    {
        Gate::authorize('manage-catalog');

        $expression = Expression::find($id);
        if (! $expression) {
            return response()->json(['status' => 'error', 'message' => 'Expresión no encontrada.'], 404);
        }

        $hasActiveCirculation = Item::whereHas('manifestation', fn ($q) => $q->where('expression_id', $expression->id))
            ->whereIn('status', self::PROTECTED_ITEM_STATUSES)
            ->exists();

        if ($hasActiveCirculation) {
            return response()->json([
                'status' => 'error',
                'message' => 'No se puede eliminar esta expresión porque contiene ejemplares prestados, reservados o en tránsito.',
            ], 422);
        }

        $expression->delete();

        return response()->json([
            'status' => 'deleted',
            'message' => 'Expresión eliminada correctamente del catálogo.',
        ]);
    }

    /**
     * POST /api/v1/expressions/{expressionId}/manifestations - Add a new Manifestation (edition/ISBN) (RF1.1).
     */
    public function storeManifestation(StoreManifestationRequest $request, string|int $expressionId): JsonResponse
    {
        $expression = Expression::find($expressionId);
        if (! $expression) {
            return response()->json(['status' => 'error', 'message' => 'Expresión no encontrada.'], 404);
        }

        $validated = $request->validated();

        $manifestation = $expression->manifestations()->create([
            'format' => trim((string) $validated['format']),
            'isbn' => isset($validated['isbn']) && trim((string) $validated['isbn']) !== '' ? trim((string) $validated['isbn']) : null,
            'publisher' => isset($validated['publisher']) && trim((string) $validated['publisher']) !== '' ? trim((string) $validated['publisher']) : null,
            'publication_year' => isset($validated['publication_year']) ? (int) $validated['publication_year'] : null,
        ]);

        $manifestation->setRelation('items', collect());

        return response()->json([
            'status' => 'created',
            'message' => 'Edición registrada correctamente.',
            'data' => (new ManifestationResource($manifestation))->resolve($request),
        ], 201);
    }

    /**
     * PUT /api/v1/manifestations/{id} - Update an existing Manifestation (RF1.1).
     */
    public function updateManifestation(Request $request, string|int $id): JsonResponse
    {
        Gate::authorize('manage-catalog');

        $manifestation = Manifestation::find($id);
        if (! $manifestation) {
            return response()->json(['status' => 'error', 'message' => 'Edición no encontrada.'], 404);
        }

        $validated = $request->validate([
            'format' => ['sometimes', 'required', 'string', 'max:150'],
            'isbn' => ['sometimes', 'nullable', 'string', 'max:50'],
            'publisher' => ['sometimes', 'nullable', 'string', 'max:255'],
            'publication_year' => ['sometimes', 'nullable', 'integer', 'min:1000', 'max:'.((int) date('Y') + 5)],
        ]);

        $manifestation->update($validated);
        $manifestation->load([
            'items:id,manifestation_id,home_branch_id,current_branch_id,barcode,shelf_location,status',
            'items.currentBranch:id,name',
        ]);

        return response()->json([
            'status' => 'updated',
            'message' => 'Edición actualizada correctamente.',
            'data' => (new ManifestationResource($manifestation))->resolve($request),
        ]);
    }

    /**
     * DELETE /api/v1/manifestations/{id} - Delete a Manifestation if no child items are actively circulating.
     */
    public function destroyManifestation(string|int $id): JsonResponse
    {
        Gate::authorize('manage-catalog');

        $manifestation = Manifestation::find($id);
        if (! $manifestation) {
            return response()->json(['status' => 'error', 'message' => 'Edición no encontrada.'], 404);
        }

        if ($manifestation->items()->whereIn('status', self::PROTECTED_ITEM_STATUSES)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No se puede eliminar esta edición porque tiene ejemplares prestados, reservados o en tránsito.',
            ], 422);
        }

        $manifestation->delete();

        return response()->json([
            'status' => 'deleted',
            'message' => 'Edición eliminada correctamente del catálogo.',
        ]);
    }

    /**
     * POST /api/v1/manifestations/{manifestationId}/items - Register a single physical Item (RF1.1 / RF1.3 / RF1.4 / CAT-02).
     */
    public function storeItem(StoreItemRequest $request, string|int $manifestationId): JsonResponse
    {
        $manifestation = Manifestation::find($manifestationId);
        if (! $manifestation) {
            return response()->json(['status' => 'error', 'message' => 'Edición no encontrada.'], 404);
        }

        $validated = $request->validated();
        $branchId = (int) $validated['branch_id'];
        $manualBarcode = isset($validated['barcode']) && trim((string) $validated['barcode']) !== ''
            ? trim((string) $validated['barcode'])
            : null;
        $shelfLocation = isset($validated['shelf_location']) && trim((string) $validated['shelf_location']) !== ''
            ? trim((string) $validated['shelf_location'])
            : null;
        $prefix = isset($validated['prefix']) && trim((string) $validated['prefix']) !== ''
            ? trim((string) $validated['prefix'])
            : BarcodeGenerator::DEFAULT_PREFIX;

        $item = DB::transaction(function () use ($manifestation, $branchId, $manualBarcode, $shelfLocation, $prefix): Item {
            $barcode = $manualBarcode ?? $this->barcodeGenerator->generateSingle($prefix);

            return $manifestation->items()->create([
                'home_branch_id' => $branchId,
                'current_branch_id' => $branchId,
                'barcode' => $barcode,
                'shelf_location' => $shelfLocation,
                'status' => 'available',
            ]);
        });

        $item->load('currentBranch:id,name');

        return response()->json([
            'status' => 'created',
            'message' => "Ejemplar \"{$item->barcode}\" registrado correctamente.",
            'data' => (new ItemResource($item))->resolve($request),
        ], 201);
    }

    /**
     * POST /api/v1/manifestations/{manifestationId}/items/batch - Batch register N items with unique sequential barcodes (US2-02 / RF1.3 / RF1.4).
     */
    public function batchStoreItems(BatchStoreItemsRequest $request, string|int $manifestationId): JsonResponse
    {
        $manifestation = Manifestation::find($manifestationId);
        if (! $manifestation) {
            return response()->json(['status' => 'error', 'message' => 'Edición no encontrada.'], 404);
        }

        $validated = $request->validated();
        $branchId = (int) $validated['branch_id'];
        $quantity = (int) $validated['quantity'];
        $shelfLocation = isset($validated['shelf_location']) && trim((string) $validated['shelf_location']) !== ''
            ? trim((string) $validated['shelf_location'])
            : null;
        $prefix = isset($validated['prefix']) && trim((string) $validated['prefix']) !== ''
            ? trim((string) $validated['prefix'])
            : BarcodeGenerator::DEFAULT_PREFIX;

        $createdItems = DB::transaction(function () use ($manifestation, $branchId, $quantity, $shelfLocation, $prefix) {
            $barcodes = $this->barcodeGenerator->generateBatch($quantity, $prefix);
            $items = new EloquentCollection;

            foreach ($barcodes as $barcode) {
                $items->push($manifestation->items()->create([
                    'home_branch_id' => $branchId,
                    'current_branch_id' => $branchId,
                    'barcode' => $barcode,
                    'shelf_location' => $shelfLocation,
                    'status' => 'available',
                ]));
            }

            return $items;
        });

        $createdItems->load('currentBranch:id,name');

        return response()->json([
            'status' => 'created',
            'message' => "Se registraron {$quantity} ejemplares con códigos de barras secuenciales únicos.",
            'count' => $createdItems->count(),
            'data' => ItemResource::collection($createdItems)->resolve($request),
        ], 201);
    }

    /**
     * PUT /api/v1/items/{id} - Update physical Item shelf location, branch, or barcode (RF1.1 / RF1.3 / RF1.4).
     */
    public function updateItem(Request $request, string|int $id): JsonResponse
    {
        Gate::authorize('manage-catalog');

        $item = Item::find($id);
        if (! $item) {
            return response()->json(['status' => 'error', 'message' => 'Ejemplar no encontrado.'], 404);
        }

        $validated = $request->validate([
            'barcode' => ['sometimes', 'required', 'string', 'max:80', Rule::unique('items', 'barcode')->ignore($item->id)],
            'shelf_location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'branch_id' => ['sometimes', 'required', 'integer', 'exists:branches,id'],
        ]);

        $updates = [];
        if (array_key_exists('barcode', $validated)) {
            $updates['barcode'] = trim((string) $validated['barcode']);
        }
        if (array_key_exists('shelf_location', $validated)) {
            $updates['shelf_location'] = $validated['shelf_location'] !== null && trim((string) $validated['shelf_location']) !== ''
                ? trim((string) $validated['shelf_location'])
                : null;
        }
        if (array_key_exists('branch_id', $validated)) {
            if (in_array($item->status, self::PROTECTED_ITEM_STATUSES, true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No se puede reasignar la sede de un ejemplar mientras está prestado, reservado o en tránsito.',
                ], 422);
            }
            $updates['home_branch_id'] = (int) $validated['branch_id'];
            $updates['current_branch_id'] = (int) $validated['branch_id'];
        }

        if (! empty($updates)) {
            $item->update($updates);
        }

        $item->load('currentBranch:id,name');

        return response()->json([
            'status' => 'updated',
            'message' => "Ejemplar \"{$item->barcode}\" actualizado correctamente.",
            'data' => (new ItemResource($item))->resolve($request),
        ]);
    }

    /**
     * DELETE /api/v1/items/{id} - Remove a non-circulating physical Item from the catalog.
     */
    public function destroyItem(string|int $id): JsonResponse
    {
        Gate::authorize('manage-catalog');

        $item = Item::find($id);
        if (! $item) {
            return response()->json(['status' => 'error', 'message' => 'Ejemplar no encontrado.'], 404);
        }

        if (in_array($item->status, self::PROTECTED_ITEM_STATUSES, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'No se puede eliminar un ejemplar que está prestado, reservado o en tránsito.',
            ], 422);
        }

        $barcode = $item->barcode;
        $item->delete();

        return response()->json([
            'status' => 'deleted',
            'message' => "Ejemplar \"{$barcode}\" eliminado correctamente del inventario.",
        ]);
    }
}
