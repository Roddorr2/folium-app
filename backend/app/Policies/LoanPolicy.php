<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class LoanPolicy
{
    /**
     * General capability check before looking up a specific item barcode.
     * Prevents unauthorized roles (reader, cataloger) from probing barcodes.
     */
    public function canIssueAnyLoan(User $user): bool
    {
        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            return true;
        }

        return $user->isLibrarian() && $user->branch_id !== null;
    }

    /**
     * Issue loan (checkout): Requires admin, network librarian, or local librarian of the item's branch.
     * IDOR Prevention: Enforces branch scoping so local librarians can only operate on items from their assigned branch.
     */
    public function issueLoan(User $user, int|string $targetBranchId): bool
    {
        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            return true;
        }

        if ($user->isLibrarian() && $user->branch_id !== null) {
            return (int) $user->branch_id === (int) $targetBranchId;
        }

        return false;
    }

    /**
     * Process return: Requires admin, network librarian, or local librarian of the receiving branch.
     * Enforces receiving branch scoping for local librarians.
     */
    public function returnLoan(User $user, int|string $receivingBranchId): bool
    {
        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            return true;
        }

        if ($user->isLibrarian() && $user->branch_id !== null) {
            return (int) $user->branch_id === (int) $receivingBranchId;
        }

        return false;
    }
}
