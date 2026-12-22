<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Language;
use App\Models\Manifestation;
use App\Models\User;
use App\Models\Work;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WemiCatalogControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function unauthenticated_and_non_cataloger_roles_are_blocked_from_wemi_subentity_mutations(): void
    {
        $work = Work::firstOrFail();
        $expression = $work->expressions()->firstOrFail();
        $manifestation = $expression->manifestations()->firstOrFail();
        $item = $manifestation->items()->firstOrFail();
        $language = Language::firstOrFail();

        // Unauthenticated -> 401
        $this->postJson("/api/v1/works/{$work->id}/expressions", ['language_id' => $language->id])->assertStatus(401);
        $this->postJson("/api/v1/expressions/{$expression->id}/manifestations", ['format' => 'Bolsillo'])->assertStatus(401);
        $this->postJson("/api/v1/manifestations/{$manifestation->id}/items", ['branch_id' => 1])->assertStatus(401);
        $this->postJson("/api/v1/manifestations/{$manifestation->id}/items/batch", ['branch_id' => 1, 'quantity' => 3])->assertStatus(401);

        // Reader, local librarian, and network librarian -> 403
        foreach (['reader@folium.org', 'librarian.lima@folium.org', 'network.librarian@folium.org'] as $email) {
            Sanctum::actingAs(User::where('email', $email)->firstOrFail());

            $this->postJson("/api/v1/works/{$work->id}/expressions", ['language_id' => $language->id])->assertStatus(403);
            $this->postJson("/api/v1/expressions/{$expression->id}/manifestations", ['format' => 'Bolsillo'])->assertStatus(403);
            $this->postJson("/api/v1/manifestations/{$manifestation->id}/items", ['branch_id' => 1])->assertStatus(403);
            $this->postJson("/api/v1/manifestations/{$manifestation->id}/items/batch", ['branch_id' => 1, 'quantity' => 3])->assertStatus(403);
            $this->deleteJson("/api/v1/items/{$item->id}")->assertStatus(403);
        }
    }

    #[Test]
    public function cat_01_cataloger_can_manage_full_wemi_hierarchy_and_opac_groups_by_work(): void
    {
        $cataloger = User::where('email', 'cataloger@folium.org')->firstOrFail();
        $english = Language::where('code', 'en')->firstOrFail();
        Sanctum::actingAs($cataloger);

        // 1. Create a brand new Work with N:M authors & subjects (US2-01 / RF1.2)
        $workRes = $this->postJson('/api/v1/works', [
            'title' => 'El Túnel — Edición Multi-Formato',
            'authors' => ['Ernesto Sabato'],
            'subjects' => ['Novela Psicológica', 'Literatura Argentina'],
            'abstract' => 'Confesión de Juan Pablo Castel.',
            'original_language' => 'Español',
            'dewey' => '863.64 S11',
            'format' => 'Tapa Dura',
            'isbn' => '978-84-322-0001-1',
            'branch_id' => 1,
            'shelf_location' => 'ESTANTE-A12',
        ])->assertStatus(201);

        $workId = $workRes->json('data.id');
        $initialBarcode = $workRes->json('data.expressions.0.manifestations.0.items.0.barcode');
        $this->assertMatchesRegularExpression('/^FOL-\d{6}$/', (string) $initialBarcode);

        // 2. Add a second Expression in English (RF1.1)
        $exprRes = $this->postJson("/api/v1/works/{$workId}/expressions", [
            'language_id' => $english->id,
            'type' => 'Traducción al Inglés',
            'revision_year' => 2011,
            'description' => 'Margaret Sayers Peden translation.',
        ])->assertStatus(201)
            ->assertJsonPath('data.language.code', 'en')
            ->assertJsonPath('data.revisionYear', 2011);

        $expressionId = $exprRes->json('data.id');

        // 3. Add a Manifestation to that Expression (RF1.1)
        $manifRes = $this->postJson("/api/v1/expressions/{$expressionId}/manifestations", [
            'format' => 'Rústica Bolsillo',
            'isbn' => '978-0-14-310655-5',
            'publisher' => 'Penguin Classics',
            'publication_year' => 2011,
        ])->assertStatus(201)
            ->assertJsonPath('data.format', 'Rústica Bolsillo')
            ->assertJsonPath('data.isbn', '978-0-14-310655-5');

        $manifestationId = $manifRes->json('data.id');

        // 4. US2-02: Batch register 10 physical copies with unique autoincremental barcodes (RF1.3 / RF1.4)
        $batchRes = $this->postJson("/api/v1/manifestations/{$manifestationId}/items/batch", [
            'branch_id' => 3,
            'quantity' => 10,
            'shelf_location' => 'ESTANTE-C20',
        ])->assertStatus(201)
            ->assertJsonPath('count', 10)
            ->assertJsonCount(10, 'data');

        $barcodes = collect($batchRes->json('data'))->pluck('barcode')->all();
        $this->assertCount(10, array_unique($barcodes));
        foreach ($barcodes as $code) {
            $this->assertMatchesRegularExpression('/^FOL-\d{6}$/', (string) $code);
        }

        // Verify strictly ascending sequential numbering
        $nums = array_map(fn (string $c) => (int) substr($c, 4), $barcodes);
        for ($i = 1; $i < count($nums); $i++) {
            $this->assertSame($nums[$i - 1] + 1, $nums[$i]);
        }

        // 5. CAT-01: OPAC search returns exactly 1 grouped Work card with 2 manifestations & 11 available items
        $opacRes = $this->getJson('/api/v1/works?q='.urlencode('El Túnel — Edición Multi-Formato'))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $workId)
            ->assertJsonPath('data.0.manifestationsCount', 2)
            ->assertJsonPath('data.0.availableCount', 11)
            ->assertJsonPath('data.0.totalItemsCount', 11);

        $this->assertContains('Novela Psicológica', $opacRes->json('data.0.subjects'));
        $this->assertContains('Literatura Argentina', $opacRes->json('data.0.subjects'));

        // 6. Update & Delete a single available item cleanly (without leaking DB ID in message)
        $firstBatchItemId = $batchRes->json('data.0.id');
        $firstBatchBarcode = $batchRes->json('data.0.barcode');

        $this->putJson("/api/v1/items/{$firstBatchItemId}", [
            'shelf_location' => 'ESTANTE-C25',
            'branch_id' => 2,
        ])->assertStatus(200)
            ->assertJsonPath('data.shelfLocation', 'ESTANTE-C25')
            ->assertJsonPath('data.currentBranch.id', 2);

        $delRes = $this->deleteJson("/api/v1/items/{$firstBatchItemId}")
            ->assertStatus(200)
            ->assertJsonPath('status', 'deleted');
        $this->assertStringContainsString($firstBatchBarcode, (string) $delRes->json('message'));
        $this->assertDatabaseMissing('items', ['id' => $firstBatchItemId]);
    }

    #[Test]
    public function cat_02_rejects_missing_branch_id_duplicate_barcodes_and_deleting_circulating_items(): void
    {
        $cataloger = User::where('email', 'cataloger@folium.org')->firstOrFail();
        $manifestation = Manifestation::firstOrFail();
        $initialItemCount = Item::count();

        Sanctum::actingAs($cataloger);

        // 1. RF1.4 / CAT-02: Missing branch_id on Work, single Item, and batch Item must fail 422 with zero persistence
        $this->postJson('/api/v1/works', [
            'title' => 'Obra Sin Sede',
            'author' => 'Autor Test',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['branch_id']);

        $this->postJson("/api/v1/manifestations/{$manifestation->id}/items", [
            'barcode' => 'CUSTOM-NO-BRANCH-1',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['branch_id']);

        $this->postJson("/api/v1/manifestations/{$manifestation->id}/items/batch", [
            'quantity' => 5,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['branch_id']);

        $this->assertDatabaseCount('items', $initialItemCount);

        // 2. RF1.3 / CAT-02: Creating two items with the same custom barcode -> first succeeds, second rejected 422
        $this->postJson("/api/v1/manifestations/{$manifestation->id}/items", [
            'branch_id' => 1,
            'barcode' => 'UNIQ-CAT-02',
            'shelf_location' => 'ESTANTE-Z01',
        ])->assertStatus(201)
            ->assertJsonPath('data.barcode', 'UNIQ-CAT-02');

        $this->postJson("/api/v1/manifestations/{$manifestation->id}/items", [
            'branch_id' => 1,
            'barcode' => 'UNIQ-CAT-02',
            'shelf_location' => 'ESTANTE-Z02',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['barcode']);

        $this->assertSame(1, Item::where('barcode', 'UNIQ-CAT-02')->count());

        // 3. Guard against deleting loaned or in_transit items (or their parent manifestation/expression)
        $loanedItem = Item::where('barcode', 'CASA-C1')->firstOrFail(); // status = loaned
        $this->deleteJson("/api/v1/items/{$loanedItem->id}")->assertStatus(422);
        $this->deleteJson("/api/v1/manifestations/{$loanedItem->manifestation_id}")->assertStatus(422);
        $this->assertDatabaseHas('items', ['id' => $loanedItem->id]);
    }
}
