<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * php artisan db:seed                         — справочники + демо-данные
     * php artisan db:seed --class=DictionarySeeder — только справочники (для продакшена)
     */
    public function run(): void
    {
        $this->call(DictionarySeeder::class);
        $this->call(BankSeeder::class);

        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
