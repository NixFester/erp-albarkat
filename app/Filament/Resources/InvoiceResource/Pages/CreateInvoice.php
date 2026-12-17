<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\PaymentMethod;
use App\Models\ProductVariantSize;
use App\Services\DocumentNumberService;
use App\Services\FraudNotifier;
use App\Services\InventoryService;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    protected static ?string $title = 'Buat Invoice Baru';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $user = Auth::user();
        $storeId = BranchScope::canViewAllStores($user)
            ? (int) ($data['from_store_id'] ?? BranchScope::defaultStoreId($user))
            : (int) BranchScope::defaultStoreId($user);

        $rawItems = $data['items'] ?? [];
        if (empty($rawItems)) {
            Notification::make()
                ->danger()
                ->title('Daftar barang masih kosong')
                ->body('Tambahkan minimal satu barang karpet sebelum menyimpan.')
                ->send();

            $this->halt();
        }

        $normalizedItems = [];
        foreach ($rawItems as $row) {
            $normalizedItems[] = [
                'product_variant_size_id' => (int) $row['product_variant_size_id'],
                'qty' => QtyFormatter::normalize(QtyFormatter::parse($row['qty'] ?? 0)),
                'unit' => filled($row['unit'] ?? null) ? QtyFormatter::normalizeUnit((string) $row['unit']) : null,
                'price' => InvoiceResource::parseRupiah($row['price'] ?? 0),
            ];
        }

        $inventoryService = app(InventoryService::class);
        $numberService = app(DocumentNumberService::class);
        $fraudNotifier = app(FraudNotifier::class);

        try {
            return DB::transaction(function () use ($data, $storeId, $normalizedItems, $user, $inventoryService, $numberService, $fraudNotifier): Invoice {
                $inventoryService->deduct($storeId, $normalizedItems);

                $transactionDate = Carbon::parse($data['transaction_date'] ?? now()->toDateString());
                $invoiceNumber = $numberService->generateInvoiceNumber($storeId, $transactionDate);

                $totalAmount = 0.0;
                $sizeCache = [];
                foreach ($normalizedItems as $item) {
                    $sizeId = $item['product_variant_size_id'];
                    $sizeCache[$sizeId] ??= ProductVariantSize::with('variant.product')->findOrFail($sizeId);
                    $totalAmount += round($item['qty'] * $item['price'], 2);
                }
                $totalAmount = round($totalAmount, 2);

                $initialPayment = InvoiceResource::parseRupiah($data['initial_payment'] ?? 0);
                if ($initialPayment > 0 && empty($data['payment_method_id'])) {
                    throw new RuntimeException('Pilih metode pembayaran jika mengisi jumlah bayar awal.');
                }

                $paidAmount = min($initialPayment, $totalAmount);
                $paymentStatus = 'unpaid';
                if ($paidAmount >= $totalAmount && $totalAmount > 0) {
                    $paymentStatus = 'paid';
                } elseif ($paidAmount > 0) {
                    $paymentStatus = 'partial';
                }

                $invoice = Invoice::create([
                    'invoice_number' => $invoiceNumber,
                    'user_id' => $user?->id,
                    'from_store_id' => $storeId,
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'] ?? null,
                    'customer_address' => $data['customer_address'] ?? null,
                    'total_amount' => $totalAmount,
                    'paid_amount' => $paidAmount,
                    'payment_status' => $paymentStatus,
                    'notes' => $data['notes'] ?? null,
                    'transaction_date' => $transactionDate->toDateString(),
                ]);

                $discountedItems = [];
                foreach ($normalizedItems as $item) {
                    $size = $sizeCache[$item['product_variant_size_id']];
                    $variant = $size->variant;
                    $catalogPrice = ($size->price !== null && (float) $size->price > 0) ? (float) $size->price : null;
                    $costPrice = ($size->cost_price !== null && (float) $size->cost_price > 0)
                        ? (float) $size->cost_price
                        : (($size->price !== null && (float) $size->price > 0) ? (float) $size->price : null);
                    $soldPrice = (float) $item['price'];
                    $unit = $item['unit'] ?? QtyFormatter::normalizeUnit($size->unit);

                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'product_id' => $variant->product_id,
                        'product_variant_id' => $variant->id,
                        'product_variant_size_id' => $size->id,
                        'qty' => $item['qty'],
                        'unit' => $unit,
                        'price' => $soldPrice,
                        'catalog_price' => $catalogPrice,
                        'cost_price' => $costPrice,
                        'subtotal' => round($item['qty'] * $soldPrice, 2),
                    ]);

                    if ($catalogPrice !== null && $soldPrice < $catalogPrice) {
                        $discountedItems[] = [
                            'name' => trim(($variant->product?->name ?? '').' - '.$variant->name.' ('.$size->size.')'),
                            'catalog_price' => $catalogPrice,
                            'sold_price' => $soldPrice,
                        ];
                    }
                }

                if ($paidAmount > 0 && ! empty($data['payment_method_id'])) {
                    $paymentMethodId = (int) $data['payment_method_id'];
                    $attachmentPath = PaymentMethod::isNonCashId($paymentMethodId)
                        ? InvoiceResource::normalizeUploadedPath($data['payment_attachment_path'] ?? null)
                        : null;

                    InvoicePayment::create([
                        'invoice_id' => $invoice->id,
                        'payment_method_id' => $paymentMethodId,
                        'amount' => $paidAmount,
                        'reference_number' => $data['payment_reference'] ?? null,
                        'notes' => $data['payment_notes'] ?? null,
                        'attachment_path' => $attachmentPath,
                        'user_id' => $user?->id,
                    ]);
                }

                $invoice->loadMissing('fromStore');

                if (! empty($discountedItems)) {
                    $fraudNotifier->notifyPriceBelowCatalog($invoice, $discountedItems, $user);
                }

                if ($transactionDate->lt(Carbon::today())) {
                    $fraudNotifier->notifyBackdatedTransaction(
                        'Invoice Penjualan',
                        "#{$invoice->invoice_number}",
                        $transactionDate->translatedFormat('d M Y'),
                        $user
                    );
                }

                return $invoice;
            });
        } catch (RuntimeException $e) {
            Notification::make()
                ->danger()
                ->title('Gagal membuat invoice')
                ->body($e->getMessage())
                ->send();

            $this->halt();
        }
    }
}
