<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class TransferPolicy
{
    /**
     * List transfer requests: Allowed for admin, network librarian, and local librarian (scoped to own branch).
     */
    public function viewAny(User $user): bool
    {
        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            return true;
        }

        return $user->isLibrarian() && $user->branch_id !== null;
    }

    /**
     * Initiate interlibrary transfer request (RF5.2 / US4-02).
     * Allowed for reader (OPAC request), librarian, network librarian, and admin.
     */
    public function initiate(User $user): bool
    {
        return $user->isAdmin()
            || $user->isNetworkLibrarian()
            || $user->isLibrarian()
            || $user->isReader();
    }

    /**
     * General capability check before looking up a transfer ID for receipt confirmation.
     */
    public function canReceiveAny(User $user): bool
    {
        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            return true;
        }

        return $user->isLibrarian() && $user->branch_id !== null;
    }

    /**
     * Confirm receipt of item at destination branch (RF5.3 / US4-03).
     * Local librarians can only confirm receipt for transfers destined to their assigned branch.
     */
    public function receive(User $user, int|string $destinationBranchId): bool
    {
        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            return true;
        }

        if ($user->isLibrarian() && $user->branch_id !== null) {
            return (int) $user->branch_id === (int) $destinationBranchId;
        }

        return false;
    }

    /**
     * Declare loss or transport incident (markAsLost).
     * Restricted to admin and network_librarian.
     */
    public function markAsLost(User $user): bool
    {
        return $user->isAdmin() || $user->isNetworkLibrarian();
    }
}
