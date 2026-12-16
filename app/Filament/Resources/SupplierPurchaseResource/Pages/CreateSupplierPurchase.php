<?php

namespace App\Filament\Resources\SupplierPurchaseResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\SupplierPurchaseResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Filament\Support\RupiahInput;
use App\Models\Expense;
use App\Models\FinanceLookup;
use App\Models\PaymentMethod;
use App\Models\PendingPayment;
use App\Models\ProductTransfer;
use App\Models\ProductTransferItem;
use App\Models\ProductTransferPayment;
use App\Models\ProductVariantSize;
use App\Services\DocumentNumberService;
use App\Services\FraudNotifier;
use App\Services\InventoryService;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreateSupplierPurchase extends CreateRecord
{
    protected static string $resource = SupplierPurchaseResource::class;

    protected static ?string $title = 'Catat Beli dari Supplier';

    public function mount(): void
    {
        parent::mount();

        $shouldRestore = session()->has('supplier_purchase_draft')
            && (request()->boolean('returned_from_product') || session()->has('supplier_purchase_new_size_id'));

        if (! $shouldRestore) {
            return;
        }

        $draft = session()->pull('supplier_purchase_draft', []);
        $targetRowKey = session()->pull('supplier_purchase_target_row');
        $newSizeId = session()->pull('supplier_purchase_new_size_id');
        $newProductName = session()->pull('supplier_purchase_new_product_name');

        if (! is_array($draft)) {
            $draft = [];
        }

        $items = is_array($draft['items'] ?? null) ? $draft['items'] : [];
        if (empty($items)) {
            $items = [['product_variant_size_id' => null, 'qty' => 1, 'unit' => 'Pcs', 'unit_price' => null]];
        }

        $newSize = $newSizeId ? ProductVariantSize::find((int) $newSizeId) : null;
        if ($newSize) {
            $defaultUnitPrice = (ProductResource::canViewCostPrice() && $newSize->cost_price !== null && (float) $newSize->cost_price > 0)
                ? (float) $newSize->cost_price
                : null;

            if ($targetRowKey !== null && array_key_exists($targetRowKey, $items) && is_array($items[$targetRowKey])) {
                $existingQty = QtyFormatter::parse($items[$targetRowKey]['qty'] ?? 1);
                $items[$targetRowKey] = [
                    'product_variant_size_id' => (string) $newSize->id,
                    'qty' => $existingQty > 0 ? $existingQty : 1,
                    'unit' => QtyFormatter::normalizeUnit($newSize->unit),
                    'unit_price' => $defaultUnitPrice,
                ];
            } else {
                $placed = false;
                foreach ($items as $key => $row) {
                    if (is_array($row) && blank($row['product_variant_size_id'] ?? null)) {
                        $existingQty = QtyFormatter::parse($row['qty'] ?? 1);
                        $items[$key] = [
                            'product_variant_size_id' => (string) $newSize->id,
                            'qty' => $existingQty > 0 ? $existingQty : 1,
                            'unit' => QtyFormatter::normalizeUnit($newSize->unit),
                            'unit_price' => $defaultUnitPrice,
                        ];
                        $placed = true;
                        break;
                    }
                }

                if (! $placed) {
                    $items[] = [
                        'product_variant_size_id' => (string) $newSize->id,
                        'qty' => 1,
                        'unit' => QtyFormatter::normalizeUnit($newSize->unit),
                        'unit_price' => $defaultUnitPrice,
                    ];
                }
            }
        }

        $draft['items'] = $items;

        $itemsTotal = SupplierPurchaseResource::calculateItemsTotal($items);
        if ($itemsTotal > 0) {
            $draft['payment_amount'] = $itemsTotal;
        }

        $this->form->fill($draft);

        if ($newSize) {
            Notification::make()
                ->success()
                ->title('Karpet otomatis dipilih')
                ->body('Data karpet "' . ($newProductName ?: 'Baru') . '" berhasil ditambahkan ke daftar pembelian.')
                ->send();
        }
    }

    public function goToCreateProduct(?string $targetRowKey = null): void
    {
        $raw = $this->form->getRawState();

        $sanitizedItems = [];
        foreach ((is_array($raw['items'] ?? null) ? $raw['items'] : []) as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $unitPrice = filled($row['unit_price'] ?? null)
                ? round(InvoiceResource::parseRupiah($row['unit_price']), 2)
                : null;

            $sanitizedItems[$key] = [
                'product_variant_size_id' => filled($row['product_variant_size_id'] ?? null) ? (string) $row['product_variant_size_id'] : null,
                'qty' => $row['qty'] ?? 1,
                'unit' => filled($row['unit'] ?? null) ? QtyFormatter::normalizeUnit((string) $row['unit']) : 'Pcs',
                'unit_price' => ($unitPrice !== null && $unitPrice > 0) ? $unitPrice : null,
            ];
        }

        $paymentAmount = filled($raw['payment_amount'] ?? null)
            ? round(InvoiceResource::parseRupiah($raw['payment_amount']), 2)
            : null;

        $draft = [
            'to_store_id' => filled($raw['to_store_id'] ?? null) ? (int) $raw['to_store_id'] : BranchScope::defaultStoreId(),
            'transaction_date' => filled($raw['transaction_date'] ?? null) ? (string) $raw['transaction_date'] : now()->toDateString(),
            'supplier_name' => (string) ($raw['supplier_name'] ?? ''),
            'items' => $sanitizedItems,
            'payment_status' => (string) ($raw['payment_status'] ?? 'cash'),
            'payment_amount' => ($paymentAmount !== null && $paymentAmount > 0) ? $paymentAmount : null,
            'payment_notes' => (string) ($raw['payment_notes'] ?? ''),
        ];

        session([
            'supplier_purchase_draft' => $draft,
            'supplier_purchase_target_row' => $targetRowKey,
        ]);

        $this->redirect(ProductResource::getUrl('create', ['from_purchase' => 1]));
    }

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
        $rawItems = $data['items'] ?? [];

        if (empty($rawItems)) {
            Notification::make()
                ->danger()
                ->title('Daftar barang masih kosong')
                ->send();

            $this->halt();
        }

        $items = [];
        $itemsTotal = 0.0;
        foreach ($rawItems as $row) {
            $qty = QtyFormatter::normalize(QtyFormatter::parse($row['qty'] ?? 0));
            $parsedPrice = filled($row['unit_price'] ?? null)
                ? round(InvoiceResource::parseRupiah($row['unit_price']), 2)
                : null;
            $unitPrice = ($parsedPrice !== null && $parsedPrice > 0) ? $parsedPrice : null;

            if ($unitPrice !== null) {
                $itemsTotal += round((float) $qty * $unitPrice, 2);
            }

            $items[] = [
                'product_variant_size_id' => (int) $row['product_variant_size_id'],
                'qty' => $qty,
                'unit' => filled($row['unit'] ?? null) ? QtyFormatter::normalizeUnit((string) $row['unit']) : null,
                'unit_price' => $unitPrice,
            ];
        }
        $itemsTotal = round($itemsTotal, 2);

        $inventoryService = app(InventoryService::class);
        $numberService = app(DocumentNumberService::class);
        $fraudNotifier = app(FraudNotifier::class);

        try {
            $transfer = DB::transaction(function () use ($data, $items, $itemsTotal, $user, $inventoryService, $numberService, $fraudNotifier): ProductTransfer {
                $transactionDate = Carbon::parse($data['transaction_date'] ?? now()->toDateString());
                $toStoreId = BranchScope::canViewAllStores($user)
                    ? (int) ($data['to_store_id'] ?? BranchScope::defaultStoreId($user))
                    : (int) BranchScope::defaultStoreId($user);

                $supplierName = trim((string) ($data['supplier_name'] ?? ''));
                $paymentStatus = (string) ($data['payment_status'] ?? 'cash');
                $rawAmount = filled($data['payment_amount'] ?? null)
                    ? InvoiceResource::parseRupiah($data['payment_amount'])
                    : 0.0;
                $enteredAmount = round((float) $rawAmount, 2);

                $paymentNotes = trim((string) ($data['payment_notes'] ?? '')) ?: null;
                $rawPaymentLink = $data['payment_link'] ?? null;
                if (is_array($rawPaymentLink)) {
                    $rawPaymentLink = reset($rawPaymentLink) ?: null;
                }
                $paymentLink = trim((string) $rawPaymentLink) ?: null;

                $utangAmount = 0.0;
                $paidNow = 0.0;
                $remainingUtang = 0.0;
                $finalTransferStatus = $paymentStatus;

                if ($paymentStatus === 'unpaid') {
                    $utangAmount = $itemsTotal > 0 ? $itemsTotal : $enteredAmount;
                    if ($utangAmount <= 0) {
                        throw new RuntimeException('Nominal utang wajib diisi lebih dari 0 jika status Belum Bayar.');
                    }
                } else {
                    $paidNow = ($enteredAmount <= 0 && $itemsTotal > 0) ? $itemsTotal : $enteredAmount;
                    if ($itemsTotal > 0 && $paidNow > $itemsTotal) {
                        throw new RuntimeException(
                            'Nominal pembayaran (' . RupiahInput::format($paidNow) . ') melebihi Total Harga Barang (' . RupiahInput::format($itemsTotal) . ').'
                        );
                    }

                    $remainingUtang = ($itemsTotal > 0 && $paidNow > 0 && $paidNow < $itemsTotal)
                        ? round($itemsTotal - $paidNow, 2)
                        : 0.0;
                    $finalTransferStatus = $remainingUtang > 0 ? 'unpaid' : $paymentStatus;
                }

                $inventoryService->transferIn($toStoreId, $items);
                $transnumber = $numberService->generateTransferNumber('in', $toStoreId, $transactionDate);

                $transfer = ProductTransfer::create([
                    'type' => 'in',
                    'transnumber' => $transnumber,
                    'destination_type' => 'store',
                    'from_store_id' => null,
                    'to_store_id' => $toStoreId,
                    'user_id' => $user?->id,
                    'supplier_name' => $supplierName,
                    'payment_status' => $finalTransferStatus,
                    'transaction_date' => $transactionDate->toDateString(),
                    'status' => 'completed',
                ]);

                foreach ($items as $item) {
                    $size = ProductVariantSize::with('variant')->findOrFail($item['product_variant_size_id']);
                    ProductTransferItem::create([
                        'product_transfer_id' => $transfer->id,
                        'product_id' => $size->variant->product_id,
                        'product_variant_id' => $size->variant->id,
                        'product_variant_size_id' => $size->id,
                        'qty' => $item['qty'],
                        'unit' => $item['unit'] ?? QtyFormatter::normalizeUnit($size->unit),
                        'unit_price' => $item['unit_price'],
                    ]);

                    if ($item['unit_price'] !== null && $item['unit_price'] > 0) {
                        $size->update([
                            'cost_price' => $item['unit_price'],
                        ]);
                    }
                }

                if ($paymentStatus === 'unpaid') {
                    $lookup = FinanceLookup::firstOrCreate([
                        'type' => 'utang',
                        'name' => $supplierName ?: 'Supplier Karpet',
                    ]);

                    PendingPayment::create([
                        'store_id' => $toStoreId,
                        'user_id' => $user?->id,
                        'type' => 'utang',
                        'product_transfer_id' => $transfer->id,
                        'description' => 'Utang Supplier: ' . ($supplierName ?: 'Supplier Karpet'),
                        'description_lookup_id' => $lookup->id,
                        'attachment_path' => $paymentLink,
                        'amount' => $utangAmount,
                        'notes' => trim("Pembelian #{$transfer->transnumber}" . ($paymentNotes ? " — {$paymentNotes}" : '')),
                        'transaction_date' => $transactionDate->toDateString(),
                    ]);
                } else {
                    $methodName = match ($paymentStatus) {
                        'transfer' => 'Transfer',
                        'qris' => 'QRIS',
                        default => 'Cash',
                    };
                    $method = PaymentMethod::firstOrCreate(
                        ['name' => $methodName],
                        ['is_active' => true]
                    );

                    ProductTransferPayment::create([
                        'product_transfer_id' => $transfer->id,
                        'payment_method_id' => $method->id,
                        'amount' => $paidNow > 0 ? $paidNow : null,
                        'notes' => $paymentNotes ?: ($remainingUtang > 0 ? 'DP / Pembayaran awal pembelian supplier' : null),
                        'link' => $paymentLink,
                    ]);

                    if ($paidNow > 0) {
                        $expenseLookup = FinanceLookup::firstOrCreate([
                            'type' => 'expense',
                            'name' => 'Pembelian Barang Supplier',
                        ]);

                        $expensePrefix = $remainingUtang > 0 ? 'DP Beli dari Supplier: ' : 'Beli dari Supplier: ';

                        Expense::create([
                            'store_id' => $toStoreId,
                            'user_id' => $user?->id,
                            'product_transfer_id' => $transfer->id,
                            'description' => 'Pembelian Barang Supplier',
                            'description_lookup_id' => $expenseLookup->id,
                            'attachment_path' => $paymentLink,
                            'total' => $paidNow,
                            'is_personal' => false,
                            'notes' => trim(
                                $expensePrefix . ($supplierName ?: 'Supplier')
                                . " ({$methodName}) — #{$transfer->transnumber}"
                                . ($paymentNotes ? " — {$paymentNotes}" : '')
                            ),
                            'transaction_date' => $transactionDate->toDateString(),
                        ]);
                    }

                    if ($remainingUtang > 0) {
                        $lookup = FinanceLookup::firstOrCreate([
                            'type' => 'utang',
                            'name' => $supplierName ?: 'Supplier Karpet',
                        ]);

                        PendingPayment::create([
                            'store_id' => $toStoreId,
                            'user_id' => $user?->id,
                            'type' => 'utang',
                            'product_transfer_id' => $transfer->id,
                            'description' => 'Utang Supplier: ' . ($supplierName ?: 'Supplier Karpet'),
                            'description_lookup_id' => $lookup->id,
                            'attachment_path' => $paymentLink,
                            'amount' => $remainingUtang,
                            'notes' => trim(
                                "Sisa Pembelian #{$transfer->transnumber} (DP {$methodName} " . RupiahInput::format($paidNow) . ')'
                                . ($paymentNotes ? " — {$paymentNotes}" : '')
                            ),
                            'transaction_date' => $transactionDate->toDateString(),
                        ]);
                    }
                }

                if ($transactionDate->lt(Carbon::today())) {
                    $fraudNotifier->notifyBackdatedTransaction(
                        'Pembelian Barang Supplier',
                        "#{$transfer->transnumber}",
                        $transactionDate->translatedFormat('d M Y'),
                        $user
                    );
                }

                return $transfer;
            });

            session()->forget([
                'supplier_purchase_draft',
                'supplier_purchase_target_row',
                'supplier_purchase_new_size_id',
                'supplier_purchase_new_product_name',
            ]);

            return $transfer;
        } catch (QueryException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            Notification::make()
                ->danger()
                ->title('Gagal mencatat pembelian')
                ->body($e->getMessage())
                ->send();

            $this->halt();
        }
    }
}
