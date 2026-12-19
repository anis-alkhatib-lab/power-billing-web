<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\StaffExpense;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordStaffExpense
{
    /** @param array{amount: string, reason: string, spent_on: string, request_key: string} $data */
    public function handle(User $actor, array $data): StaffExpense
    {
        return DB::transaction(function () use ($actor, $data): StaffExpense {
            $expense = StaffExpense::query()->firstOrCreate(['request_key' => $data['request_key']], [
                'user_id' => $actor->id,
                'amount_minor' => Money::minor($data['amount']),
                'reason' => $data['reason'],
                'spent_on' => $data['spent_on'],
            ]);
            if ($expense->user_id !== $actor->id || $expense->amount_minor !== Money::minor($data['amount']) || $expense->reason !== $data['reason'] || $expense->spent_on !== $data['spent_on']) {
                throw ValidationException::withMessages(['amount' => __('ui.This expense submission was already used. Reload the form.')]);
            }
            if ($expense->wasRecentlyCreated) {
                AuditEvent::record($actor, 'staff_expense.recorded', $expense, ['amount_minor' => $expense->amount_minor]);
            }

            return $expense;
        }, 3);
    }
}
