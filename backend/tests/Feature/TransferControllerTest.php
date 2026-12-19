<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Contracts\TransferRepositoryInterface;
use App\Domain\Events\ItemLostInTransitEvent;
use App\Infrastructure\Persistence\EloquentTransferRepository;
use App\Models\Item;
use App\Models\Transfer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class TransferControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function unauthenticated_requests_to_transfer_endpoints_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/transfers')->assertStatus(401);
        $this->postJson('/api/v1/transfers', ['item_id' => 1, 'destination_branch_id' => 2])->assertStatus(401);
        $this->postJson('/api/v1/transfers/1/receive')->assertStatus(401);
        $this->postJson('/api/v1/transfers/1/mark-lost', ['reason' => 'Extraviado en ruta'])->assertStatus(401);
    }

    #[Test]
    public function reader_can_initiate_ill_transfer_and_item_becomes_in_transit(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail(); // branch 1 (Lima)
        Sanctum::actingAs($reader);

        $response = $this->postJson('/api/v1/transfers', [
            'item_id' => $item->id,
            'origin_branch_id' => 1,
            'destination_branch_id' => 3,
            'reason' => 'Retiro en Sede Cusco',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('data.itemId', $item->id)
            ->assertJsonPath('data.barcode', 'CAS-N1')
            ->assertJsonPath('data.originBranch.id', 1)
            ->assertJsonPath('data.destinationBranch.id', 3)
            ->assertJsonPath('data.status', 'in_transit')
            ->assertJsonPath('data.itemStatus', 'in_transit')
            ->assertJsonPath('data.requestedBy.id', $reader->id);

        $this->assertArrayNotHasKey('created_at', $response->json('data'));
        $this->assertArrayNotHasKey('origin_branch_id', $response->json('data'));
        $this->assertArrayNotHasKey('user_id', $response->json('data'));

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'status' => 'in_transit',
        ]);

        $this->assertDatabaseHas('transfers', [
            'item_id' => $item->id,
            'origin_branch_id' => 1,
            'destination_branch_id' => 3,
            'status' => 'in_transit',
        ]);
    }

    #[Test]
    public function cataloger_and_reader_permissions_are_strictly_enforced(): void
    {
        $cataloger = User::where('email', 'cataloger@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();

        // Cataloger cannot list, initiate, or receive
        Sanctum::actingAs($cataloger);
        $this->getJson('/api/v1/transfers')->assertStatus(403);
        $this->postJson('/api/v1/transfers', [
            'item_id' => $item->id,
            'origin_branch_id' => 1,
            'destination_branch_id' => 3,
        ])->assertStatus(403);
        $this->postJson('/api/v1/transfers/1/receive')->assertStatus(403);

        // Reader cannot list or confirm receipt
        Sanctum::actingAs($reader);
        $this->getJson('/api/v1/transfers')->assertStatus(403);
        $this->postJson('/api/v1/transfers/999/receive')->assertStatus(403);
    }

    #[Test]
    public function initiating_transfer_for_unavailable_item_or_mismatched_origin_returns_409(): void
    {
        $networkLibrarian = User::where('email', 'network.librarian@folium.org')->firstOrFail();
        $loanedItem = Item::where('barcode', 'CASA-C1')->firstOrFail(); // status = loaned
        $availableItem = Item::where('barcode', 'CAS-N1')->firstOrFail(); // branch 1
        $initialTransferCount = Transfer::count();
        Sanctum::actingAs($networkLibrarian);

        // Loaned item -> 409
        $this->postJson('/api/v1/transfers', [
            'item_id' => $loanedItem->id,
            'origin_branch_id' => 3,
            'destination_branch_id' => 1,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'transfer_conflict');

        // Wrong origin branch -> 409
        $this->postJson('/api/v1/transfers', [
            'item_id' => $availableItem->id,
            'origin_branch_id' => 3,
            'destination_branch_id' => 2,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'transfer_conflict');

        // Non-existent item -> 404
        $this->postJson('/api/v1/transfers', [
            'item_id' => 999999,
            'destination_branch_id' => 2,
        ])->assertStatus(404)
            ->assertJsonPath('code', 'resource_not_found');

        $this->assertDatabaseHas('items', ['id' => $availableItem->id, 'status' => 'available']);
        $this->assertDatabaseCount('transfers', $initialTransferCount);
    }

    #[Test]
    public function destination_librarian_confirms_receipt_with_optional_shelf_and_cannot_apply_twice(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $cuscoLibrarian = User::where('email', 'librarian.cusco@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail(); // branch 1 (Lima)

        // 1. Reader requests transfer from Lima (1) to Cusco (3)
        Sanctum::actingAs($reader);
        $createRes = $this->postJson('/api/v1/transfers', [
            'item_id' => $item->id,
            'destination_branch_id' => 3,
        ])->assertStatus(201);
        $transferId = $createRes->json('data.id');

        // 2. Cusco librarian (branch 3) confirms receipt with new shelf_location (ILL-01 / US4-03)
        Sanctum::actingAs($cuscoLibrarian);
        $receiveRes = $this->postJson("/api/v1/transfers/{$transferId}/receive", [
            'shelf_location' => 'ESTANTE-C99',
        ]);

        $receiveRes->assertStatus(200)
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('data.id', $transferId)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.itemStatus', 'available')
            ->assertJsonPath('data.shelfLocation', 'ESTANTE-C99');

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'current_branch_id' => 3,
            'home_branch_id' => 1,
            'shelf_location' => 'ESTANTE-C99',
            'status' => 'available',
        ]);

        $transfer = Transfer::findOrFail($transferId);
        $this->assertSame('completed', $transfer->status);
        $this->assertNotNull($transfer->resolved_at);

        // 3. Second receipt attempt must fail with 409 Conflict (idempotency guard)
        $this->postJson("/api/v1/transfers/{$transferId}/receive")
            ->assertStatus(409)
            ->assertJsonPath('code', 'transfer_conflict');
    }

    #[Test]
    public function non_destination_local_librarian_cannot_confirm_receipt_and_listing_is_branch_scoped(): void
    {
        $networkLibrarian = User::where('email', 'network.librarian@folium.org')->firstOrFail();
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $cuscoLibrarian = User::where('email', 'librarian.cusco@folium.org')->firstOrFail();

        $cuscoItem = Item::where('barcode', 'CAS-C1')->firstOrFail(); // branch 3 -> transfer to branch 2 (Sur)
        $limaItem = Item::where('barcode', 'CAS-N1')->firstOrFail();  // branch 1 -> transfer to branch 3 (Cusco)

        Sanctum::actingAs($networkLibrarian);
        $tCuscoToSur = $this->postJson('/api/v1/transfers', [
            'item_id' => $cuscoItem->id,
            'destination_branch_id' => 2,
        ])->assertStatus(201)->json('data.id');

        $tLimaToCusco = $this->postJson('/api/v1/transfers', [
            'item_id' => $limaItem->id,
            'destination_branch_id' => 3,
        ])->assertStatus(201)->json('data.id');

        // Lima librarian (branch 1) cannot receive transfer destined to Cusco (branch 3)
        Sanctum::actingAs($limaLibrarian);
        $this->postJson("/api/v1/transfers/{$tLimaToCusco}/receive")
            ->assertStatus(403)
            ->assertJsonPath('status', 'forbidden');

        // Lima librarian's listing only shows transfers touching branch 1 (excludes branch 3 -> 2)
        $listRes = $this->getJson('/api/v1/transfers?branch_id=3')->assertStatus(200);
        $listedIds = collect($listRes->json('data'))->pluck('id')->all();
        $this->assertContains($tLimaToCusco, $listedIds);
        $this->assertNotContains($tCuscoToSur, $listedIds);
        $this->assertArrayNotHasKey('requestedBy', $listRes->json('data.0'));
        $this->assertArrayNotHasKey('created_at', $listRes->json('data.0'));

        // Cusco librarian (branch 3) CAN receive Lima -> Cusco without passing shelf_location
        Sanctum::actingAs($cuscoLibrarian);
        $this->postJson("/api/v1/transfers/{$tLimaToCusco}/receive")
            ->assertStatus(200)
            ->assertJsonPath('data.itemStatus', 'available')
            ->assertJsonPath('data.shelfLocation', $limaItem->shelf_location);
    }

    #[Test]
    public function repatriation_transfer_from_cross_branch_return_completes_on_home_branch_receipt(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $cuscoLibrarian = User::where('email', 'librarian.cusco@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();

        // 1. Checkout in Lima (branch 1)
        Sanctum::actingAs($limaLibrarian);
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(201);

        // 2. Cross-branch return in Cusco (branch 3) -> creates repatriation transfer 3 -> 1
        Sanctum::actingAs($cuscoLibrarian);
        $returnRes = $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
        ])->assertStatus(200);
        $repatriationId = $returnRes->json('data.transfer.id');

        // 3. Lima librarian (branch 1) confirms receipt of repatriated item -> item becomes available in Lima again
        Sanctum::actingAs($limaLibrarian);
        $this->postJson("/api/v1/transfers/{$repatriationId}/receive")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.itemStatus', 'available');

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'home_branch_id' => 1,
            'current_branch_id' => 1,
            'status' => 'available',
        ]);
    }

    #[Test]
    public function transaction_rolls_back_item_status_if_transfer_persistence_fails(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();
        $initialTransferCount = Transfer::count();
        Sanctum::actingAs($reader);

        $this->app->bind(TransferRepositoryInterface::class, function () {
            return new class extends EloquentTransferRepository
            {
                public function createTransferRequest(array $transferData): array
                {
                    throw new RuntimeException('Simulated transfer write failure');
                }
            };
        });

        $this->postJson('/api/v1/transfers', [
            'item_id' => $item->id,
            'destination_branch_id' => 3,
        ])->assertStatus(500);

        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'available']);
        $this->assertDatabaseCount('transfers', $initialTransferCount);
    }

    #[Test]
    public function network_librarian_can_declare_transfer_lost_and_dispatch_event_atomically(): void
    {
        Event::fake([ItemLostInTransitEvent::class]);

        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $networkLibrarian = User::where('email', 'network.librarian@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail(); // branch 1 (Lima)

        // 1. Reader requests transfer 1 -> 3 (in_transit)
        Sanctum::actingAs($reader);
        $transferId = $this->postJson('/api/v1/transfers', [
            'item_id' => $item->id,
            'destination_branch_id' => 3,
        ])->assertStatus(201)->json('data.id');

        // 2. Network librarian declares item lost in transit (RF5.6 / US4-04 / ILL-02)
        Sanctum::actingAs($networkLibrarian);
        $reason = 'Valija intersede sin registro de arribo tras 15 días en tránsito.';
        $response = $this->postJson("/api/v1/transfers/{$transferId}/mark-lost", [
            'reason' => $reason,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('data.id', $transferId)
            ->assertJsonPath('data.itemId', $item->id)
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.itemStatus', 'lost')
            ->assertJsonPath('data.reason', $reason)
            ->assertJsonPath('data.reportedBy.id', $networkLibrarian->id)
            ->assertJsonPath('data.reportedBy.name', $networkLibrarian->name);

        $this->assertNotNull($response->json('data.resolvedAt'));
        $this->assertArrayNotHasKey('created_at', $response->json('data'));
        $this->assertArrayNotHasKey('reported_by_user_id', $response->json('data'));

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'current_branch_id' => 1,
            'status' => 'lost',
        ]);

        $this->assertDatabaseHas('transfers', [
            'id' => $transferId,
            'status' => 'failed',
            'reason' => $reason,
            'reported_by_user_id' => $networkLibrarian->id,
        ]);

        Event::assertDispatched(ItemLostInTransitEvent::class, function (ItemLostInTransitEvent $event) use ($transferId, $item, $reader, $networkLibrarian, $reason) {
            return (int) $event->transferId === (int) $transferId
                && (int) $event->itemId === (int) $item->id
                && (int) $event->affectedUserId === (int) $reader->id
                && (int) $event->reportedByUserId === (int) $networkLibrarian->id
                && $event->reason === $reason;
        });

        // 3. Subsequent mark-lost or receive attempts must be rejected with 409 Conflict
        $this->postJson("/api/v1/transfers/{$transferId}/mark-lost", [
            'reason' => 'Intento duplicado de cierre.',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'transfer_conflict');

        $this->postJson("/api/v1/transfers/{$transferId}/receive")
            ->assertStatus(409)
            ->assertJsonPath('code', 'transfer_conflict');
    }

    #[Test]
    public function only_admin_and_network_librarian_can_declare_transfer_lost_and_reason_is_validated(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $cataloger = User::where('email', 'cataloger@folium.org')->firstOrFail();
        $localLibrarian = User::where('email', 'librarian.cusco@folium.org')->firstOrFail();
        $admin = User::where('email', 'admin@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();

        Sanctum::actingAs($reader);
        $transferId = $this->postJson('/api/v1/transfers', [
            'item_id' => $item->id,
            'destination_branch_id' => 3,
        ])->assertStatus(201)->json('data.id');

        // Reader, cataloger, and local librarian are forbidden (403)
        foreach ([$reader, $cataloger, $localLibrarian] as $forbiddenUser) {
            Sanctum::actingAs($forbiddenUser);
            $this->postJson("/api/v1/transfers/{$transferId}/mark-lost", [
                'reason' => 'Intento no autorizado de extravío.',
            ])->assertStatus(403);
        }

        // Admin validation: empty or too-short reason -> 422
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/transfers/{$transferId}/mark-lost", ['reason' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->postJson("/api/v1/transfers/{$transferId}/mark-lost", ['reason' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        // Non-existent transfer -> 404
        $this->postJson('/api/v1/transfers/999999/mark-lost', [
            'reason' => 'Transferencia inexistente.',
        ])->assertStatus(404)
            ->assertJsonPath('code', 'resource_not_found');

        // Original transfer & item must remain untouched in_transit
        $this->assertDatabaseHas('transfers', ['id' => $transferId, 'status' => 'in_transit']);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'in_transit']);
    }

    #[Test]
    public function mark_lost_rolls_back_transfer_status_if_item_update_fails(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $admin = User::where('email', 'admin@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();

        Sanctum::actingAs($reader);
        $transferId = $this->postJson('/api/v1/transfers', [
            'item_id' => $item->id,
            'destination_branch_id' => 3,
        ])->assertStatus(201)->json('data.id');

        $this->app->bind(TransferRepositoryInterface::class, function () {
            return new class extends EloquentTransferRepository
            {
                public function updateItemBranchAndStatus(
                    string|int $itemId,
                    string|int $newBranchId,
                    string $newStatus,
                    ?string $shelfLocation = null
                ): bool {
                    throw new RuntimeException('Simulated item status update failure');
                }
            };
        });

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/transfers/{$transferId}/mark-lost", [
            'reason' => 'Fallo simulado de persistencia en ítem.',
        ])->assertStatus(500);

        $this->assertDatabaseHas('transfers', ['id' => $transferId, 'status' => 'in_transit']);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'in_transit']);
    }
}
