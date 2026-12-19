<?php

namespace Database\Seeders;

use App\Models\Tariff;
use Illuminate\Database\Seeder;

class TariffSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing')) {
            Tariff::factory()->create();
        }
    }
}
