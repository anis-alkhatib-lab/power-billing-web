<?php

namespace Database\Factories;

use App\Actions\InvoiceCalculator;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tariff;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Invoice> */
class InvoiceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $calculation = (new InvoiceCalculator)->calculate('0', '10', '10', '2.50', '5.00', 'none', '0');

        return ['customer_id' => Customer::factory(), 'tariff_id' => Tariff::factory(), 'billing_cycle' => 'weekly', 'period_start' => '2026-09-24', 'period_end' => '2026-09-30', 'period' => '2026-09-24/2026-09-30', 'active_period' => '2026-09-24/2026-09-30', 'reading_on' => '2026-09-30', 'status' => 'draft', 'total_minor' => $calculation['total_minor'], 'calculation' => $calculation, 'customer_snapshot' => ['name' => 'Test customer', 'code' => 'TEST', 'address' => 'Damascus']];
    }
}
