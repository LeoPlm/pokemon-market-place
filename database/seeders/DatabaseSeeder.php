<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * php artisan db:seed : catalogue de référence, puis données de démo (comptes et parcours dans docs/demo.md).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([CatalogSeeder::class, DemoSeeder::class]);
    }
}
