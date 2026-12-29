<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(BranchSeeder::class);
        $this->seed(UserSeeder::class);
    }

    #[Test]
    public function user_can_login_with_valid_credentials_and_receive_token_and_resource(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@folium.org',
            'password' => 'password',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'token',
                'user' => [
                    'id',
                    'name',
                    'shortName',
                    'initials',
                    'email',
                    'isSuspended',
                    'suspendedUntil',
                    'role' => [
                        'id',
                        'key',
                        'displayName',
                        'shortLabel',
                        'badgeVariant',
                        'description',
                    ],
                    'branch' => [
                        'id',
                        'name',
                        'city',
                        'address',
                    ],
                ],
            ]);

        $userData = $response->json('user');
        $this->assertSame('admin@folium.org', $userData['email']);
        $this->assertSame('admin', $userData['role']['key']);

        // Verify no sensitive, audit, or redundant FK fields leak
        $this->assertArrayNotHasKey('password', $userData);
        $this->assertArrayNotHasKey('remember_token', $userData);
        $this->assertArrayNotHasKey('created_at', $userData);
        $this->assertArrayNotHasKey('role_id', $userData);
        $this->assertArrayNotHasKey('branch_id', $userData);
        $this->assertArrayNotHasKey('name', $userData['role']);
    }

    #[Test]
    public function login_fails_with_invalid_credentials(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@folium.org',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    #[Test]
    public function authenticated_user_can_access_me_profile_endpoint(): void
    {
        $user = User::where('email', 'admin@folium.org')->firstOrFail();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.email', 'admin@folium.org')
            ->assertJsonPath('user.role.key', 'admin')
            ->assertJsonPath('user.role.badgeVariant', 'forest');
    }

    #[Test]
    public function unauthenticated_user_cannot_access_me_profile_endpoint(): void
    {
        $response = $this->getJson('/api/v1/auth/me');
        $response->assertStatus(401);
    }

    #[Test]
    public function authenticated_user_can_logout_and_revoke_tokens(): void
    {
        $user = User::where('email', 'admin@folium.org')->firstOrFail();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/auth/logout');

        $response->assertStatus(200)
            ->assertJsonPath('message', 'Sesión cerrada correctamente');
    }

    #[Test]
    public function reader_can_self_register_with_required_dni_and_branch(): void
    {
        $branchId = \App\Models\Branch::firstOrFail()->id;

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana Torres',
            'email' => '  ANA.TORRES@EXAMPLE.COM ',
            'dni' => ' 45678912 ',
            'branch_id' => $branchId,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('user.email', 'ana.torres@example.com')
            ->assertJsonPath('user.dni', '45678912')
            ->assertJsonPath('user.role.key', 'reader')
            ->assertJsonPath('user.branch.id', $branchId);

        $this->assertNotEmpty($response->json('token'));

        $this->assertDatabaseHas('users', [
            'email' => 'ana.torres@example.com',
            'dni' => '45678912',
            'branch_id' => $branchId,
        ]);
    }

    #[Test]
    public function self_registration_ignores_role_id_and_always_assigns_reader_role(): void
    {
        $adminRoleId = \App\Models\Role::where('name', 'admin')->value('id');
        $branchId = \App\Models\Branch::firstOrFail()->id;

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Attempted Admin',
            'email' => 'escalate@example.com',
            'dni' => '99887766',
            'branch_id' => $branchId,
            'role_id' => $adminRoleId,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('user.role.key', 'reader');

        $newUser = User::where('email', 'escalate@example.com')->firstOrFail();
        $this->assertTrue($newUser->isReader());
        $this->assertFalse($newUser->isAdmin());

        Sanctum::actingAs($newUser);
        $this->getJson('/api/v1/users')->assertStatus(403);
        $this->postJson('/api/v1/loans', [
            'barcode' => 'FAKE-001',
            'borrower_identifier' => '99887766',
        ])->assertStatus(403);
    }

    #[Test]
    public function self_registration_requires_dni_and_branch_and_rejects_duplicates(): void
    {
        $branchId = \App\Models\Branch::firstOrFail()->id;

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Missing Fields',
            'email' => 'missing@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['dni', 'branch_id']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'First Reader',
            'email' => 'dup@example.com',
            'dni' => '11223344',
            'branch_id' => $branchId,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(201);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Second Reader',
            'email' => 'dup@example.com',
            'dni' => '11223344',
            'branch_id' => $branchId,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'dni']);
    }

    #[Test]
    public function self_registration_is_rate_limited(): void
    {
        $branchId = \App\Models\Branch::firstOrFail()->id;

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/register', [
                'name' => "Reader {$i}",
                'email' => "ratelimit{$i}@example.com",
                'dni' => "7000000{$i}",
                'branch_id' => $branchId,
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ])->assertStatus(201);
        }

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Reader Blocked',
            'email' => 'ratelimit-blocked@example.com',
            'dni' => '70000099',
            'branch_id' => $branchId,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(429)
            ->assertJsonPath('status', 'too_many_requests');
    }
}
