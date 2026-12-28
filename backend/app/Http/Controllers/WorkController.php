<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Contracts\SearcherInterface;
use App\Domain\Services\BarcodeGenerator;
use App\Http\Requests\WorkQueryRequest;
use App\Http\Resources\WorkDetailResource;
use App\Http\Resources\WorkSummaryResource;
use App\Infrastructure\Search\SearchEngineUnavailableException;
use App\Models\Author;
use App\Models\Language;
use App\Models\Subject;
use App\Models\Work;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WorkController extends Controller
{
    public function __construct(
        private BarcodeGenerator $barcodeGenerator,
        private SearcherInterface $searcher,
    ) {}

    /**
     * GET /api/v1/works - List lightweight work summaries with SQL-aggregated branch availability.
     */
    public function index(WorkQueryRequest $request): JsonResponse
    {
        $term = $request->filled('q') ? trim((string) $request->input('q')) : '';
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $status = $request->filled('status') ? (string) $request->input('status') : null;

        $searchMeta = [
            'engine' => (string) config('search.driver', 'database'),
            'fallback' => false,
            'fallbackReason' => null,
            'query' => $term !== '' ? $term : null,
        ];

        $matchedOrder = null;

        if ($term !== '') {
            try {
                $searchResult = $this->searcher->search(
                    query: $term,
                    filters: array_filter([
                        'branch_id' => $branchId,
                        'status' => $status,
                    ], fn ($v) => $v !== null),
                    limit: 200,
                    offset: 0,
                );
            } catch (SearchEngineUnavailableException) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'El motor de búsqueda no está disponible en este momento. Intenta nuevamente más tarde.',
                ], 503);
            }

            $searchMeta = [
                'engine' => (string) ($searchResult['engine'] ?? 'database'),
                'fallback' => (bool) ($searchResult['fallback'] ?? false),
                'fallbackReason' => $searchResult['fallbackReason'] ?? null,
                'query' => $term,
            ];

            $matchedOrder = array_values(array_map('intval', $searchResult['hits'] ?? []));
        }

        if ($matchedOrder !== null && empty($matchedOrder)) {
            $works = collect();
        } else {
            $query = Work::select(['id', 'title', 'dewey', 'nature', 'original_language'])
                ->with([
                    'authors:id,name',
                    'subjects:id,name',
                ]);

            if ($matchedOrder !== null) {
                $query->whereIn('id', $matchedOrder);
            }

            if ($branchId !== null || $status !== null) {
                $query->whereHas('expressions.manifestations.items', function ($iq) use ($branchId, $status) {
                    if ($branchId !== null) {
                        $iq->where('current_branch_id', $branchId);
                    }
                    if ($status !== null) {
                        $iq->where('status', $status);
                    }
                });
            }

            $works = $query->get();

            if ($matchedOrder !== null) {
                $rankMap = array_flip($matchedOrder);
                $works = $works->sortBy(fn (Work $w) => $rankMap[(int) $w->id] ?? PHP_INT_MAX)->values();
            }
        }
        $workIds = $works->pluck('id')->all();

        if (! empty($workIds)) {
            $manifestationStats = DB::table('manifestations')
                ->join('expressions', 'expressions.id', '=', 'manifestations.expression_id')
                ->whereIn('expressions.work_id', $workIds)
                ->groupBy('expressions.work_id')
                ->selectRaw("expressions.work_id, COUNT(manifestations.id) as manifestations_count, MIN(CASE WHEN manifestations.isbn IS NOT NULL AND TRIM(manifestations.isbn) <> '' THEN manifestations.isbn END) as primary_isbn")
                ->get()
                ->keyBy('work_id');

            $itemRows = DB::table('items')
                ->join('manifestations', 'manifestations.id', '=', 'items.manifestation_id')
                ->join('expressions', 'expressions.id', '=', 'manifestations.expression_id')
                ->leftJoin('branches', 'branches.id', '=', 'items.current_branch_id')
                ->whereIn('expressions.work_id', $workIds)
                ->groupBy('expressions.work_id', 'items.current_branch_id', 'branches.name', 'items.status')
                ->selectRaw('expressions.work_id, items.current_branch_id as branch_id, branches.name as branch_name, items.status, COUNT(items.id) as item_count')
                ->get();

            $statsByWork = [];
            foreach ($itemRows as $row) {
                $wid = (int) $row->work_id;
                $count = (int) $row->item_count;

                if (! isset($statsByWork[$wid])) {
                    $statsByWork[$wid] = [
                        'available' => 0,
                        'total' => 0,
                        'branches' => [],
                    ];
                }

                $statsByWork[$wid]['total'] += $count;

                if ($row->status === 'available') {
                    $statsByWork[$wid]['available'] += $count;
                    if ($row->branch_id !== null) {
                        $bid = (int) $row->branch_id;
                        if (! isset($statsByWork[$wid]['branches'][$bid])) {
                            $statsByWork[$wid]['branches'][$bid] = [
                                'branchId' => $bid,
                                'branchName' => (string) ($row->branch_name ?? "Sede #{$bid}"),
                                'availableCount' => 0,
                            ];
                        }
                        $statsByWork[$wid]['branches'][$bid]['availableCount'] += $count;
                    }
                }
            }

            foreach ($works as $work) {
                $wid = (int) $work->id;
                $stats = $statsByWork[$wid] ?? ['available' => 0, 'total' => 0, 'branches' => []];
                $manifStat = $manifestationStats->get($wid);
                $work->setAttribute('available_count', $stats['available']);
                $work->setAttribute('total_items_count', $stats['total']);
                $work->setAttribute('manifestations_count', (int) ($manifStat->manifestations_count ?? 0));
                $work->setAttribute('primary_isbn', $manifStat->primary_isbn ?? null);
                $work->setAttribute('branch_availability', array_values($stats['branches']));
            }
        }

        $activeInTransitCount = (int) DB::table('items')->where('status', 'in_transit')->count();

        return response()->json([
            'status' => 'success',
            'meta' => [
                'activeInTransitCount' => $activeInTransitCount,
                'search' => $searchMeta,
            ],
            'data' => WorkSummaryResource::collection($works)->resolve($request),
        ])
            ->header('X-Search-Engine', $searchMeta['engine'])
            ->header('X-Search-Fallback', $searchMeta['fallback'] ? 'true' : 'false');
    }

    /**
     * GET /api/v1/works/{id} - Get single work with full WEMI detail structure.
     */
    public function show(Request $request, string|int $id): JsonResponse
    {
        $work = $this->loadWorkDetail($id);

        if (! $work) {
            return response()->json(['message' => 'Obra no encontrada'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => (new WorkDetailResource($work))->resolve($request),
        ]);
    }

    /**
     * POST /api/v1/works - Create a new Work in WEMI model.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Work::class);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'abstract' => 'nullable|string',
            'original_language' => 'nullable|string|max:100',
            'originalLanguage' => 'nullable|string|max:100',
            'dewey' => 'nullable|string|max:50',
            'nature' => 'nullable|string|max:100',
            'author' => 'nullable|string|max:255',
            'authors' => 'nullable|array',
            'authors.*' => 'string|max:255',
            'subjects' => 'nullable|array',
            'subjects.*' => 'string|max:255',
            'format' => 'nullable|string|max:150',
            'isbn' => 'nullable|string|max:50',
            'branch_id' => 'required_without:initialBranchId|integer|exists:branches,id',
            'initialBranchId' => 'required_without:branch_id|integer|exists:branches,id',
            'barcode' => 'nullable|string|max:80|unique:items,barcode',
            'shelf_location' => 'nullable|string|max:100',
            'shelfLocation' => 'nullable|string|max:100',
        ]);

        $originalLanguage = $validated['original_language']
            ?? $validated['originalLanguage']
            ?? 'Español';

        $workId = DB::transaction(function () use ($request, $validated, $originalLanguage): int {
            $work = Work::create([
                'title' => $validated['title'],
                'abstract' => $validated['abstract'] ?? '',
                'original_language' => $originalLanguage,
                'dewey' => $validated['dewey'] ?? null,
                'nature' => $validated['nature'] ?? 'Obra Literaria',
            ]);

            $authorNames = $this->extractAuthorNames($validated);
            if (! empty($authorNames)) {
                $authorIds = collect($authorNames)->map(function (string $name) {
                    return Author::firstOrCreate(['name' => trim($name)])->id;
                })->all();
                $work->authors()->sync($authorIds);
            }

            $subjectNames = $validated['subjects'] ?? ['Catálogo General'];
            if (! empty($subjectNames)) {
                $subjectIds = collect($subjectNames)->map(function (string $name) {
                    return Subject::firstOrCreate(['name' => trim($name)])->id;
                })->all();
                $work->subjects()->sync($subjectIds);
            }

            $language = Language::where('native_name', $originalLanguage)
                ->orWhere('name', $originalLanguage)
                ->orWhere('code', strtolower($originalLanguage))
                ->first()
                ?? Language::first()
                ?? Language::create([
                    'code' => 'es',
                    'name' => 'Spanish',
                    'native_name' => 'Español',
                    'script' => 'Latn',
                    'is_active' => true,
                ]);

            $expression = $work->expressions()->create([
                'language_id' => $language->id,
                'type' => 'Texto Impreso',
                'revision_year' => (int) date('Y'),
                'description' => 'Expresión catalogada vía API',
            ]);

            $nestedManif = $request->input('expressions.0.manifestations.0', []);
            $nestedItem = $request->input('expressions.0.manifestations.0.items.0', []);

            $format = $validated['format'] ?? ($nestedManif['format'] ?? 'Tapa Dura en Lino');
            $isbn = $validated['isbn'] ?? ($nestedManif['isbn'] ?? ('978-612-'.rand(10000, 99999)));

            $manifestation = $expression->manifestations()->create([
                'format' => $format,
                'isbn' => $isbn,
                'publisher' => $nestedManif['publisher'] ?? 'Editorial Folium SIGB',
                'publication_year' => (int) ($nestedManif['publicationYear'] ?? date('Y')),
            ]);

            $branchId = (int) ($validated['branch_id'] ?? $validated['initialBranchId']);

            $shelfLocation = $validated['shelf_location']
                ?? $validated['shelfLocation']
                ?? ($nestedItem['shelfLocation'] ?? 'ESTANTE-A01');

            $barcode = isset($validated['barcode']) && trim((string) $validated['barcode']) !== ''
                ? trim((string) $validated['barcode'])
                : $this->barcodeGenerator->generateSingle();

            $manifestation->items()->create([
                'home_branch_id' => $branchId,
                'current_branch_id' => $branchId,
                'barcode' => $barcode,
                'shelf_location' => $shelfLocation,
                'status' => 'available',
            ]);

            return (int) $work->id;
        });

        $fullWork = $this->loadWorkDetail($workId);
        if ($fullWork) {
            $this->searcher->indexWork($this->buildSearchDocument($fullWork));
        }

        return response()->json([
            'status' => 'created',
            'message' => 'Obra catalogada exitosamente en el catálogo.',
            'data' => (new WorkDetailResource($fullWork))->resolve($request),
        ], 201);
    }

    /**
     * PUT /api/v1/works/{id} - Full update of a work.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        Gate::authorize('manage-catalog');

        $work = Work::find($id);
        if (! $work) {
            return response()->json(['message' => 'Obra no encontrada'], 404);
        }

        Gate::authorize('update', $work);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'abstract' => 'sometimes|nullable|string',
            'original_language' => 'sometimes|nullable|string|max:100',
            'originalLanguage' => 'sometimes|nullable|string|max:100',
            'dewey' => 'sometimes|nullable|string|max:50',
            'nature' => 'sometimes|nullable|string|max:100',
            'author' => 'sometimes|nullable|string|max:255',
            'authors' => 'sometimes|nullable|array',
            'authors.*' => 'string|max:255',
            'subjects' => 'sometimes|nullable|array',
            'subjects.*' => 'string|max:255',
        ]);

        DB::transaction(function () use ($work, $validated) {
            $updateFields = [];
            if (array_key_exists('title', $validated)) {
                $updateFields['title'] = $validated['title'];
            }
            if (array_key_exists('abstract', $validated)) {
                $updateFields['abstract'] = $validated['abstract'];
            }
            if (array_key_exists('dewey', $validated)) {
                $updateFields['dewey'] = $validated['dewey'];
            }
            if (array_key_exists('nature', $validated)) {
                $updateFields['nature'] = $validated['nature'];
            }
            if (isset($validated['original_language']) || isset($validated['originalLanguage'])) {
                $updateFields['original_language'] = $validated['original_language'] ?? $validated['originalLanguage'];
            }

            if (! empty($updateFields)) {
                $work->update($updateFields);
            }

            $authorNames = $this->extractAuthorNames($validated);
            if (! empty($authorNames)) {
                $authorIds = collect($authorNames)->map(function (string $name) {
                    return Author::firstOrCreate(['name' => trim($name)])->id;
                })->all();
                $work->authors()->sync($authorIds);
            }

            if (! empty($validated['subjects'])) {
                $subjectIds = collect($validated['subjects'])->map(function (string $name) {
                    return Subject::firstOrCreate(['name' => trim($name)])->id;
                })->all();
                $work->subjects()->sync($subjectIds);
            }
        });

        $updatedWork = $this->loadWorkDetail($id);
        if ($updatedWork) {
            $this->searcher->indexWork($this->buildSearchDocument($updatedWork));
        }

        return response()->json([
            'status' => 'updated',
            'message' => "Obra \"{$updatedWork->title}\" actualizada correctamente.",
            'data' => (new WorkDetailResource($updatedWork))->resolve($request),
        ]);
    }

    /**
     * PATCH /api/v1/works/{id} - Partial update of a work field.
     */
    public function patch(Request $request, string|int $id): JsonResponse
    {
        return $this->update($request, $id);
    }

    /**
     * DELETE /api/v1/works/{id} - Delete a work from the catalog.
     */
    public function destroy(string|int $id): JsonResponse
    {
        Gate::authorize('manage-catalog');

        $work = Work::find($id);
        if (! $work) {
            return response()->json(['message' => 'Obra no encontrada'], 404);
        }

        Gate::authorize('delete', $work);

        $workTitle = $work->title;
        $work->delete();
        $this->searcher->removeWork($id);

        return response()->json([
            'status' => 'deleted',
            'message' => "Obra \"{$workTitle}\" eliminada correctamente del catálogo.",
        ]);
    }

    /**
     * OPTIONS /api/v1/works - CORS Preflight options endpoint.
     */
    public function options(): JsonResponse
    {
        return response()->json(['methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']])
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With');
    }

    private function loadWorkDetail(string|int $id): ?Work
    {
        return Work::select(['id', 'title', 'abstract', 'dewey', 'nature', 'original_language'])
            ->with([
                'authors:id,name',
                'subjects:id,name',
                'expressions:id,work_id,language_id,type,revision_year,description',
                'expressions.language:id,code,name,native_name',
                'expressions.manifestations:id,expression_id,isbn,publisher,publication_year,format',
                'expressions.manifestations.items:id,manifestation_id,home_branch_id,current_branch_id,barcode,shelf_location,status',
                'expressions.manifestations.items.currentBranch:id,name',
            ])
            ->find($id);
    }

    /**
     * Build a flat search-index document for a Work (RF4.1).
     *
     * @return array<string, mixed>
     */
    private function buildSearchDocument(Work $work): array
    {
        $isbns = [];
        $branchIds = [];
        $statuses = [];

        foreach ($work->expressions as $expression) {
            foreach ($expression->manifestations as $manifestation) {
                if (! empty($manifestation->isbn)) {
                    $isbns[] = (string) $manifestation->isbn;
                }
                foreach ($manifestation->items as $item) {
                    if ($item->current_branch_id !== null) {
                        $branchIds[] = (int) $item->current_branch_id;
                    }
                    if (! empty($item->status)) {
                        $statuses[] = (string) $item->status;
                    }
                }
            }
        }

        return [
            'id' => (int) $work->id,
            'title' => (string) $work->title,
            'abstract' => (string) ($work->abstract ?? ''),
            'dewey' => $work->dewey,
            'nature' => (string) ($work->nature ?? 'Obra Literaria'),
            'original_language' => (string) ($work->original_language ?? 'Español'),
            'authors' => $work->authors->pluck('name')->values()->all(),
            'subjects' => $work->subjects->pluck('name')->values()->all(),
            'isbns' => array_values(array_unique($isbns)),
            'branch_ids' => array_values(array_unique($branchIds)),
            'statuses' => array_values(array_unique($statuses)),
        ];
    }

    /**
     * Extract normalized list of author names from validated request data.
     *
     * @param  array<string, mixed>  $validated
     * @return array<int, string>
     */
    private function extractAuthorNames(array $validated): array
    {
        if (! empty($validated['authors']) && is_array($validated['authors'])) {
            return array_values(array_filter(array_map('trim', $validated['authors'])));
        }

        if (! empty($validated['author']) && is_string($validated['author'])) {
            return array_values(array_filter(array_map('trim', explode(',', $validated['author']))));
        }

        return [];
    }
}
