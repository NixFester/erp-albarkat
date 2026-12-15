<?php

namespace App\Filament\Resources\SupplierPurchaseResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\SupplierPurchaseResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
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
        foreach ($rawItems as $row) {
            $items[] = [
                'product_variant_size_id' => (int) $row['product_variant_size_id'],
                'qty' => QtyFormatter::normalize(QtyFormatter::parse($row['qty'] ?? 0)),
                'unit' => filled($row['unit'] ?? null) ? QtyFormatter::normalizeUnit((string) $row['unit']) : null,
            ];
        }

        $inventoryService = app(InventoryService::class);
        $numberService = app(DocumentNumberService::class);
        $fraudNotifier = app(FraudNotifier::class);

        try {
            return DB::transaction(function () use ($data, $items, $user, $inventoryService, $numberService, $fraudNotifier): ProductTransfer {
                $transactionDate = Carbon::parse($data['transaction_date'] ?? now()->toDateString());
                $toStoreId = BranchScope::canViewAllStores($user)
                    ? (int) ($data['to_store_id'] ?? BranchScope::defaultStoreId($user))
                    : (int) BranchScope::defaultStoreId($user);

                $supplierName = trim((string) ($data['supplier_name'] ?? ''));
                $paymentStatus = (string) ($data['payment_status'] ?? 'cash');
                $rawAmount = filled($data['payment_amount'] ?? null)
                    ? InvoiceResource::parseRupiah($data['payment_amount'])
                    : 0.0;
                $paymentAmount = round((float) $rawAmount, 2);
                $paymentNotes = trim((string) ($data['payment_notes'] ?? '')) ?: null;
                $rawPaymentLink = $data['payment_link'] ?? null;
                if (is_array($rawPaymentLink)) {
                    $rawPaymentLink = reset($rawPaymentLink) ?: null;
                }
                $paymentLink = trim((string) $rawPaymentLink) ?: null;

                if ($paymentStatus === 'unpaid' && $paymentAmount <= 0) {
                    throw new RuntimeException('Nominal utang wajib diisi lebih dari 0 jika status Belum Bayar.');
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
                    'payment_status' => $paymentStatus,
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
                    ]);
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
                        'amount' => $paymentAmount,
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
                        'amount' => $paymentAmount > 0 ? $paymentAmount : null,
                        'notes' => $paymentNotes,
                        'link' => $paymentLink,
                    ]);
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
