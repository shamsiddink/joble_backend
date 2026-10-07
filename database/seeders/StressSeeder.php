<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Обёртка над offers:stress — чтобы работало и через db:seed --class=StressSeeder. */
class StressSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->call('offers:stress', [
            'count' => (int) env('STRESS_OFFERS', 200000),
        ]);
    }
}
