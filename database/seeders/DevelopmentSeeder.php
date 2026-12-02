<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DevelopmentSeeder extends Seeder
{
    /**
     * Seed dummy and demo data for local development.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            UserSeeder::class,
            CategorySeeder::class,
            ProductSeeder::class,
            MenuSeeder::class,
            TaxDiscountSeeder::class,
            BercoMenuSeeder::class,
            CashierShiftSeeder::class,
            InventorySeeder::class,
            RecipeSeeder::class,
            MejaSeeder::class,
            OrderSeeder::class,
        ]);
    }
}
