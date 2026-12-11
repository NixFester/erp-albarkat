<?php

namespace Database\Seeders;

use App\Models\FinanceLookup;
use Illuminate\Database\Seeder;

class FinanceLookupSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            'expense' => [
                'Listrik',
                'Air',
                'Internet',
                'Transportasi',
                'Gaji Harian',
                'Sewa',
                'ATK',
                'Perawatan Toko',
            ],
            'utang' => [
                'Supplier A',
                'Supplier B',
                'Biaya Kirim',
                'Utang Operasional',
            ],
            'piutang' => [
                'Customer A',
                'Customer B',
                'Piutang Konsinyasi',
                'Piutang Lain-lain',
            ],
        ];

        foreach ($data as $type => $names) {
            foreach ($names as $name) {
                FinanceLookup::firstOrCreate(['type' => $type, 'name' => $name], ['type' => $type, 'name' => $name]);
            }
        }
    }
}
