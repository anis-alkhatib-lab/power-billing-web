<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\StaffExpense;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PayStaffExpenses
{
    public function handle(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $paidAt = now()->toDateTimeString();
            $expenses = StaffExpense::query()->whereNull('paid_at')->orderBy('id')->lockForUpdate()->get();
            foreach ($expenses as $expense) {
                $paid = StaffExpense::query()->whereKey($expense->id)->whereNull('paid_at')->update(['paid_at' => $paidAt, 'paid_by' => $actor->id]);
                if ($paid === 1) {
                    AuditEvent::record($actor, 'staff_expense.paid', $expense, ['amount_minor' => $expense->amount_minor, 'paid_at' => $paidAt]);
                }
            }
        }, 3);
    }
}
