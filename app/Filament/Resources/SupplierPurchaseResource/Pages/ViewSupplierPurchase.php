<?php

namespace App\Filament\Resources\SupplierPurchaseResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\PendingPaymentResource;
use App\Filament\Resources\SupplierPurchaseResource;
use App\Filament\Support\RupiahInput;
use App\Models\Expense;
use App\Models\FinanceLookup;
use App\Models\PaymentMethod;
use App\Models\ProductTransfer;
use App\Models\ProductTransferPayment;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ViewSupplierPurchase extends ViewRecord
{
    protected static string $resource = SupplierPurchaseResource::class;

    protected static ?string $title = 'Detail Beli dari Supplier';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('catat_pelunasan')
                ->label('Catat Pembayaran / Pelunasan Utang')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->payment_status === 'unpaid' && SupplierPurchaseResource::canEdit($this->record))
                ->form([
                    Radio::make('payment_status')
                        ->label('Pembayaran Melalui')
                        ->options([
                            'cash' => 'Cash',
                            'transfer' => 'Transfer',
                            'qris' => 'QRIS',
                        ])
                        ->default('transfer')
                        ->required()
                        ->columns(1),
                    RupiahInput::make('amount', 'Nominal Pembayaran')
                        ->default(fn () => (float) ($this->record->pendingPayment?->amount ?? 0))
                        ->helperText(fn (): string => 'Sisa utang saat ini: ' . RupiahInput::format($this->record->pendingPayment?->amount ?? 0) . '. Bisa bayar sebagian (cicilan) atau langsung lunas.')
                        ->required(),
                    TextInput::make('notes')
                        ->label('Catatan Pembayaran (Opsional)')
                        ->placeholder('Contoh: Cicilan tahap 1 / Pelunasan transfer BCA')
                        ->maxLength(500),
                    FileUpload::make('link')
                        ->label('Foto Bukti Pembayaran / Nota (Opsional)')
                        ->disk('public')
                        ->directory('transfers/payments')
                        ->image()
                        ->maxSize(4096),
                ])
                ->action(function (array $data): void {
                    $amount = round(InvoiceResource::parseRupiah($data['amount'] ?? 0), 2);
                    if ($amount <= 0) {
                        Notification::make()
                            ->danger()
                            ->title('Nominal pembayaran harus lebih dari 0')
                            ->send();

                        return;
                    }

                    $remaining = 0.0;
                    $isFullyPaid = true;

                    try {
                        DB::transaction(function () use ($data, $amount, &$remaining, &$isFullyPaid): void {
                            $transfer = ProductTransfer::with('pendingPayment')
                                ->lockForUpdate()
                                ->findOrFail($this->record->id);

                            $pendingAmount = round((float) ($transfer->pendingPayment?->amount ?? 0), 2);
                            if ($pendingAmount > 0 && $amount > $pendingAmount) {
                                throw new RuntimeException(
                                    'Nominal pembayaran (' . RupiahInput::format($amount) . ') melebihi sisa utang (' . RupiahInput::format($pendingAmount) . ').'
                                );
                            }

                            $remaining = $pendingAmount > 0 ? round(max(0.0, $pendingAmount - $amount), 2) : 0.0;
                            $isFullyPaid = $remaining <= 0.0;

                            $status = (string) ($data['payment_status'] ?? 'transfer');
                            $methodName = match ($status) {
                                'cash' => 'Cash',
                                'qris' => 'QRIS',
                                default => 'Transfer',
                            };
                            $method = PaymentMethod::firstOrCreate(
                                ['name' => $methodName],
                                ['is_active' => true]
                            );

                            $rawLink = $data['link'] ?? null;
                            if (is_array($rawLink)) {
                                $rawLink = reset($rawLink) ?: null;
                            }
                            $link = trim((string) $rawLink) ?: null;

                            $defaultNote = $isFullyPaid ? 'Pelunasan utang supplier' : 'Cicilan utang supplier';

                            ProductTransferPayment::create([
                                'product_transfer_id' => $transfer->id,
                                'payment_method_id' => $method->id,
                                'amount' => $amount,
                                'notes' => trim((string) ($data['notes'] ?? '')) ?: $defaultNote,
                                'link' => $link,
                            ]);

                            $expenseLookup = FinanceLookup::firstOrCreate([
                                'type' => 'expense',
                                'name' => 'Pembelian Barang Supplier',
                            ]);

                            $expensePrefix = $isFullyPaid ? 'Pelunasan Utang Supplier: ' : 'Cicilan Utang Supplier: ';

                            Expense::create([
                                'store_id' => $transfer->to_store_id,
                                'user_id' => Auth::id(),
                                'product_transfer_id' => $transfer->id,
                                'description' => 'Pembelian Barang Supplier',
                                'description_lookup_id' => $expenseLookup->id,
                                'attachment_path' => $link,
                                'total' => $amount,
                                'is_personal' => false,
                                'notes' => trim(
                                    $expensePrefix . ($transfer->supplier_name ?: 'Supplier')
                                    . " ({$methodName}) — #{$transfer->transnumber}"
                                    . (filled($data['notes'] ?? null) ? ' — ' . trim((string) $data['notes']) : '')
                                ),
                                'transaction_date' => now()->toDateString(),
                            ]);

                            if ($isFullyPaid) {
                                $transfer->update(['payment_status' => $status]);

                                if ($transfer->pendingPayment) {
                                    $pending = $transfer->pendingPayment;
                                    $pending->deleted_by = Auth::id();
                                    $pending->saveQuietly();
                                    $pending->delete();
                                }
                            } elseif ($transfer->pendingPayment) {
                                $transfer->pendingPayment->update([
                                    'amount' => $remaining,
                                ]);
                            }
                        });
                    } catch (RuntimeException $e) {
                        Notification::make()
                            ->danger()
                            ->title('Pembayaran gagal dicatat')
                            ->body($e->getMessage())
                            ->send();

                        return;
                    }

                    $this->record->refresh();

                    if ($isFullyPaid) {
                        Notification::make()
                            ->success()
                            ->title('Pelunasan dicatat ke Uang Keluar & utang dihapus dari Daftar Utang')
                            ->send();
                    } else {
                        Notification::make()
                            ->success()
                            ->title('Cicilan utang dicatat')
                            ->body('Pembayaran ' . RupiahInput::format($amount) . ' masuk ke Uang Keluar. Sisa utang: ' . RupiahInput::format($remaining) . '.')
                            ->send();
                    }
                }),

            Action::make('lihat_utang')
                ->label('Lihat di Menu Utang')
                ->icon('heroicon-o-exclamation-circle')
                ->color('warning')
                ->visible(fn (): bool => $this->record->payment_status === 'unpaid' && $this->record->pendingPayment !== null)
                ->url(fn (): string => PendingPaymentResource::getUrl()),

            EditAction::make()
                ->icon('heroicon-o-pencil-square')
                ->label('Edit Info & Pembayaran')
                ->visible(fn (): bool => SupplierPurchaseResource::canEdit($this->record)),

            DeleteAction::make()
                ->icon('heroicon-o-trash')
                ->label('Hapus Pembelian')
                ->visible(fn (): bool => SupplierPurchaseResource::canDelete($this->record))
                ->action(function (): void {
                    /** @var ProductTransfer $record */
                    $record = $this->record;
                    DB::transaction(function () use ($record): void {
                        $locked = ProductTransfer::with(['items', 'payments', 'pendingPayment', 'expenses'])
                            ->lockForUpdate()
                            ->findOrFail($record->id);

                        if ($locked->pendingPayment) {
                            $locked->pendingPayment->deleted_by = Auth::id();
                            $locked->pendingPayment->saveQuietly();
                            $locked->pendingPayment->delete();
                        }

                        foreach ($locked->expenses as $expense) {
                            $expense->deleted_by = Auth::id();
                            $expense->saveQuietly();
                            $expense->delete();
                        }

                        $locked->payments()->delete();
                        $locked->items()->delete();
                        $locked->deleted_by = Auth::id();
                        $locked->saveQuietly();
                        $locked->delete();
                    });

                    $this->redirect(SupplierPurchaseResource::getUrl());
                }),
        ];
    }
}
