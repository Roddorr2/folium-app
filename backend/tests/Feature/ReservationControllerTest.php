<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Events\ReservationAssignedEvent;
use App\Models\Item;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReservationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function unauthenticated_requests_to_reservations_and_notifications_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/reservations')->assertStatus(401);
        $this->postJson('/api/v1/reservations', ['work_id' => 104])->assertStatus(401);
        $this->deleteJson('/api/v1/reservations/1')->assertStatus(401);
        $this->getJson('/api/v1/notifications')->assertStatus(401);
        $this->postJson('/api/v1/notifications/read-all')->assertStatus(401);
    }

    #[Test]
    public function rbac_and_reservation_eligibility_rules_are_enforced(): void
    {
        $cataloger = User::where('email', 'cataloger@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();

        // Cataloger cannot create reservations or view staff reservation queue
        Sanctum::actingAs($cataloger);
        $this->postJson('/api/v1/reservations', ['work_id' => 104])->assertStatus(403);
        $this->getJson('/api/v1/reservations?scope=staff')->assertStatus(403);

        // Reader cannot access staff reservation queue
        Sanctum::actingAs($reader);
        $this->getJson('/api/v1/reservations?scope=staff')->assertStatus(403);

        // Reader cannot reserve a Work that currently has available copies (Work 101)
        $this->postJson('/api/v1/reservations', [
            'work_id' => 101,
            'pickup_branch_id' => 1,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'reservation_conflict');

        // Reader already has a seeded pending reservation on Work 104 -> duplicate rejected with 409
        $this->postJson('/api/v1/reservations', [
            'work_id' => 104,
            'pickup_branch_id' => 3,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'reservation_conflict');

        // Suspended user is rejected with 422
        $readerRole = Role::where('name', 'reader')->firstOrFail();
        $suspendedReader = User::create([
            'name' => 'Lector Suspendido',
            'email' => 'suspended.reader@folium.org',
            'password' => Hash::make('password'),
            'role_id' => $readerRole->id,
            'branch_id' => 1,
            'dni' => '77778888',
            'suspended_until' => now()->addDays(5),
        ]);
        Sanctum::actingAs($suspendedReader);
        $this->postJson('/api/v1/reservations', [
            'work_id' => 104,
            'pickup_branch_id' => 1,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'borrower_ineligible');
    }

    #[Test]
    public function cir_03_fifo_queue_auto_assigns_oldest_eligible_reader_notifies_and_allows_pickup(): void
    {
        Event::fake([ReservationAssignedEvent::class]);

        $readerRole = Role::where('name', 'reader')->firstOrFail();
        $cuscoLibrarian = User::where('email', 'librarian.cusco@folium.org')->firstOrFail();
        $admin = User::where('email', 'admin@folium.org')->firstOrFail();

        // Clear seeded reservations on Work 104 so we test exact FIFO ordering from scratch
        Reservation::where('work_id', 104)->delete();
        UserNotification::query()->delete();

        // Create 3 readers: Reader A (first, eligible), Reader B (second, becomes suspended), Reader C (third, eligible)
        $readerA = User::create([
            'name' => 'Lector FIFO Primero',
            'email' => 'fifo.a@folium.org',
            'password' => Hash::make('password'),
            'role_id' => $readerRole->id,
            'branch_id' => 3,
            'dni' => '81000001',
        ]);
        $readerB = User::create([
            'name' => 'Lector FIFO Suspendido',
            'email' => 'fifo.b@folium.org',
            'password' => Hash::make('password'),
            'role_id' => $readerRole->id,
            'branch_id' => 3,
            'dni' => '81000002',
        ]);
        $readerC = User::create([
            'name' => 'Lector FIFO Tercero',
            'email' => 'fifo.c@folium.org',
            'password' => Hash::make('password'),
            'role_id' => $readerRole->id,
            'branch_id' => 3,
            'dni' => '81000003',
        ]);

        // Ensure CASA-C1 (Work 104, home_branch_id = 3) has an active loan held by admin
        $item = Item::where('barcode', 'CASA-C1')->firstOrFail();
        $item->update(['status' => 'loaned', 'current_branch_id' => 3]);
        Loan::create([
            'item_id' => $item->id,
            'user_id' => $admin->id,
            'checkout_branch_id' => 3,
            'due_date' => now()->addDays(7)->format('Y-m-d'),
            'returned_at' => null,
        ]);

        // 1. All 3 readers enqueue on Work 104 in order A -> B -> C
        Sanctum::actingAs($readerA);
        $resA = $this->postJson('/api/v1/reservations', ['work_id' => 104, 'pickup_branch_id' => 3])
            ->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.queuePosition', 1)
            ->assertJsonPath('data.work.id', 104);
        $resAId = $resA->json('data.id');
        $this->assertArrayNotHasKey('created_at', $resA->json('data'));
        $this->assertArrayNotHasKey('work_id', $resA->json('data'));

        Sanctum::actingAs($readerB);
        $resBId = $this->postJson('/api/v1/reservations', ['work_id' => 104, 'pickup_branch_id' => 3])
            ->assertStatus(201)
            ->assertJsonPath('data.queuePosition', 2)
            ->json('data.id');

        Sanctum::actingAs($readerC);
        $resCId = $this->postJson('/api/v1/reservations', ['work_id' => 104, 'pickup_branch_id' => 3])
            ->assertStatus(201)
            ->assertJsonPath('data.queuePosition', 3)
            ->json('data.id');

        // Suspend Reader B before return so cascade skips B later
        $readerB->update(['suspended_until' => now()->addDays(10)]);

        // 2. Cusco librarian returns CASA-C1 at home branch -> FIFO auto-assigns to Reader A!
        Sanctum::actingAs($cuscoLibrarian);
        $returnRes = $this->postJson('/api/v1/loans/return', ['barcode' => 'CASA-C1']);

        $returnRes->assertStatus(200)
            ->assertJsonPath('data.itemStatus', 'reserved')
            ->assertJsonPath('data.assignedReservation.id', $resAId)
            ->assertJsonPath('data.assignedReservation.status', 'ready')
            ->assertJsonPath('data.assignedReservation.borrower.id', $readerA->id)
            ->assertJsonPath('data.assignedReservation.assignedItem.barcode', 'CASA-C1');

        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'reserved']);
        $this->assertDatabaseHas('reservations', ['id' => $resAId, 'status' => 'ready', 'item_id' => $item->id]);
        $this->assertDatabaseHas('reservations', ['id' => $resBId, 'status' => 'pending', 'item_id' => null]);
        $this->assertDatabaseHas('reservations', ['id' => $resCId, 'status' => 'pending', 'item_id' => null]);

        Event::assertDispatched(ReservationAssignedEvent::class, function (ReservationAssignedEvent $event) use ($resAId, $item, $readerA) {
            return (int) $event->reservationId === (int) $resAId
                && (int) $event->itemId === (int) $item->id
                && (int) $event->userId === (int) $readerA->id;
        });

        // 3. Reader A sees real persistent in-app notification & marks it read
        Sanctum::actingAs($readerA);
        $notifRes = $this->getJson('/api/v1/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unreadCount', 1)
            ->assertJsonPath('data.0.type', 'reservation_ready')
            ->assertJsonPath('data.0.isRead', false);

        $notifId = $notifRes->json('data.0.id');
        $this->postJson("/api/v1/notifications/{$notifId}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.isRead', true);

        $this->getJson('/api/v1/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unreadCount', 0);

        // 4. Reader C cannot steal Reader A's reserved copy -> 409 Conflict
        Sanctum::actingAs($cuscoLibrarian);
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CASA-C1',
            'borrower_identifier' => $readerC->dni,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'item_not_available');

        // 5. Reader A cancels their ready reservation -> skips suspended Reader B and auto-assigns to Reader C!
        Sanctum::actingAs($readerA);
        $this->deleteJson("/api/v1/reservations/{$resAId}")
            ->assertStatus(200)
            ->assertJsonPath('status', 'cancelled');

        $this->assertDatabaseHas('reservations', ['id' => $resAId, 'status' => 'cancelled']);
        $this->assertDatabaseHas('reservations', ['id' => $resBId, 'status' => 'pending', 'item_id' => null]);
        $this->assertDatabaseHas('reservations', ['id' => $resCId, 'status' => 'ready', 'item_id' => $item->id]);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'reserved']);

        // 6. Reader C picks up the reserved copy -> loan created & reservation becomes 'fulfilled'
        Sanctum::actingAs($cuscoLibrarian);
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CASA-C1',
            'borrower_identifier' => $readerC->dni,
        ])->assertStatus(201)
            ->assertJsonPath('data.itemStatus', 'loaned')
            ->assertJsonPath('data.borrower.id', $readerC->id);

        $this->assertDatabaseHas('reservations', ['id' => $resCId, 'status' => 'fulfilled']);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'loaned']);
    }

    #[Test]
    public function cancelling_last_ready_reservation_releases_item_back_to_available_and_enforces_ownership(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $cuscoLibrarian = User::where('email', 'librarian.cusco@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CASA-C1')->firstOrFail();

        Reservation::where('work_id', 104)->delete();
        $item->update(['status' => 'reserved', 'current_branch_id' => 3]);

        $readyRes = Reservation::create([
            'work_id' => 104,
            'user_id' => $reader->id,
            'pickup_branch_id' => 3,
            'item_id' => $item->id,
            'status' => 'ready',
            'assigned_at' => now(),
            'expires_at' => now()->addHours(48),
        ]);

        // Local librarian from branch 1 (Lima) cannot cancel a reservation for branch 3 (Cusco)
        Sanctum::actingAs($limaLibrarian);
        $this->deleteJson("/api/v1/reservations/{$readyRes->id}")->assertStatus(403);

        // Local librarian from branch 3 (Cusco) CAN cancel it -> item releases to 'available'
        Sanctum::actingAs($cuscoLibrarian);
        $this->deleteJson("/api/v1/reservations/{$readyRes->id}")
            ->assertStatus(200)
            ->assertJsonPath('status', 'cancelled');

        $this->assertDatabaseHas('reservations', ['id' => $readyRes->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'available']);
    }
}
