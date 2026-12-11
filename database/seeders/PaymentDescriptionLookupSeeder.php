<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PaymentDescriptionLookupSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Ensure table exists
        if (!Schema::hasTable('payment_description_lookups')) {
            $this->command->info('Table payment_description_lookups does not exist; skipping seeder.');
            return;
        }

        $now = now();

        $items = [
            ['name' => 'DP', 'is_active' => true, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Angsuran', 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Lunas', 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
        ];

        // Prevent duplicates based on name
        foreach ($items as $item) {
            $exists = DB::table('payment_description_lookups')->where('name', $item['name'])->exists();
            if (!$exists) {
                DB::table('payment_description_lookups')->insert($item);
            }
        }

        $this->command->info('Seeded payment description lookups: DP, Angsuran, Lunas');
    }
}
