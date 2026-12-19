<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Infrastructure\Persistence\EloquentCirculationRepository;
use App\Models\Item;
use App\Models\Loan;
use App\Models\Transfer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class LoanReturnControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function unauthenticated_return_request_is_rejected_with_401(): void
    {
        $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
        ])->assertStatus(401);
    }

    #[Test]
    public function unauthorized_roles_cannot_return_loans_or_probe_barcodes(): void
    {
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $cataloger = User::where('email', 'cataloger@folium.org')->firstOrFail();

        foreach ([$reader, $cataloger] as $actor) {
            Sanctum::actingAs($actor);

            $this->postJson('/api/v1/loans/return', [
                'barcode' => 'CAS-N1',
            ])->assertStatus(403)
                ->assertJsonPath('status', 'forbidden');

            $this->postJson('/api/v1/loans/return', [
                'barcode' => 'NON-EXISTENT-999',
            ])->assertStatus(403)
                ->assertJsonPath('status', 'forbidden');
        }
    }

    #[Test]
    public function local_librarian_cannot_process_return_for_another_receiving_branch(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();
        $initialTransferCount = Transfer::count();

        Sanctum::actingAs($limaLibrarian);
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(201);

        // Lima librarian (branch 1) attempts to specify Cusco (branch 3) as receiving branch -> 403
        $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
            'receiving_branch_id' => 3,
        ])->assertStatus(403)
            ->assertJsonPath('status', 'forbidden');

        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'loaned']);
        $this->assertSame(1, Loan::where('item_id', $item->id)->whereNull('returned_at')->count());
    }

    #[Test]
    public function home_branch_return_closes_loan_and_restores_item_to_available(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();
        $initialTransferCount = Transfer::count();

        Sanctum::actingAs($limaLibrarian);

        $checkout = $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(201);

        $loanId = $checkout->json('data.id');

        $returnRes = $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
        ]);

        $returnRes->assertStatus(200)
            ->assertJsonPath('status', 'returned')
            ->assertJsonPath('data.loanId', $loanId)
            ->assertJsonPath('data.itemId', $item->id)
            ->assertJsonPath('data.barcode', 'CAS-N1')
            ->assertJsonPath('data.itemStatus', 'available')
            ->assertJsonPath('data.repatriationRequired', false)
            ->assertJsonPath('data.receivingBranchId', 1)
            ->assertJsonPath('data.homeBranchId', 1)
            ->assertJsonPath('data.overdueDays', 0)
            ->assertJsonPath('data.suspensionApplied', false)
            ->assertJsonPath('data.transfer', null);

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'status' => 'available',
            'current_branch_id' => 1,
        ]);

        $closedLoan = Loan::findOrFail($loanId);
        $this->assertNotNull($closedLoan->returned_at);
        $this->assertSame(1, $closedLoan->return_branch_id);
        $this->assertDatabaseCount('transfers', $initialTransferCount);
    }

    #[Test]
    public function cross_branch_return_closes_loan_sets_in_transit_and_creates_repatriation_transfer(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $cuscoLibrarian = User::where('email', 'librarian.cusco@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();
        $initialTransferCount = Transfer::count();

        // Checkout in Lima (home_branch_id = 1)
        Sanctum::actingAs($limaLibrarian);
        $checkout = $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(201);
        $loanId = $checkout->json('data.id');

        // US3-04 / CIR-04: Return in Cusco (receiving_branch_id = 3)
        Sanctum::actingAs($cuscoLibrarian);
        $returnRes = $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
        ]);

        $returnRes->assertStatus(200)
            ->assertJsonPath('status', 'returned')
            ->assertJsonPath('data.loanId', $loanId)
            ->assertJsonPath('data.itemStatus', 'in_transit')
            ->assertJsonPath('data.repatriationRequired', true)
            ->assertJsonPath('data.receivingBranchId', 3)
            ->assertJsonPath('data.homeBranchId', 1)
            ->assertJsonPath('data.transfer.originBranch.id', 3)
            ->assertJsonPath('data.transfer.destinationBranch.id', 1)
            ->assertJsonPath('data.transfer.status', 'in_transit')
            ->assertJsonPath('data.transfer.reason', 'repatriation');

        $this->assertArrayNotHasKey('created_at', $returnRes->json('data.transfer'));
        $this->assertArrayNotHasKey('user_id', $returnRes->json('data'));

        // Loan is closed with return_branch_id = 3
        $closedLoan = Loan::findOrFail($loanId);
        $this->assertNotNull($closedLoan->returned_at);
        $this->assertSame(3, $closedLoan->return_branch_id);

        // Item is NEVER available in Cusco; it is in_transit awaiting repatriation to Lima
        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'status' => 'in_transit',
            'home_branch_id' => 1,
            'current_branch_id' => 3,
        ]);

        $this->assertDatabaseHas('transfers', [
            'item_id' => $item->id,
            'origin_branch_id' => 3,
            'destination_branch_id' => 1,
            'requested_by_user_id' => $cuscoLibrarian->id,
            'status' => 'in_transit',
            'reason' => 'repatriation',
        ]);
    }

    #[Test]
    public function overdue_return_suspends_borrower_and_blocks_subsequent_checkout(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();
        $initialTransferCount = Transfer::count();

        // Create an active loan that was due 5 days ago (US3-03)
        $item->update(['status' => 'loaned']);
        Loan::create([
            'item_id' => $item->id,
            'user_id' => $reader->id,
            'checkout_branch_id' => 1,
            'due_date' => now()->subDays(5)->format('Y-m-d'),
            'returned_at' => null,
        ]);

        Sanctum::actingAs($limaLibrarian);

        $returnRes = $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
        ]);

        $returnRes->assertStatus(200)
            ->assertJsonPath('data.overdueDays', 5)
            ->assertJsonPath('data.suspensionApplied', true);

        $reader->refresh();
        $this->assertNotNull($reader->suspended_until);
        $this->assertTrue($reader->isSuspended());

        // Subsequent checkout for the newly suspended reader is rejected with 422 (RF2.2)
        $this->postJson('/api/v1/loans', [
            'barcode' => 'RAY-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'borrower_ineligible');
    }

    #[Test]
    public function returning_item_with_no_active_loan_returns_409_and_unknown_barcode_returns_404(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        Sanctum::actingAs($limaLibrarian);

        // Available item with no active loan -> 409 Conflict
        $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'no_active_loan');

        // Non-existent barcode -> 404 Not Found
        $this->postJson('/api/v1/loans/return', [
            'barcode' => 'DOES-NOT-EXIST',
        ])->assertStatus(404)
            ->assertJsonPath('code', 'resource_not_found');

        // Validation error -> 422
        $this->postJson('/api/v1/loans/return', [
            'barcode' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['barcode']);
    }

    #[Test]
    public function admin_and_network_librarian_can_specify_receiving_branch_for_cross_branch_return(): void
    {
        $admin = User::where('email', 'admin@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(201);

        // Admin specifies branch 3 (Cusco) as receiving branch for Lima item (home branch 1)
        $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
            'receiving_branch_id' => 3,
        ])->assertStatus(200)
            ->assertJsonPath('data.repatriationRequired', true)
            ->assertJsonPath('data.itemStatus', 'in_transit')
            ->assertJsonPath('data.receivingBranchId', 3);

        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'in_transit']);
    }

    #[Test]
    public function transaction_rolls_back_loan_closure_if_repatriation_transfer_fails(): void
    {
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->firstOrFail();
        $cuscoLibrarian = User::where('email', 'librarian.cusco@folium.org')->firstOrFail();
        $reader = User::where('email', 'reader@folium.org')->firstOrFail();
        $item = Item::where('barcode', 'CAS-N1')->firstOrFail();
        $initialTransferCount = Transfer::count();

        Sanctum::actingAs($limaLibrarian);
        $this->postJson('/api/v1/loans', [
            'barcode' => 'CAS-N1',
            'borrower_identifier' => $reader->dni,
        ])->assertStatus(201);

        $this->app->bind(CirculationRepositoryInterface::class, function () {
            return new class extends EloquentCirculationRepository
            {
                public function createRepatriationTransfer(array $transferData): array
                {
                    throw new RuntimeException('Simulated transfer write failure');
                }
            };
        });

        Sanctum::actingAs($cuscoLibrarian);
        $this->postJson('/api/v1/loans/return', [
            'barcode' => 'CAS-N1',
        ])->assertStatus(500);

        // Atomicity verified: loan remains open and item remains loaned
        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'loaned', 'current_branch_id' => 1]);
        $this->assertSame(1, Loan::where('item_id', $item->id)->whereNull('returned_at')->count());
        $this->assertDatabaseCount('transfers', $initialTransferCount);
    }
}
