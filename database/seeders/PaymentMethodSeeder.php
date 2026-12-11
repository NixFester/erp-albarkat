<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create default payment methods
        $paymentMethods = [
            [
                'name' => 'Cash',
                'description' => 'Pembayaran tunai',
                'is_active' => true,
            ],
            [
                'name' => 'Transfer',
                'description' => 'Pembayaran melalui transfer bank',
                'is_active' => true,
            ],
            [
                'name' => 'Debit',
                'description' => 'Pembayaran melalui kartu debit',
                'is_active' => true,
            ],
            [
                'name' => 'Credit Card',
                'description' => 'Pembayaran melalui kartu kredit',
                'is_active' => true,
            ],
            [
                'name' => 'QRIS',
                'description' => 'Pembayaran melalui QRIS',
                'is_active' => true,
            ],
        ];

        foreach ($paymentMethods as $method) {
            PaymentMethod::firstOrCreate(['name' => $method['name']], $method);
        }
    }
}
