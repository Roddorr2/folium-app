<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Branch;
use App\Models\Expression;
use App\Models\Item;
use App\Models\Language;
use App\Models\Manifestation;
use App\Models\Subject;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SearchAndOpacAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Branch::firstOrCreate(['id' => 1], ['name' => 'Sede Lima Central', 'city' => 'Lima', 'is_active' => true]);
        Branch::firstOrCreate(['id' => 2], ['name' => 'Sede Arequipa', 'city' => 'Arequipa', 'is_active' => true]);
        Branch::firstOrCreate(['id' => 3], ['name' => 'Sede Cusco', 'city' => 'Cusco', 'is_active' => true]);

        Language::firstOrCreate(['code' => 'es'], [
            'name' => 'Spanish',
            'native_name' => 'Español',
            'script' => 'Latn',
            'is_active' => true,
        ]);
    }

    public function test_srch_01_database_searcher_tolerates_typos_accents_and_matches_isbn(): void
    {
        config(['search.driver' => 'database']);

        $work = $this->seedWorkWithInventory(
            title: 'Cien Años de Soledad',
            authorName: 'Gabriel García Márquez',
            subjectName: 'Realismo Mágico',
            isbn: '978-84-376-0494-7',
            items: [
                ['branch_id' => 1, 'barcode' => 'FOL-SRCH-001', 'status' => 'available'],
            ]
        );

        $this->seedWorkWithInventory(
            title: 'Botánica Andina Contemporánea',
            authorName: 'María Rostworowski',
            subjectName: 'Botánica',
            isbn: '978-612-99999-1',
            items: [
                ['branch_id' => 2, 'barcode' => 'FOL-SRCH-002', 'status' => 'available'],
            ]
        );

        // 1. Typo in title ("Soledd" -> "Soledad")
        $typoRes = $this->getJson('/api/v1/works?q=Soledd')
            ->assertOk()
            ->assertHeader('X-Search-Engine', 'database')
            ->assertHeader('X-Search-Fallback', 'false')
            ->assertJsonPath('meta.search.engine', 'database')
            ->assertJsonPath('meta.search.fallback', false)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $work->id);

        // 2. Accent-insensitive + author typo ("Gabrel Garca")
        $this->getJson('/api/v1/works?q=Gabrel%20Garca')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $work->id);

        // 3. ISBN lookup
        $this->getJson('/api/v1/works?q=978-84-376-0494-7')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $work->id);

        $this->assertSame('Soledd', $typoRes->json('meta.search.query'));
    }

    public function test_srch_01_meilisearch_adapter_returns_hits_when_healthy(): void
    {
        config([
            'search.driver' => 'meilisearch',
            'search.fallback_to_database' => true,
            'search.meilisearch.host' => 'http://meilisearch.test:7700',
            'search.meilisearch.index' => 'works',
            'search.meilisearch.key' => 'test-key',
        ]);

        $work = $this->seedWorkWithInventory(
            title: 'Cien Años de Soledad',
            authorName: 'Gabriel García Márquez',
            subjectName: 'Realismo Mágico',
            isbn: '978-84-376-0494-7',
            items: [
                ['branch_id' => 1, 'barcode' => 'FOL-MEILI-001', 'status' => 'available'],
            ]
        );

        Http::fake([
            'http://meilisearch.test:7700/indexes/works/search' => Http::response([
                'hits' => [['id' => $work->id]],
                'estimatedTotalHits' => 1,
            ], 200),
        ]);

        $this->getJson('/api/v1/works?q=Soledd')
            ->assertOk()
            ->assertHeader('X-Search-Engine', 'meilisearch')
            ->assertHeader('X-Search-Fallback', 'false')
            ->assertJsonPath('meta.search.engine', 'meilisearch')
            ->assertJsonPath('meta.search.fallback', false)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $work->id);
    }

    public function test_srch_01_meilisearch_outage_falls_back_to_database_searcher(): void
    {
        config([
            'search.driver' => 'meilisearch',
            'search.fallback_to_database' => true,
            'search.meilisearch.host' => 'http://meilisearch.test:7700',
            'search.meilisearch.index' => 'works',
            'search.meilisearch.key' => 'test-key',
        ]);

        $work = $this->seedWorkWithInventory(
            title: 'Cien Años de Soledad',
            authorName: 'Gabriel García Márquez',
            subjectName: 'Realismo Mágico',
            isbn: '978-84-376-0494-7',
            items: [
                ['branch_id' => 1, 'barcode' => 'FOL-MEILI-002', 'status' => 'available'],
            ]
        );

        Http::fake([
            'http://meilisearch.test:7700/*' => function () {
                throw new ConnectionException('Connection refused');
            },
        ]);

        $this->getJson('/api/v1/works?q=Soledd')
            ->assertOk()
            ->assertHeader('X-Search-Engine', 'database_fallback')
            ->assertHeader('X-Search-Fallback', 'true')
            ->assertJsonPath('meta.search.engine', 'database_fallback')
            ->assertJsonPath('meta.search.fallback', true)
            ->assertJsonPath('meta.search.fallbackReason', 'primary_engine_unavailable')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $work->id);
    }

    public function test_srch_01_meilisearch_outage_returns_503_when_fallback_is_disabled(): void
    {
        config([
            'search.driver' => 'meilisearch',
            'search.fallback_to_database' => false,
            'search.meilisearch.host' => 'http://meilisearch.test:7700',
            'search.meilisearch.index' => 'works',
            'search.meilisearch.key' => 'test-key',
        ]);

        $this->seedWorkWithInventory(
            title: 'Cien Años de Soledad',
            authorName: 'Gabriel García Márquez',
            subjectName: 'Realismo Mágico',
            isbn: '978-84-376-0494-7',
            items: [
                ['branch_id' => 1, 'barcode' => 'FOL-MEILI-003', 'status' => 'available'],
            ]
        );

        Http::fake([
            'http://meilisearch.test:7700/*' => Http::response(['message' => 'Service unavailable'], 503),
        ]);

        $this->getJson('/api/v1/works?q=Soledd')
            ->assertStatus(503)
            ->assertJsonPath('status', 'error');
    }

    public function test_opac_01_distributed_branch_availability_and_zero_stock_suppression(): void
    {
        config(['search.driver' => 'database']);

        // Work A: distributed across branches (2 available Lima, 1 available + 1 loaned + 1 in_transit Cusco, 0 available / 1 reserved Arequipa)
        $distributedWork = $this->seedWorkWithInventory(
            title: '1984',
            authorName: 'George Orwell',
            subjectName: 'Distopía',
            isbn: '978-0-452-28423-4',
            items: [
                ['branch_id' => 1, 'barcode' => 'FOL-OPAC-101', 'status' => 'available'],
                ['branch_id' => 1, 'barcode' => 'FOL-OPAC-102', 'status' => 'available'],
                ['branch_id' => 2, 'barcode' => 'FOL-OPAC-201', 'status' => 'reserved'],
                ['branch_id' => 3, 'barcode' => 'FOL-OPAC-301', 'status' => 'available'],
                ['branch_id' => 3, 'barcode' => 'FOL-OPAC-302', 'status' => 'loaned'],
                ['branch_id' => 3, 'barcode' => 'FOL-OPAC-303', 'status' => 'in_transit'],
            ]
        );

        // Work B: zero available copies anywhere in network (all loaned / in_transit)
        $zeroStockWork = $this->seedWorkWithInventory(
            title: 'Sapiens',
            authorName: 'Yuval Noah Harari',
            subjectName: 'Historia',
            isbn: '978-84-9992-622-3',
            items: [
                ['branch_id' => 1, 'barcode' => 'FOL-OPAC-401', 'status' => 'loaned'],
                ['branch_id' => 2, 'barcode' => 'FOL-OPAC-402', 'status' => 'in_transit'],
            ]
        );

        $res = $this->getJson('/api/v1/works')
            ->assertOk()
            ->assertJsonPath('meta.activeInTransitCount', 2);

        $data = collect($res->json('data'))->keyBy('id');

        $workAData = $data->get($distributedWork->id);
        $this->assertNotNull($workAData);
        $this->assertSame(3, $workAData['availableCount']);
        $this->assertSame(6, $workAData['totalItemsCount']);

        // Branch 2 (0 available, only reserved) must be suppressed from branchAvailability
        $branchesA = collect($workAData['branchAvailability'])->keyBy('branchId');
        $this->assertCount(2, $branchesA);
        $this->assertSame(2, $branchesA->get(1)['availableCount']);
        $this->assertSame(1, $branchesA->get(3)['availableCount']);
        $this->assertFalse($branchesA->has(2));

        // Zero-availability work must return empty branchAvailability (RF7.4)
        $workBData = $data->get($zeroStockWork->id);
        $this->assertNotNull($workBData);
        $this->assertSame(0, $workBData['availableCount']);
        $this->assertSame(2, $workBData['totalItemsCount']);
        $this->assertSame([], $workBData['branchAvailability']);
    }

    /**
     * @param  array<int, array{branch_id: int, barcode: string, status: string}>  $items
     */
    private function seedWorkWithInventory(
        string $title,
        string $authorName,
        string $subjectName,
        string $isbn,
        array $items
    ): Work {
        $work = Work::create([
            'title' => $title,
            'abstract' => "Sinopsis de {$title}",
            'original_language' => 'Español',
            'dewey' => '863',
            'nature' => 'Obra Literaria',
        ]);

        $author = Author::firstOrCreate(['name' => $authorName]);
        $subject = Subject::firstOrCreate(['name' => $subjectName]);
        $work->authors()->sync([$author->id]);
        $work->subjects()->sync([$subject->id]);

        $language = Language::where('code', 'es')->firstOrFail();

        $expression = Expression::create([
            'work_id' => $work->id,
            'language_id' => $language->id,
            'type' => 'Texto Impreso',
            'revision_year' => 2024,
        ]);

        $manifestation = Manifestation::create([
            'expression_id' => $expression->id,
            'isbn' => $isbn,
            'publisher' => 'Editorial Folium',
            'publication_year' => 2024,
            'format' => 'Tapa Dura',
        ]);

        foreach ($items as $itemSpec) {
            Item::create([
                'manifestation_id' => $manifestation->id,
                'home_branch_id' => $itemSpec['branch_id'],
                'current_branch_id' => $itemSpec['branch_id'],
                'barcode' => $itemSpec['barcode'],
                'shelf_location' => 'ESTANTE-A1',
                'status' => $itemSpec['status'],
            ]);
        }

        return $work;
    }
}
