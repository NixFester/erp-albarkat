<?php

namespace App\Filament\Resources\SupplierPurchaseResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\PendingPaymentResource;
use App\Filament\Resources\SupplierPurchaseResource;
use App\Filament\Support\RupiahInput;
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

class ViewSupplierPurchase extends ViewRecord
{
    protected static string $resource = SupplierPurchaseResource::class;

    protected static ?string $title = 'Detail Beli dari Supplier';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('catat_pelunasan')
                ->label('Catat Pelunasan Utang')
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
                        ->required(),
                    TextInput::make('notes')
                        ->label('Catatan Pembayaran (Opsional)')
                        ->placeholder('Contoh: Pelunasan transfer BCA / QRIS')
                        ->maxLength(500),
                    FileUpload::make('link')
                        ->label('Foto Bukti Pembayaran / Nota (Opsional)')
                        ->disk('public')
                        ->directory('transfers/payments')
                        ->image()
                        ->maxSize(4096),
                ])
                ->action(function (array $data): void {
                    DB::transaction(function () use ($data): void {
                        $transfer = ProductTransfer::with('pendingPayment')
                            ->lockForUpdate()
                            ->findOrFail($this->record->id);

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

                        $amount = InvoiceResource::parseRupiah($data['amount'] ?? 0);

                        $rawLink = $data['link'] ?? null;
                        if (is_array($rawLink)) {
                            $rawLink = reset($rawLink) ?: null;
                        }
                        $link = trim((string) $rawLink) ?: null;

                        ProductTransferPayment::create([
                            'product_transfer_id' => $transfer->id,
                            'payment_method_id' => $method->id,
                            'amount' => $amount > 0 ? $amount : null,
                            'notes' => trim((string) ($data['notes'] ?? '')) ?: 'Pelunasan utang supplier',
                            'link' => $link,
                        ]);

                        $transfer->update(['payment_status' => $status]);

                        if ($transfer->pendingPayment) {
                            $pending = $transfer->pendingPayment;
                            $pending->deleted_by = Auth::id();
                            $pending->saveQuietly();
                            $pending->delete();
                        }
                    });

                    $this->record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Pelunasan dicatat & utang dihapus dari Daftar Utang')
                        ->send();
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
                        $locked = ProductTransfer::with(['items', 'payments', 'pendingPayment'])
                            ->lockForUpdate()
                            ->findOrFail($record->id);

                        if ($locked->pendingPayment) {
                            $locked->pendingPayment->deleted_by = Auth::id();
                            $locked->pendingPayment->saveQuietly();
                            $locked->pendingPayment->delete();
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
