<?php

namespace App\Filament\Resources\ProductTransferResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\ProductTransferResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Models\ProductTransfer;
use App\Models\ProductTransferItem;
use App\Models\ProductTransferPayment;
use App\Models\ProductVariantSize;
use App\Models\Store;
use App\Models\User;
use App\Services\DocumentNumberService;
use App\Services\FraudNotifier;
use App\Services\InventoryService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreateProductTransfer extends CreateRecord
{
    protected static string $resource = ProductTransferResource::class;

    protected static ?string $title = 'Catat Transfer / Barang Masuk';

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
        $mode = $user?->role === 'admin_toko' ? 'out_store' : ($data['mode'] ?? 'out_store');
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
            $transfer = DB::transaction(function () use ($data, $mode, $items, $user, $inventoryService, $numberService, $fraudNotifier): ProductTransfer {
                $transactionDate = Carbon::parse($data['transaction_date'] ?? now()->toDateString());
                $type = $mode === 'in_supplier' ? 'in' : 'out';

                $fromStoreId = null;
                $toStoreId = null;
                $destinationType = null;
                $status = 'completed';

                if ($mode === 'out_store') {
                    $fromStoreId = BranchScope::canViewAllStores($user)
                        ? (int) ($data['from_store_id'] ?? BranchScope::defaultStoreId($user))
                        : (int) BranchScope::defaultStoreId($user);
                    $toStoreId = (int) $data['to_store_id'];
                    $destinationType = 'store';
                    $status = 'pending';

                    if ($fromStoreId === $toStoreId) {
                        throw new RuntimeException('Cabang asal dan cabang tujuan tidak boleh sama.');
                    }

                    // 2-step confirmation: deduct origin stock now, destination stock added upon confirmation.
                    $inventoryService->dispatchOut($fromStoreId, $items);
                    $numberStoreId = $fromStoreId;
                } elseif ($mode === 'out_customer') {
                    $fromStoreId = BranchScope::canViewAllStores($user)
                        ? (int) ($data['from_store_id'] ?? BranchScope::defaultStoreId($user))
                        : (int) BranchScope::defaultStoreId($user);
                    $destinationType = 'customer';

                    $inventoryService->deduct($fromStoreId, $items);
                    $numberStoreId = $fromStoreId;
                } else {
                    $toStoreId = (int) ($data['to_store_id'] ?? BranchScope::defaultStoreId($user));
                    $inventoryService->transferIn($toStoreId, $items);
                    $numberStoreId = $toStoreId;
                }

                $transnumber = $numberService->generateTransferNumber($type, $numberStoreId, $transactionDate);

                $transfer = ProductTransfer::create([
                    'type' => $type,
                    'transnumber' => $transnumber,
                    'destination_type' => $destinationType,
                    'from_store_id' => $fromStoreId,
                    'to_store_id' => $toStoreId,
                    'user_id' => $user?->id,
                    'customer_name' => $mode === 'out_customer' ? ($data['customer_name'] ?? null) : null,
                    'customer_phone' => $mode === 'out_customer' ? ($data['customer_phone'] ?? null) : null,
                    'customer_address' => $mode === 'out_customer' ? ($data['customer_address'] ?? null) : null,
                    'supplier_name' => $mode === 'in_supplier' ? ($data['supplier_name'] ?? null) : null,
                    'transaction_date' => $transactionDate->toDateString(),
                    'status' => $status,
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

                if ($mode === 'in_supplier' && ! empty($data['payment_links'])) {
                    foreach ($data['payment_links'] as $linkRow) {
                        $paymentMethodId = filled($linkRow['payment_method_id'] ?? null)
                            ? (int) $linkRow['payment_method_id']
                            : null;
                        $rawAmount = filled($linkRow['amount'] ?? null)
                            ? InvoiceResource::parseRupiah($linkRow['amount'])
                            : null;
                        $amount = ($rawAmount !== null && $rawAmount > 0) ? $rawAmount : null;
                        $notes = trim((string) ($linkRow['notes'] ?? '')) ?: null;
                        $link = trim((string) ($linkRow['link'] ?? '')) ?: null;

                        if ($paymentMethodId === null && $amount === null && $notes === null && $link === null) {
                            continue;
                        }

                        ProductTransferPayment::create([
                            'product_transfer_id' => $transfer->id,
                            'payment_method_id' => $paymentMethodId,
                            'amount' => $amount,
                            'notes' => $notes,
                            'link' => $link,
                        ]);
                    }
                }

                if ($transactionDate->lt(Carbon::today())) {
                    $fraudNotifier->notifyBackdatedTransaction(
                        $type === 'in' ? 'Barang Masuk' : 'Transfer Keluar',
                        "#{$transfer->transnumber}",
                        $transactionDate->translatedFormat('d M Y'),
                        $user
                    );
                }

                return $transfer;
            });

            if ($transfer->status === 'pending' && $transfer->to_store_id) {
                $this->notifyDestinationUsers($transfer, $user);
            }

            return $transfer;
        } catch (RuntimeException $e) {
            Notification::make()
                ->danger()
                ->title('Gagal mencatat transfer')
                ->body($e->getMessage())
                ->send();

            $this->halt();
        }
    }

    private function notifyDestinationUsers(ProductTransfer $transfer, ?User $actor): void
    {
        $toStore = Store::find($transfer->to_store_id);
        $fromStore = Store::find($transfer->from_store_id);

        $recipients = User::where('is_active', true)
            ->where(function ($q) use ($transfer, $toStore) {
                $q->where('store_id', $transfer->to_store_id)
                    ->orWhere('role', 'super_admin');
                if ($toStore?->is_main) {
                    $q->orWhere('role', 'admin_gudang');
                }
            })
            ->when($actor?->id, fn ($q) => $q->where('id', '!=', $actor->id))
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::make()
            ->info()
            ->title("Transfer Barang Masuk #{$transfer->transnumber}")
            ->body(sprintf(
                '%s mengirim barang dari %s ke %s. Menunggu konfirmasi penerimaan.',
                $actor?->name ?? 'Sistem',
                $fromStore?->name ?? '-',
                $toStore?->name ?? '-',
            ))
            ->actions([
                Action::make('lihat_transfer')
                    ->label('Lihat & Konfirmasi')
                    ->url(ProductTransferResource::getUrl('view', ['record' => $transfer->id]))
                    ->markAsRead(),
            ])
            ->sendToDatabase($recipients);
    }
}
