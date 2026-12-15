<?php

namespace Database\Seeders;

use App\Filament\Support\QtyFormatter;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantSize;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;

class SalesReportDemoSeeder extends Seeder
{
    public function run(): void
    {
        $pusat = Store::firstOrCreate(
            ['code' => 'PST'],
            [
                'name' => 'Istana Al-Barkat Pusat',
                'is_main' => true,
            ]
        );

        $kemang = Store::firstOrCreate(
            ['code' => 'KMG'],
            [
                'name' => 'Cabang Kemang',
                'is_main' => false,
            ]
        );

        $actor = User::where('store_id', $kemang->id)->where('is_active', true)->first()
            ?? User::where('is_active', true)->first()
            ?? User::factory()->create([
                'name' => 'Kasir Demo Sales Report',
                'username' => 'kasir_srd_demo',
                'role' => 'admin_toko',
                'store_id' => $kemang->id,
                'is_active' => true,
            ]);

        $cash = PaymentMethod::firstOrCreate(['name' => 'Cash'], ['is_active' => true]);
        $transfer = PaymentMethod::firstOrCreate(['name' => 'Transfer'], ['is_active' => true]);
        $debit = PaymentMethod::firstOrCreate(['name' => 'Debit'], ['is_active' => true]);
        $qris = PaymentMethod::firstOrCreate(['name' => 'QRIS'], ['is_active' => true]);

        // 1. Backfill sensible default cost_price on any existing sizes lacking it
        ProductVariantSize::whereNull('cost_price')->chunkById(100, function ($sizes): void {
            foreach ($sizes as $size) {
                $base = (float) ($size->price ?? 0);
                if ($base > 0) {
                    $size->cost_price = round($base * 0.45, 0);
                    $size->save();
                }
            }
        });

        // 2. Ensure client-example products exist with Pcs/Meter/Roll units, nullable price, and >= 100 stock
        $catalogSpec = [
            'emeral' => [
                'product' => 'Emeral Buana',
                'variant' => 'Standard',
                'ketebalan' => '8mm',
                'size' => 'Roll',
                'unit' => 'Roll',
                'cost_price' => 33333.0,
            ],
            'aurora_160' => [
                'product' => 'Aurora',
                'variant' => 'Motif Classic',
                'ketebalan' => '12mm',
                'size' => '160x210',
                'unit' => 'Pcs',
                'cost_price' => 244305.0,
            ],
            'aurora_115' => [
                'product' => 'Aurora',
                'variant' => 'Motif Classic',
                'ketebalan' => '12mm',
                'size' => '115x155',
                'unit' => 'Pcs',
                'cost_price' => 131191.0,
            ],
            'al_namaz' => [
                'product' => 'Al Namaz',
                'variant' => '01H',
                'ketebalan' => '14mm',
                'size' => '120x100',
                'unit' => 'Meter',
                'cost_price' => 330173.0,
            ],
            'al_nima' => [
                'product' => 'Al Nima',
                'variant' => '01H',
                'ketebalan' => '14mm',
                'size' => '120x100',
                'unit' => 'Meter',
                'cost_price' => 498917.0,
            ],
            'hambal' => [
                'product' => 'Hambal',
                'variant' => 'Classic',
                'ketebalan' => '12mm',
                'size' => '200x300',
                'unit' => 'Pcs',
                'cost_price' => 360000.0,
            ],
        ];

        $sizesByKey = [];
        foreach ($catalogSpec as $key => $spec) {
            $product = Product::firstOrCreate(['name' => $spec['product']]);
            $variant = ProductVariant::firstOrCreate(
                ['product_id' => $product->id, 'name' => $spec['variant']],
                ['ketebalan' => $spec['ketebalan']]
            );
            $size = ProductVariantSize::updateOrCreate(
                ['product_variant_id' => $variant->id, 'size' => $spec['size']],
                [
                    'unit' => $spec['unit'],
                    'price' => null,
                    'cost_price' => $spec['cost_price'],
                ]
            );

            foreach ([$pusat, $kemang] as $store) {
                $inv = Inventory::firstOrCreate(
                    ['store_id' => $store->id, 'product_variant_size_id' => $size->id],
                    ['qty' => 120]
                );
                if ((float) $inv->qty < 100) {
                    $inv->qty = 120;
                    $inv->save();
                }
            }

            $sizesByKey[$key] = $size->fresh('variant.product');
        }

        // Backfill cost_price & unit on any already-seeded demo invoice items missing them
        InvoiceItem::whereNull('cost_price')->with('productVariantSize:id,cost_price,unit')->chunkById(100, function ($items): void {
            foreach ($items as $item) {
                $dirty = false;
                if ($item->productVariantSize?->cost_price !== null) {
                    $item->cost_price = (float) $item->productVariantSize->cost_price;
                    $dirty = true;
                }
                if (! $item->unit && $item->productVariantSize?->unit) {
                    $item->unit = QtyFormatter::normalizeUnit($item->productVariantSize->unit);
                    $dirty = true;
                }
                if ($dirty) {
                    $item->save();
                }
            }
        });

        // 3. Seed 6 idempotent current-month invoices covering Pcs/Meter/Roll, 5%/10%, and EDC/Cash/Transfer/QRIS/Piutang
        $day1 = now()->startOfMonth()->toDateString();
        $day2 = now()->startOfMonth()->addDay()->min(now())->toDateString();
        $day3 = now()->startOfMonth()->addDays(2)->min(now())->toDateString();

        $demoInvoices = [
            [
                'invoice_number' => 'SRD-DEMO-01',
                'customer_name' => 'PT Espreso Italia',
                'transaction_date' => $day1,
                'is_cancelled' => false,
                'items' => [
                    ['size' => $sizesByKey['emeral'], 'qty' => 30, 'unit' => 'Roll', 'price' => 60000.0], // 1.80x -> 5%
                ],
                'payments' => [
                    ['method' => $cash, 'amount' => 1800000.0], // CASH
                ],
            ],
            [
                'invoice_number' => 'SRD-DEMO-02',
                'customer_name' => 'Pelanggan Aurora',
                'transaction_date' => $day1,
                'is_cancelled' => false,
                'items' => [
                    ['size' => $sizesByKey['aurora_160'], 'qty' => 1, 'unit' => 'Pcs', 'price' => 650000.0], // 2.66x -> 10%
                ],
                'payments' => [
                    ['method' => $debit, 'amount' => 650000.0], // EDC
                ],
            ],
            [
                'invoice_number' => 'SRD-DEMO-03',
                'customer_name' => 'Bp Jimy',
                'transaction_date' => $day2,
                'is_cancelled' => false,
                'items' => [
                    ['size' => $sizesByKey['al_namaz'], 'qty' => 6.5, 'unit' => 'Meter', 'price' => 507692.0], // decimal 6.5 Meter, 1.54x -> 5%
                ],
                'payments' => [
                    ['method' => $transfer, 'amount' => 3299998.0], // TRANSFER
                ],
            ],
            [
                'invoice_number' => 'SRD-DEMO-04',
                'customer_name' => 'Bp Nanang',
                'transaction_date' => $day2,
                'is_cancelled' => false,
                'items' => [
                    ['size' => $sizesByKey['al_nima'], 'qty' => 1, 'unit' => 'Meter', 'price' => 1000000.0], // 2.004x -> 10%
                ],
                'payments' => [
                    ['method' => $qris, 'amount' => 1000000.0], // QRIS
                ],
            ],
            [
                'invoice_number' => 'SRD-DEMO-05',
                'customer_name' => 'Ibu Ike',
                'transaction_date' => $day3,
                'is_cancelled' => false,
                'items' => [
                    ['size' => $sizesByKey['hambal'], 'qty' => 3, 'unit' => 'Pcs', 'price' => 750000.0],       // 2.08x
                    ['size' => $sizesByKey['aurora_115'], 'qty' => 1, 'unit' => 'Pcs', 'price' => 250000.0],   // 1.91x -> combined 2.500.000 vs 1.211.191 = 2.06x -> 10%
                ],
                'payments' => [
                    ['method' => $cash, 'amount' => 1000000.0], // CASH 1jt + PIUTANG 1,5jt
                ],
            ],
            [
                'invoice_number' => 'SRD-DEMO-06',
                'customer_name' => 'Pelanggan Batal',
                'transaction_date' => $day3,
                'is_cancelled' => true,
                'items' => [
                    ['size' => $sizesByKey['hambal'], 'qty' => 2, 'unit' => 'Pcs', 'price' => 750000.0],
                ],
                'payments' => [],
            ],
        ];

        foreach ($demoInvoices as $spec) {
            $totalAmount = 0.0;
            foreach ($spec['items'] as $row) {
                $totalAmount += round((float) $row['qty'] * (float) $row['price'], 2);
            }
            $totalAmount = round($totalAmount, 2);

            $rawPaid = 0.0;
            foreach ($spec['payments'] as $pay) {
                $rawPaid += (float) $pay['amount'];
            }
            $paidAmount = min(round($rawPaid, 2), $totalAmount);

            $paymentStatus = 'unpaid';
            if ($paidAmount >= $totalAmount && $totalAmount > 0) {
                $paymentStatus = 'paid';
            } elseif ($paidAmount > 0) {
                $paymentStatus = 'partial';
            }

            $invoice = Invoice::updateOrCreate(
                ['invoice_number' => $spec['invoice_number']],
                [
                    'user_id' => $actor->id,
                    'from_store_id' => $kemang->id,
                    'customer_name' => $spec['customer_name'],
                    'customer_phone' => '081200009999',
                    'total_amount' => $totalAmount,
                    'paid_amount' => $paidAmount,
                    'payment_status' => $paymentStatus,
                    'transaction_date' => $spec['transaction_date'],
                    'is_cancelled' => $spec['is_cancelled'],
                    'cancelled_at' => $spec['is_cancelled'] ? now() : null,
                    'cancelled_by' => $spec['is_cancelled'] ? $actor->id : null,
                    'notes' => 'DEMO: Sales Report 5% / 10%, Satuan & Payment Breakdown',
                ]
            );

            $invoice->items()->delete();
            foreach ($spec['items'] as $row) {
                /** @var ProductVariantSize $size */
                $size = $row['size'];
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'product_id' => $size->variant->product_id,
                    'product_variant_id' => $size->variant->id,
                    'product_variant_size_id' => $size->id,
                    'qty' => $row['qty'],
                    'unit' => $row['unit'],
                    'price' => $row['price'],
                    'catalog_price' => null,
                    'cost_price' => $size->cost_price !== null ? (float) $size->cost_price : null,
                    'subtotal' => round((float) $row['qty'] * (float) $row['price'], 2),
                ]);
            }

            $invoice->payments()->delete();
            foreach ($spec['payments'] as $pay) {
                InvoicePayment::create([
                    'invoice_id' => $invoice->id,
                    'payment_method_id' => $pay['method']->id,
                    'amount' => $pay['amount'],
                    'notes' => 'Pembayaran Demo Sales Report',
                    'user_id' => $actor->id,
                    'is_stored' => false,
                ]);
            }
        }
    }
}
