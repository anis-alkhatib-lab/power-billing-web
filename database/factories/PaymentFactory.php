<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['customer_id' => Customer::factory(), 'number' => fake()->unique()->bothify('REC-######'), 'currency' => 'SYP', 'amount_minor' => 10000, 'syp_minor' => 10000, 'received_on' => '2026-10-01', 'request_key' => fake()->uuid()];
    }
}
