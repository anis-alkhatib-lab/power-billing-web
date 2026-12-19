<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('manage-billing');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $this->create($user) && $invoice->status === 'draft';
    }

    public function issue(User $user, Invoice $invoice): bool
    {
        return $this->update($user, $invoice);
    }

    public function replace(User $user, Invoice $invoice): bool
    {
        return ! config('billing.demo') && $this->create($user) && $invoice->status === 'issued';
    }

    public function cancel(User $user, Invoice $invoice): bool
    {
        return ! config('billing.demo') && $this->create($user) && in_array($invoice->status, ['draft', 'issued'], true);
    }
}
