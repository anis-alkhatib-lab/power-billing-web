<?php

namespace Database\Factories;

use App\Models\Tariff;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tariff> */
class TariffFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['effective_on' => '2026-01-01', 'energy_rate' => '2.50', 'ampere_rate' => '5.00'];
    }
}
