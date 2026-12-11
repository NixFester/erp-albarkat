<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
     public function run() {
        $this->call(StoreSeeder::class);
        $this->call(UserSeeder::class);
        $this->call(ProductSeeder::class);
        $this->call(PaymentMethodSeeder::class);
    $this->call(FinanceLookupSeeder::class);
    $this->call(PaymentDescriptionLookupSeeder::class);
    }
}
