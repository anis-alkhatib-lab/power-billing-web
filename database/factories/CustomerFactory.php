<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('C-#####'),
            'name' => fake()->name(),
            'category' => 'household',
            'address' => fake()->address(),
            'amperes' => '10',
            'discount_type' => 'none',
            'discount_value' => '0',
            'service_started_on' => '2026-01-01',
            'status' => 'active',
            'opening_reading' => '0',
            'opening_reading_on' => '2026-01-01',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => 'inactive']);
    }
}
