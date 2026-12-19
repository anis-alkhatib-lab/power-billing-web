<?php

namespace App\Policies;

use App\Models\User;

class StaffExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function payAll(User $user): bool
    {
        return $user->can('manage-billing');
    }
}
