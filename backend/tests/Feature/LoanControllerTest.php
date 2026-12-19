<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Infrastructure\Persistence\EloquentCirculationRepository;
use App\Models\Item;
use App\Models\Loan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class LoanControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function unauthenticated_request_to_issue_loan_is_rejected_with_401(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();

        $response = $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ]);

        $response->assertStatus(401);
        $this->assertDatabaseCount('loans', 0);
        $this->assertDatabaseHas('items', ['barcode' => 'CAS-N1', 'status' => 'available']);
    }

    #[Test]
    public function unauthorized_roles_cannot_issue_loans_or_probe_barcodes(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $cataloger = User::where('email', 'cataloger@folium.org')->firstOrFail();

        foreach ([$reader, $cataloger] as $actor) {
            Sanctum::actingAs($actor);

            // Existing barcode -> 403
            $this->postJson('/api/v1/loans', [
                'barcode' => 'CAS-N1',
                'borrower_identifier' => $reader->dni,
            ])->assertStatus(403)
                ->assertJsonPath('status', 'forbidden');

            // Non-existent barcode -> still 403 (prevents barcode enumeration)
            $this->postJson('/api/v1/loans', [
                'barcode' => 'NON-EXISTENT-999',
                'borrower_identifier' => $reader->dni,
            ])->assertStatus(403)
                ->assertJsonPath('status', 'forbidden');
        }

        $this->assertDatabaseCount('loans', 0);
    }

    #[Test]
    public function local_librarian_cannot_issue_loan_for_item_in_another_branch(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        Sanctum::actingAs($limaLibrarian);

        // CAS-C1 belongs to Cusco (branch 3), while actor is Lima librarian (branch 1)
        $response = $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-C1',
            'borrower_identifier' => $reader->dni,
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('status', 'forbidden');

        $this->assertDatabaseCount('loans', 0);
        $this->assertDatabaseHas('items', ['barcode' => 'CAS-C1', 'status' => 'available']);
    }

    #[Test]
    public function local_librarian_can_issue_loan_for_available_item_in_own_branch(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();
        Sanctum::actingAs($limaLibrarian);

        $expectedDueDate = now()->addDays((int) config('circulation.default_loan_days', 14))->format('Y-m-d');

        $response = $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('data.itemId', $item->id)
            ->assertJsonPath('data.barcode', 'CAS-N1')
            ->assertJsonPath('data.borrower.id', $reader->id)
            ->assertJsonPath('data.borrower.name', $reader->name)
            ->assertJsonPath('data.borrower.email', $reader->email)
            ->assertJsonPath('data.borrower.dni', $reader->dni)
            ->assertJsonPath('data.checkoutBranchId', 1)
            ->assertJsonPath('data.dueDate', $expectedDueDate)
            ->assertJsonPath('data.returnedAt', null)
            ->assertJsonPath('data.itemStatus', 'loaned');

        $this->assertArrayNotHasKey('user_id', $response->json('data'));
        $this->assertArrayNotHasKey('created_at', $response->json('data'));

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'status' => 'loaned',
        ]);

        $this->assertDatabaseHas('loans', [
            'item_id' => $item->id,
            'user_id' => $reader->id,
            'checkout_branch_id' => 1,
            'returned_at' => null,
        ]);

        // Also supports case-insensitive email lookup
        $emailResponse = $this->postJson('/api/v1/loans', [
            'barcode' => 'RAY-N1',
            'borrower_identifier' => strtoupper($reader->email),
        ]);

        $emailResponse->assertStatus(201)
            ->assertJsonPath('data.borrower.id', $reader->id)
            ->assertJsonPath('data.borrower.email', $reader->email);
    }

    #[Test]
    public function admin_and_network_librarian_can_issue_loans_across_branches(): void
    {
        $admin = User::where('email', 'admin@folium.org')->firstOrFail();
        $networkLibrarian = User::where('email', 'network.librarian@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();

        // Admin (branch 1) checks out Cusco item (branch 3) using reader DNI
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-C1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(201)
            ->assertJsonPath('data.checkoutBranchId', 3);

        // Network librarian (branch 1) checks out Cusco item (branch 3) using reader email
        Sanctum::actingAs($networkLibrarian);
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-C2',
            'borrower_identifier' => $reader->email,
        ])->assertStatus(201)
            ->assertJsonPath('data.checkoutBranchId', 3);

        $this->assertDatabaseCount('loans', 2);
    }

    #[Test]
    public function issuing_loan_for_already_loaned_or_unavailable_item_returns_409_without_partial_mutations(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        Sanctum::actingAs($limaLibrarian);

        // First checkout succeeds
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(201);

        // Second checkout for same item is rejected with 409 Conflict
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('code', 'item_not_available');

        // Item currently in_transit (HUAY-C1 at branch 1) is rejected with 409 Conflict
        $this->postJson('/api/v1/loans', [
            'barcode' => 'HUAY-C1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'item_not_available');

        $this->assertDatabaseCount('loans', 1);
        $this->assertDatabaseHas('items', ['barcode' => 'HUAY-C1', 'status' => 'in_transit']);
    }

    #[Test]
    public function missing_barcode_or_unknown_borrower_returns_404_and_invalid_payload_returns_422(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        Sanctum::actingAs($limaLibrarian);

        // Validation errors -> 422 (missing/blank fields or legacy user_id only)
        $this->postJson('/api/v1/loans', [
            'barcode' => '',
            'borrower_identifier' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['barcode', 'borrower_identifier']);

        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'user_id' => $reader->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['borrower_identifier']);

        // Non-existent barcode -> 404
        $this->postJson('/api/v1/loans', [
            'barcode' => 'UNKNOWN-BARCODE',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(404)
            ->assertJsonPath('code', 'resource_not_found');

        // Non-existent borrower (DNI and email) -> 404 and item remains available
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => '99999999',
        ])->assertStatus(404)
            ->assertJsonPath('code', 'resource_not_found');

        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => 'nobody@folium.org',
        ])->assertStatus(404)
            ->assertJsonPath('code', 'resource_not_found');

        $this->assertDatabaseHas('items', ['barcode' => 'CAS-N1', 'status' => 'available']);
        $this->assertDatabaseCount('loans', 0);
    }

    #[Test]
    public function suspended_borrower_is_rejected_with_422_and_item_remains_available(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $reader->update(['suspended_until' => Carbon::now()->addDays(7)]);

        Sanctum::actingAs($limaLibrarian);

        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('code', 'borrower_ineligible');

        $this->assertDatabaseHas('items', ['barcode' => 'CAS-N1', 'status' => 'available']);
        $this->assertDatabaseCount('loans', 0);
    }

    #[Test]
    public function borrower_at_max_active_loans_is_rejected_while_returned_loans_do_not_count(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        Sanctum::actingAs($limaLibrarian);

        $availableItems = Item::where('current_branch_id', 1)
            ->where('status', 'available')
            ->take(6)
            ->get();

        $this->assertCount(6, $availableItems, 'Expected at least 6 seeded available items in branch 1.');

        // Create 1 already-returned historical loan (must NOT count against limit)
        Loan::create([
            'item_id' => $availableItems[0]->id,
            'user_id' => $reader->id,
            'checkout_branch_id' => 1,
            'due_date' => now()->subDays(5)->format('Y-m-d'),
            'returned_at' => now()->subDays(2),
        ]);

        // Issue 5 active loans (configured limit) -> all succeed
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/loans', [
                'barcode' => $availableItems[$i]->barcode,
                'borrower_identifier' => $reader->dni,
            ])->assertStatus(201);
        }

        // 6th active loan -> rejected with 422
        $sixthItem = $availableItems[5];
        $this->postJson('/api/v1/loans', [
            'barcode' => $sixthItem->barcode,
            'borrower_identifier' => $reader->email,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'borrower_ineligible');

        $this->assertDatabaseHas('items', ['id' => $sixthItem->id, 'status' => 'available']);
        $this->assertSame(5, Loan::where('user_id', $reader->id)->whereNull('returned_at')->count());
    }

    #[Test]
    public function transaction_rolls_back_item_status_if_loan_persistence_fails(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        Sanctum::actingAs($limaLibrarian);

        $this->app->bind(CirculationRepositoryInterface::class, function () {
            return new class extends EloquentCirculationRepository
            {
                public function createLoan(array $loanData): array
                {
                    throw new RuntimeException('Simulated persistence failure');
                }
            };
        });

        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(500);

        $this->assertDatabaseHas('items', ['barcode' => 'CAS-N1', 'status' => 'available']);
        $this->assertDatabaseCount('loans', 0);
    }

    #[Test]
    public function concurrent_checkout_conflict_is_rejected_with_409_and_single_loan(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $admin = User::where('email', 'admin@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();
        Sanctum::actingAs($limaLibrarian);

        // Winner transaction commits first: item becomes 'loaned' with 1 persisted loan
        $item->update(['status' => 'loaned']);
        Loan::create([
            'item_id' => $item->id,
            'user_id' => $admin->id,
            'checkout_branch_id' => $item->current_branch_id,
            'due_date' => now()->addDays(14)->format('Y-m-d'),
            'returned_at' => null,
        ]);

        // Competing request reads a stale 'available' snapshot before hitting the atomic conditional UPDATE
        $this->app->bind(CirculationRepositoryInterface::class, function () {
            return new class extends EloquentCirculationRepository
            {
                public function findItemByBarcodeForUpdate(string $barcode): ?array
                {
                    $record = parent::findItemByBarcodeForUpdate($barcode);
                    if ($record !== null) {
                        $record['status'] = 'available';
                    }

                    return $record;
                }
            };
        });

        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'item_not_available');

        $this->assertDatabaseCount('loans', 1);
        $this->assertDatabaseHas('loans', ['user_id' => $admin->id]);
        $this->assertDatabaseMissing('loans', ['user_id' => $reader->id]);
    }
}
