<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Store;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        Store::insert([
            [
                'name' => 'Gudang Utama',
                'is_main' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Toko Cabang 1',
                'is_main' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Toko Cabang 2',
                'is_main' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
