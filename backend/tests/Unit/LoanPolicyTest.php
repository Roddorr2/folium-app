<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Role;
use App\Models\User;
use App\Policies\LoanPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoanPolicyTest extends TestCase
{
    private LoanPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new LoanPolicy;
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
    public function admin_and_network_librarian_can_issue_and_return_loans_at_any_branch(): void
    {
        $admin = $this->makeUser('admin', 1);
        $networkLibrarian = $this->makeUser('network_librarian', 1);

        $this->assertTrue($this->policy->canIssueAnyLoan($admin));
        $this->assertTrue($this->policy->issueLoan($admin, 3));
        $this->assertTrue($this->policy->returnLoan($admin, 3));

        $this->assertTrue($this->policy->canIssueAnyLoan($networkLibrarian));
        $this->assertTrue($this->policy->issueLoan($networkLibrarian, 4));
        $this->assertTrue($this->policy->returnLoan($networkLibrarian, 4));
    }

    #[Test]
    public function local_librarian_is_strictly_scoped_to_their_assigned_branch(): void
    {
        $limaLibrarian = $this->makeUser('librarian', 1);
        $unassignedLibrarian = $this->makeUser('librarian', null);

        $this->assertTrue($this->policy->canIssueAnyLoan($limaLibrarian));
        $this->assertTrue($this->policy->issueLoan($limaLibrarian, 1));
        $this->assertFalse($this->policy->issueLoan($limaLibrarian, 3));
        $this->assertTrue($this->policy->returnLoan($limaLibrarian, 1));
        $this->assertFalse($this->policy->returnLoan($limaLibrarian, 3));

        $this->assertFalse($this->policy->canIssueAnyLoan($unassignedLibrarian));
        $this->assertFalse($this->policy->issueLoan($unassignedLibrarian, 1));
        $this->assertFalse($this->policy->returnLoan($unassignedLibrarian, 1));
    }

    #[Test]
    public function reader_and_cataloger_are_denied_all_loan_operations(): void
    {
        $reader = $this->makeUser('reader', 1);
        $cataloger = $this->makeUser('cataloger', 1);

        foreach ([$reader, $cataloger] as $user) {
            $this->assertFalse($this->policy->canIssueAnyLoan($user));
            $this->assertFalse($this->policy->issueLoan($user, 1));
            $this->assertFalse($this->policy->returnLoan($user, 1));
        }
    }
}
