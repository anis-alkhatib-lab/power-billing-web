<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function create(User $user): bool
    {
        return $user->can('manage-billing');
    }

    public function reverse(User $user, Payment $payment): bool
    {
        return ! config('billing.demo') && $this->create($user);
    }
}
