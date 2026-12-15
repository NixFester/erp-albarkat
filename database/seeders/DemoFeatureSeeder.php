<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Expense;
use App\Models\FinanceLookup;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\PaymentMethod;
use App\Models\PendingPayment;
use App\Models\Product;
use App\Models\ProductTransfer;
use App\Models\ProductTransferItem;
use App\Models\ProductTransferPayment;
use App\Models\ProductVariantSize;
use App\Models\Store;
use App\Models\User;
use App\Services\FraudNotifier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;

class DemoFeatureSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Master Stores (Cabang)
        $pusat = Store::updateOrCreate(
            ['code' => 'PST'],
            [
                'name' => 'Istana Al-Barkat Pusat',
                'is_main' => true,
                'phone_number' => '0813-8999-6500',
                'fax' => '(021) 7666 270',
                'email' => 'al_barkat0007@yahoo.com',
                'website' => 'www.albarkat-carpets.com',
                'address' => 'Jl. RS. Fatmawati Raya No.28 AA 1, Cipete Selatan, Cilandak, Jakarta Selatan 12420',
            ]
        );

        $kemang = Store::updateOrCreate(
            ['code' => 'KMG'],
            [
                'name' => 'Cabang Kemang',
                'is_main' => false,
                'phone_number' => '021-7199-8800',
                'fax' => '(021) 7199 8801',
                'email' => 'kemang@albarkat-carpets.com',
                'website' => 'www.albarkat-carpets.com',
                'address' => 'Jl. Kemang Raya No.45, Bangka, Mampang Prapatan, Jakarta Selatan',
            ]
        );

        $kelapaGading = Store::updateOrCreate(
            ['code' => 'KLG'],
            [
                'name' => 'Cabang Kelapa Gading',
                'is_main' => false,
                'phone_number' => '021-4585-9900',
                'fax' => '(021) 4585 9901',
                'email' => 'kelapagading@albarkat-carpets.com',
                'website' => 'www.albarkat-carpets.com',
                'address' => 'Jl. Boulevard Raya Blok QA3 No.12, Kelapa Gading, Jakarta Utara',
            ]
        );

        // 2. Demo Users across all roles (short password "1234" works across all guards)
        $shortPassword = Hash::make('1234');

        $superAdmin = User::updateOrCreate(
            ['username' => 'superadmin'],
            [
                'name' => 'Haji Malik (Super Admin)',
                'initials' => 'HM',
                'email' => 'superadmin@albarkat.test',
                'password' => $shortPassword,
                'store_id' => $pusat->id,
                'role' => 'super_admin',
                'is_active' => true,
            ]
        );

        $adminToko = User::updateOrCreate(
            ['username' => 'admintoko'],
            [
                'name' => 'Siti Aminah (Admin Kemang)',
                'initials' => 'SA',
                'email' => 'admintoko@albarkat.test',
                'password' => $shortPassword,
                'store_id' => $kemang->id,
                'role' => 'admin_toko',
                'is_active' => true,
            ]
        );

        $adminGudang = User::updateOrCreate(
            ['username' => 'admingudang'],
            [
                'name' => 'Budi Santoso (Admin Gudang)',
                'initials' => 'BS',
                'email' => 'admingudang@albarkat.test',
                'password' => $shortPassword,
                'store_id' => $pusat->id,
                'role' => 'admin_gudang',
                'is_active' => true,
            ]
        );

        $adminAcc = User::updateOrCreate(
            ['username' => 'adminacc'],
            [
                'name' => 'Dewi Lestari (Admin Keuangan)',
                'initials' => 'DL',
                'email' => 'adminacc@albarkat.test',
                'password' => $shortPassword,
                'store_id' => $pusat->id,
                'role' => 'admin_acc',
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['username' => 'staffnonaktif'],
            [
                'name' => 'Rudi Hartono (Nonaktif)',
                'initials' => 'RH',
                'email' => 'staffnonaktif@albarkat.test',
                'password' => $shortPassword,
                'store_id' => $kelapaGading->id,
                'role' => 'admin_toko',
                'is_active' => false,
            ]
        );

        // 3. Payment Methods, Lookups & Products
        $this->call([
            PaymentMethodSeeder::class,
            FinanceLookupSeeder::class,
            ProductSeeder::class,
        ]);

        // Ensure every product size has healthy stock across our 3 demo stores
        $allSizes = ProductVariantSize::with('variant.product')->get();
        foreach ([$pusat, $kemang, $kelapaGading] as $store) {
            foreach ($allSizes as $size) {
                $inv = Inventory::firstOrCreate(
                    ['store_id' => $store->id, 'product_variant_size_id' => $size->id],
                    ['qty' => $store->is_main ? 18 : 8]
                );
                if ($inv->qty < 5) {
                    $inv->qty = $store->is_main ? 18 : 8;
                    $inv->save();
                }
            }
        }

        $cash = PaymentMethod::where('name', 'Cash')->firstOrFail();
        $transfer = PaymentMethod::where('name', 'Transfer')->firstOrFail();
        $qris = PaymentMethod::where('name', 'QRIS')->firstOrFail();

        $size1 = $allSizes->get(0) ?? ProductVariantSize::firstOrFail();
        $size2 = $allSizes->get(1) ?? $size1;
        $size3 = $allSizes->get(2) ?? $size1;

        // 4. Announcements (Pengumuman)
        Announcement::firstOrCreate(
            ['title' => 'Target Tutup Kas Harian Pukul 17:00 WIB'],
            [
                'content' => 'Mohon seluruh kasir cabang memastikan setoran kas tunai tercatat sebelum jam tutup toko.',
                'is_active' => true,
                'created_by' => $superAdmin->id,
                'updated_by' => $superAdmin->id,
            ]
        );

        Announcement::firstOrCreate(
            ['title' => 'Pengiriman Kontainer Karpet Turki Batch Desember'],
            [
                'content' => 'Stok baru Al-Abeer & Afghan Beljik ukuran masjid telah tersedia di Gudang Utama.',
                'is_active' => true,
                'created_by' => $superAdmin->id,
                'updated_by' => $superAdmin->id,
            ]
        );

        Announcement::firstOrCreate(
            ['title' => 'Arsip: Jadwal Stock Opname Bulan Lalu'],
            [
                'content' => 'Kegiatan stock opname bulan lalu sudah selesai dengan selisih nol.',
                'is_active' => false,
                'created_by' => $superAdmin->id,
                'updated_by' => $superAdmin->id,
            ]
        );

        // 5. Penjualan (Invoices covering every state + prior month + chart spread + Fraud alerts)
        $fraudNotifier = app(FraudNotifier::class);

        $this->seedInvoice(
            invoiceNumber: 'DEMO-INV-TODAY-CASH',
            data: [
                'user_id' => $adminToko->id,
                'from_store_id' => $kemang->id,
                'customer_name' => 'Masjid Raya Al-Huda',
                'customer_phone' => '081288881111',
                'customer_address' => 'Jl. Bangka IX No.10, Jakarta Selatan',
                'notes' => 'Pengambilan langsung di Cabang Kemang',
                'transaction_date' => now()->toDateString(),
                'is_cancelled' => false,
                'created_at' => now(),
            ],
            items: [
                ['size' => $size1, 'qty' => 2, 'price' => (float) $size1->price],
            ],
            payments: [
                ['method' => $cash, 'amount' => (float) $size1->price * 2, 'is_stored' => false, 'user_id' => $adminToko->id, 'created_at' => now()],
            ],
        );

        $this->seedInvoice(
            invoiceNumber: 'DEMO-INV-TODAY-TRF',
            data: [
                'user_id' => $superAdmin->id,
                'from_store_id' => $pusat->id,
                'customer_name' => 'Ibu Hj. Fatimah',
                'customer_phone' => '081199992222',
                'customer_address' => 'Pondok Indah, Jakarta Selatan',
                'notes' => 'Lunas via Transfer BCA',
                'transaction_date' => now()->toDateString(),
                'is_cancelled' => false,
                'created_at' => now(),
            ],
            items: [
                ['size' => $size2, 'qty' => 1, 'price' => (float) $size2->price],
                ['size' => $size3, 'qty' => 1, 'price' => (float) $size3->price],
            ],
            payments: [
                [
                    'method' => $transfer,
                    'amount' => (float) $size2->price + (float) $size3->price,
                    'is_stored' => true,
                    'stored_by' => $adminAcc->id,
                    'stored_at' => now(),
                    'user_id' => $superAdmin->id,
                    'reference_number' => 'BCA-998123',
                    'created_at' => now(),
                ],
            ],
        );

        // Below-catalog price sale (triggers Super Admin bell notification & "Di Bawah Katalog" badge)
        $discountedInvoice = $this->seedInvoice(
            invoiceNumber: 'DEMO-INV-DISKON',
            data: [
                'user_id' => $adminToko->id,
                'from_store_id' => $kemang->id,
                'customer_name' => 'Bpk. Hendra Kusuma',
                'customer_phone' => '081377773333',
                'customer_address' => 'Cilandak, Jakarta Selatan',
                'notes' => 'Negosiasi harga pelanggan lama',
                'transaction_date' => now()->subDays(1)->toDateString(),
                'is_cancelled' => false,
                'created_at' => now()->subDays(1),
            ],
            items: [
                ['size' => $size2, 'qty' => 1, 'price' => max(100000, (float) $size2->price - 500000)],
            ],
            payments: [
                ['method' => $qris, 'amount' => max(100000, (float) $size2->price - 500000), 'is_stored' => true, 'stored_by' => $adminAcc->id, 'stored_at' => now()->subDays(1), 'user_id' => $adminToko->id, 'created_at' => now()->subDays(1)],
            ],
            onCreated: function (Invoice $inv) use ($fraudNotifier, $adminToko, $size2): void {
                $sold = max(100000, (float) $size2->price - 500000);
                $fraudNotifier->notifyPriceBelowCatalog($inv, [
                    [
                        'name' => trim(($size2->variant?->product?->name ?? '') . ' - ' . ($size2->variant?->name ?? '') . ' (' . $size2->size . ')'),
                        'catalog_price' => (float) $size2->price,
                        'sold_price' => $sold,
                    ],
                ], $adminToko);
            }
        );

        // Partial payment -> automatically appears in Piutang
        $this->seedInvoice(
            invoiceNumber: 'DEMO-INV-DP-PARTIAL',
            data: [
                'user_id' => $adminToko->id,
                'from_store_id' => $kemang->id,
                'customer_name' => 'Yayasan Nurul Iman',
                'customer_phone' => '081566664444',
                'customer_address' => 'Pasar Minggu, Jakarta Selatan',
                'notes' => 'DP 2.500.000, pelunasan setelah pemasangan',
                'transaction_date' => now()->subDays(2)->toDateString(),
                'is_cancelled' => false,
                'created_at' => now()->subDays(2),
            ],
            items: [
                ['size' => $size2, 'qty' => 3, 'price' => (float) $size2->price],
            ],
            payments: [
                ['method' => $cash, 'amount' => 2500000, 'is_stored' => false, 'user_id' => $adminToko->id, 'created_at' => now()->subDays(2)],
            ],
        );

        // Unpaid invoice -> automatically appears in Piutang
        $this->seedInvoice(
            invoiceNumber: 'DEMO-INV-UNPAID',
            data: [
                'user_id' => $superAdmin->id,
                'from_store_id' => $kelapaGading->id,
                'customer_name' => 'Hotel Santika Gading',
                'customer_phone' => '081755556666',
                'customer_address' => 'Kelapa Gading, Jakarta Utara',
                'notes' => 'Invoice tempo 14 hari',
                'transaction_date' => now()->subDays(4)->toDateString(),
                'is_cancelled' => false,
                'created_at' => now()->subDays(4),
            ],
            items: [
                ['size' => $size3, 'qty' => 2, 'price' => (float) $size3->price],
            ],
            payments: [],
        );

        // Cancelled invoice -> notifies Super Admin bell & excluded from Neraca/Statistik
        $this->seedInvoice(
            invoiceNumber: 'DEMO-INV-CANCELLED',
            data: [
                'user_id' => $adminToko->id,
                'from_store_id' => $kemang->id,
                'customer_name' => 'Bpk. Darmawan (Batal)',
                'customer_phone' => '081844447777',
                'customer_address' => 'Tebet, Jakarta Selatan',
                'notes' => 'Pelanggan membatalkan pesanan ukuran',
                'transaction_date' => now()->subDays(5)->toDateString(),
                'is_cancelled' => true,
                'cancelled_at' => now()->subDays(5),
                'cancelled_by' => $adminToko->id,
                'created_at' => now()->subDays(5),
            ],
            items: [
                ['size' => $size1, 'qty' => 2, 'price' => (float) $size1->price],
            ],
            payments: [
                ['method' => $cash, 'amount' => 1000000, 'is_stored' => false, 'user_id' => $adminToko->id, 'created_at' => now()->subDays(5)],
            ],
            onCreated: fn (Invoice $inv) => $fraudNotifier->notifyInvoiceCancelled($inv, $adminToko),
        );

        // Prior-month paid invoice (gives realistic positive starting balance in Neraca)
        $lastMonth = now()->subMonth()->startOfMonth()->addDays(10);
        $this->seedInvoice(
            invoiceNumber: 'DEMO-INV-BULAN-LALU',
            data: [
                'user_id' => $superAdmin->id,
                'from_store_id' => $pusat->id,
                'customer_name' => 'Masjid Agung Kebayoran',
                'customer_phone' => '081299990000',
                'customer_address' => 'Kebayoran Baru, Jakarta Selatan',
                'notes' => 'Transaksi bulan lalu lunas',
                'transaction_date' => $lastMonth->toDateString(),
                'is_cancelled' => false,
                'created_at' => $lastMonth,
            ],
            items: [
                ['size' => $size2, 'qty' => 4, 'price' => (float) $size2->price],
            ],
            payments: [
                [
                    'method' => $transfer,
                    'amount' => (float) $size2->price * 4,
                    'is_stored' => true,
                    'stored_by' => $adminAcc->id,
                    'stored_at' => $lastMonth,
                    'user_id' => $superAdmin->id,
                    'created_at' => $lastMonth,
                ],
            ],
        );

        // 6. Gudang Transfers (Barang Masuk + Barang Keluar antar cabang + ke pelanggan)
        if (! ProductTransfer::where('transnumber', 'DEMO-TRF-IN-0001PST')->exists()) {
            $trfIn = ProductTransfer::create([
                'type' => 'in',
                'transnumber' => 'DEMO-TRF-IN-0001PST',
                'from_store_id' => null,
                'to_store_id' => $pusat->id,
                'user_id' => $adminGudang->id,
                'supplier_name' => 'PT Karpet Istanbul Jaya',
                'transaction_date' => now()->subDays(3)->toDateString(),
            ]);
            ProductTransferItem::create([
                'product_transfer_id' => $trfIn->id,
                'product_id' => $size1->variant->product_id,
                'product_variant_id' => $size1->variant->id,
                'product_variant_size_id' => $size1->id,
                'qty' => 10,
            ]);
            ProductTransferPayment::create(['product_transfer_id' => $trfIn->id, 'link' => 'https://drive.google.com/file/d/demo-termin-1']);
            ProductTransferPayment::create(['product_transfer_id' => $trfIn->id, 'link' => 'https://drive.google.com/file/d/demo-termin-2']);
        }

        if (! ProductTransfer::where('transnumber', 'DEMO-TRF-OUT-0001PST')->exists()) {
            $trfOutStore = ProductTransfer::create([
                'type' => 'out',
                'transnumber' => 'DEMO-TRF-OUT-0001PST',
                'destination_type' => 'store',
                'from_store_id' => $pusat->id,
                'to_store_id' => $kemang->id,
                'user_id' => $adminGudang->id,
                'transaction_date' => now()->subDays(1)->toDateString(),
            ]);
            ProductTransferItem::create([
                'product_transfer_id' => $trfOutStore->id,
                'product_id' => $size2->variant->product_id,
                'product_variant_id' => $size2->variant->id,
                'product_variant_size_id' => $size2->id,
                'qty' => 4,
            ]);
        }

        if (! ProductTransfer::where('transnumber', 'DEMO-TRF-OUT-0002KMG')->exists()) {
            $trfOutCust = ProductTransfer::create([
                'type' => 'out',
                'transnumber' => 'DEMO-TRF-OUT-0002KMG',
                'destination_type' => 'customer',
                'from_store_id' => $kemang->id,
                'user_id' => $adminGudang->id,
                'customer_name' => 'Masjid Al-Ikhlas Cipete',
                'customer_phone' => '081244445555',
                'customer_address' => 'Jl. Cipete Raya No.88, Jakarta Selatan',
                'transaction_date' => now()->toDateString(),
            ]);
            ProductTransferItem::create([
                'product_transfer_id' => $trfOutCust->id,
                'product_id' => $size3->variant->product_id,
                'product_variant_id' => $size3->variant->id,
                'product_variant_size_id' => $size3->id,
                'qty' => 2,
            ]);
        }

        // 7. Keuangan: Expenses & Pending Payments (Utang + Piutang Manual)
        $listrikLookup = FinanceLookup::where('type', 'expense')->where('name', 'Listrik')->first();
        $transportLookup = FinanceLookup::where('type', 'expense')->where('name', 'Transportasi')->first();
        $sewaLookup = FinanceLookup::where('type', 'expense')->where('name', 'Sewa')->first();

        if (! Expense::where('notes', 'DEMO: Token listrik showroom')->exists()) {
            Expense::create([
                'store_id' => $kemang->id,
                'user_id' => $adminToko->id,
                'description' => 'Listrik',
                'description_lookup_id' => $listrikLookup?->id,
                'total' => 750000,
                'notes' => 'DEMO: Token listrik showroom',
                'transaction_date' => now()->toDateString(),
            ]);
        }

        if (! Expense::where('notes', 'DEMO: Ongkos kirim karpet ke masjid')->exists()) {
            Expense::create([
                'store_id' => $pusat->id,
                'user_id' => $adminAcc->id,
                'description' => 'Transportasi',
                'description_lookup_id' => $transportLookup?->id,
                'total' => 450000,
                'notes' => 'DEMO: Ongkos kirim karpet ke masjid',
                'transaction_date' => now()->toDateString(),
            ]);
        }

        if (! Expense::where('notes', 'DEMO: Biaya sewa gudang bulan lalu')->exists()) {
            $priorExpense = Expense::create([
                'store_id' => $pusat->id,
                'user_id' => $adminAcc->id,
                'description' => 'Sewa',
                'description_lookup_id' => $sewaLookup?->id,
                'total' => 3000000,
                'notes' => 'DEMO: Biaya sewa gudang bulan lalu',
                'transaction_date' => $lastMonth->toDateString(),
            ]);
            DB::table('expenses')->where('id', $priorExpense->id)->update([
                'created_at' => $lastMonth,
                'updated_at' => $lastMonth,
            ]);
        }

        $supplierALookup = FinanceLookup::where('type', 'utang')->where('name', 'Supplier A')->first();
        $biayaKirimLookup = FinanceLookup::where('type', 'utang')->where('name', 'Biaya Kirim')->first();
        $konsinyasiLookup = FinanceLookup::where('type', 'piutang')->where('name', 'Piutang Konsinyasi')->first();
        $customerALookup = FinanceLookup::where('type', 'piutang')->where('name', 'Customer A')->first();

        if (! PendingPayment::where('notes', 'DEMO: Termin 2 pembelian karpet Turki')->exists()) {
            PendingPayment::create([
                'store_id' => $pusat->id,
                'user_id' => $adminAcc->id,
                'type' => 'utang',
                'description' => 'Supplier A',
                'description_lookup_id' => $supplierALookup?->id,
                'amount' => 15000000,
                'notes' => 'DEMO: Termin 2 pembelian karpet Turki',
                'transaction_date' => now()->subDays(2)->toDateString(),
            ]);
        }

        if (! PendingPayment::where('notes', 'DEMO: Tagihan ekspedisi antar pulau')->exists()) {
            PendingPayment::create([
                'store_id' => $kemang->id,
                'user_id' => $adminAcc->id,
                'type' => 'utang',
                'description' => 'Biaya Kirim',
                'description_lookup_id' => $biayaKirimLookup?->id,
                'amount' => 1850000,
                'notes' => 'DEMO: Tagihan ekspedisi antar pulau',
                'transaction_date' => now()->subDays(1)->toDateString(),
            ]);
        }

        if (! PendingPayment::where('notes', 'DEMO: Konsinyasi pameran mall bulan ini')->exists()) {
            PendingPayment::create([
                'store_id' => $pusat->id,
                'user_id' => $adminAcc->id,
                'type' => 'piutang',
                'description' => 'Piutang Konsinyasi',
                'description_lookup_id' => $konsinyasiLookup?->id,
                'amount' => 6500000,
                'notes' => 'DEMO: Konsinyasi pameran mall bulan ini',
                'transaction_date' => now()->subDays(3)->toDateString(),
            ]);
        }

        if (! PendingPayment::where('notes', 'DEMO: Selisih pelunasan proyek kantor')->exists()) {
            PendingPayment::create([
                'store_id' => $kelapaGading->id,
                'user_id' => $adminAcc->id,
                'type' => 'piutang',
                'description' => 'Customer A',
                'description_lookup_id' => $customerALookup?->id,
                'amount' => 2250000,
                'notes' => 'DEMO: Selisih pelunasan proyek kantor',
                'transaction_date' => now()->subDays(1)->toDateString(),
            ]);
        }

        // 8. Ensure >10 Activity entries (including an older >40-day record) to exercise full pagination
        if (! Activity::where('description', 'DEMO: Aktivitas arsip lebih dari 30 hari')->exists()) {
            Activity::create([
                'log_name' => 'default',
                'description' => 'DEMO: Aktivitas arsip lebih dari 30 hari',
                'event' => 'updated',
                'causer_type' => User::class,
                'causer_id' => $superAdmin->id,
                'created_at' => now()->subDays(45),
                'updated_at' => now()->subDays(45),
            ]);
        }

        // 9. Sales Report 5%/10%, Cost Price, and Decimal Qty Demo
        $this->call([
            SalesReportDemoSeeder::class,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array{size: ProductVariantSize, qty: int, price: float}>  $items
     * @param  array<int, array<string, mixed>>  $payments
     */
    private function seedInvoice(
        string $invoiceNumber,
        array $data,
        array $items,
        array $payments,
        ?\Closure $onCreated = null,
    ): Invoice {
        $existing = Invoice::where('invoice_number', $invoiceNumber)->first();
        if ($existing) {
            return $existing;
        }

        $totalAmount = 0.0;
        foreach ($items as $item) {
            $totalAmount += $item['qty'] * $item['price'];
        }

        $paidAmount = 0.0;
        foreach ($payments as $pay) {
            $paidAmount += (float) $pay['amount'];
        }

        $paymentStatus = 'unpaid';
        if ($paidAmount >= $totalAmount && $totalAmount > 0) {
            $paymentStatus = 'paid';
        } elseif ($paidAmount > 0) {
            $paymentStatus = 'partial';
        }

        $createdAt = $data['created_at'] ?? now();
        unset($data['created_at']);

        $invoice = Invoice::create(array_merge($data, [
            'invoice_number' => $invoiceNumber,
            'total_amount' => $totalAmount,
            'paid_amount' => $paidAmount,
            'payment_status' => $paymentStatus,
        ]));

        DB::table('invoices')->where('id', $invoice->id)->update([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        foreach ($items as $item) {
            $size = $item['size'];
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'product_id' => $size->variant->product_id,
                'product_variant_id' => $size->variant->id,
                'product_variant_size_id' => $size->id,
                'qty' => $item['qty'],
                'price' => $item['price'],
                'catalog_price' => (float) $size->price,
                'cost_price' => $size->cost_price !== null ? (float) $size->cost_price : null,
                'subtotal' => $item['qty'] * $item['price'],
            ]);
        }

        foreach ($payments as $pay) {
            $payCreatedAt = $pay['created_at'] ?? $createdAt;
            $payment = InvoicePayment::create([
                'invoice_id' => $invoice->id,
                'payment_method_id' => $pay['method']->id,
                'amount' => $pay['amount'],
                'reference_number' => $pay['reference_number'] ?? null,
                'notes' => $pay['notes'] ?? null,
                'user_id' => $pay['user_id'] ?? $invoice->user_id,
                'is_stored' => $pay['is_stored'] ?? false,
                'stored_by' => $pay['stored_by'] ?? null,
                'stored_at' => $pay['stored_at'] ?? null,
            ]);

            DB::table('invoice_payments')->where('id', $payment->id)->update([
                'created_at' => $payCreatedAt,
                'updated_at' => $payCreatedAt,
            ]);
        }

        $invoice->loadMissing('fromStore');

        if ($onCreated) {
            $onCreated($invoice);
        }

        return $invoice;
    }
}
