<?php

namespace Database\Factories;

use App\Models\StaffExpense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StaffExpense>
 */
class StaffExpenseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'amount_minor' => 12500,
            'reason' => 'Office supplies',
            'spent_on' => '2026-10-01',
            'request_key' => (string) Str::uuid(),
        ];
    }
}
