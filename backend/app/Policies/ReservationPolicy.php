<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class ReservationPolicy
{
    public function create(User $user): bool
    {
        return $user->isAdmin()
            || $user->isNetworkLibrarian()
            || $user->isLibrarian()
            || $user->isReader();
    }

    public function viewStaffQueue(User $user): bool
    {
        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            return true;
        }

        return $user->isLibrarian() && $user->branch_id !== null;
    }

    public function cancel(User $user, int|string $ownerId, int|string|null $pickupBranchId = null): bool
    {
        if ((int) $user->id === (int) $ownerId) {
            return true;
        }

        if ($user->isAdmin() || $user->isNetworkLibrarian()) {
            return true;
        }

        if ($user->isLibrarian() && $user->branch_id !== null && $pickupBranchId !== null) {
            return (int) $user->branch_id === (int) $pickupBranchId;
        }

        return false;
    }
}
