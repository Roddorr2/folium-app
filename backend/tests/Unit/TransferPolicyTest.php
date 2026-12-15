<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Role;
use App\Models\User;
use App\Policies\TransferPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TransferPolicyTest extends TestCase
{
    private TransferPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new TransferPolicy;
    }

    private function makeUser(string $roleName, ?int $branchId = 1): User
    {
        $role = new Role;
        $role->name = $roleName;

        $user = new User;
        $user->branch_id = $branchId;
        $user->setRelation('role', $role);

        return $user;
    }

    #[Test]
    public function admin_and_network_librarian_have_full_transfer_permissions(): void
    {
        foreach ([$this->makeUser('admin', 1), $this->makeUser('network_librarian', 1)] as $user) {
            $this->assertTrue($this->policy->viewAny($user));
            $this->assertTrue($this->policy->initiate($user));
            $this->assertTrue($this->policy->canReceiveAny($user));
            $this->assertTrue($this->policy->receive($user, 3));
            $this->assertTrue($this->policy->markAsLost($user));
        }
    }

    #[Test]
    public function local_librarian_can_initiate_and_receive_only_for_assigned_branch(): void
    {
        $cuscoLibrarian = $this->makeUser('librarian', 3);
        $unassignedLibrarian = $this->makeUser('librarian', null);

        $this->assertTrue($this->policy->viewAny($cuscoLibrarian));
        $this->assertTrue($this->policy->initiate($cuscoLibrarian));
        $this->assertTrue($this->policy->canReceiveAny($cuscoLibrarian));
        $this->assertTrue($this->policy->receive($cuscoLibrarian, 3));
        $this->assertFalse($this->policy->receive($cuscoLibrarian, 1));
        $this->assertFalse($this->policy->markAsLost($cuscoLibrarian));

        $this->assertFalse($this->policy->viewAny($unassignedLibrarian));
        $this->assertFalse($this->policy->canReceiveAny($unassignedLibrarian));
        $this->assertFalse($this->policy->receive($unassignedLibrarian, 1));
    }

    #[Test]
    public function reader_can_initiate_but_cannot_view_staff_list_receive_or_mark_lost(): void
    {
        $reader = $this->makeUser('reader', 1);

        $this->assertTrue($this->policy->initiate($reader));
        $this->assertFalse($this->policy->viewAny($reader));
        $this->assertFalse($this->policy->canReceiveAny($reader));
        $this->assertFalse($this->policy->receive($reader, 1));
        $this->assertFalse($this->policy->markAsLost($reader));
    }

    #[Test]
    public function cataloger_is_denied_all_transfer_operations(): void
    {
        $cataloger = $this->makeUser('cataloger', 1);

        $this->assertFalse($this->policy->viewAny($cataloger));
        $this->assertFalse($this->policy->initiate($cataloger));
        $this->assertFalse($this->policy->canReceiveAny($cataloger));
        $this->assertFalse($this->policy->receive($cataloger, 1));
        $this->assertFalse($this->policy->markAsLost($cataloger));
    }
}
