<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Support\RupiahInput;
use App\Models\InvoicePayment;
use App\Models\PaymentMethod;
use App\Services\FraudNotifier;
use App\Services\InventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Js;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected static ?string $title = 'Detail Invoice';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tambah_pembayaran')
                ->label('Tambah Pembayaran')
                ->icon('heroicon-o-banknotes')
                ->color('primary')
                ->visible(fn (): bool => ! $this->record->is_cancelled
                    && (float) $this->record->balance_due > 0
                    && Gate::allows('addPayment', $this->record))
                ->form([
                    Select::make('payment_method_id')
                        ->label('Metode Pembayaran')
                        ->options(fn () => PaymentMethod::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            if (! PaymentMethod::isNonCashId($state)) {
                                $set('attachment_path', null);
                            }
                        }),
                    RupiahInput::make('amount', 'Jumlah Pembayaran')
                        ->default(fn () => max(0, (float) $this->record->balance_due))
                        ->required(),
                    TextInput::make('reference_number')
                        ->label('Nomor Referensi (Opsional)')
                        ->maxLength(255),
                    TextInput::make('notes')
                        ->label('Catatan')
                        ->maxLength(255),
                    FileUpload::make('attachment_path')
                        ->label('Foto Bukti Pembayaran (Opsional)')
                        ->helperText('Unggah foto bukti transfer / QRIS / kartu (opsional, bisa dikosongkan).')
                        ->disk('public')
                        ->visibility('public')
                        ->directory('finance/invoice-payments')
                        ->image()
                        ->maxSize(4096)
                        ->visible(fn (Get $get): bool => PaymentMethod::isNonCashId($get('payment_method_id'))),
                ])
                ->action(function (array $data): void {
                    $amount = InvoiceResource::parseRupiah($data['amount'] ?? 0);
                    $remaining = max(0, (float) $this->record->balance_due);

                    if ($amount <= 0) {
                        Notification::make()
                            ->danger()
                            ->title('Jumlah pembayaran harus lebih dari Rp 0')
                            ->send();

                        return;
                    }

                    if ($amount > $remaining) {
                        Notification::make()
                            ->danger()
                            ->title('Pembayaran melebihi sisa tagihan')
                            ->body('Sisa tagihan saat ini: '.RupiahInput::format($remaining))
                            ->send();

                        return;
                    }

                    $paymentMethodId = (int) $data['payment_method_id'];
                    $attachmentPath = PaymentMethod::isNonCashId($paymentMethodId)
                        ? InvoiceResource::normalizeUploadedPath($data['attachment_path'] ?? null)
                        : null;

                    DB::transaction(function () use ($data, $amount, $paymentMethodId, $attachmentPath): void {
                        InvoicePayment::create([
                            'invoice_id' => $this->record->id,
                            'payment_method_id' => $paymentMethodId,
                            'amount' => $amount,
                            'reference_number' => $data['reference_number'] ?? null,
                            'notes' => $data['notes'] ?? null,
                            'attachment_path' => $attachmentPath,
                            'user_id' => Auth::id(),
                        ]);

                        $this->record->paid_amount = (float) $this->record->paid_amount + $amount;
                        $this->record->updatePaymentStatus();
                    });

                    $this->record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Pembayaran berhasil dicatat')
                        ->send();
                }),

            Action::make('cetak_invoice')
                ->label('Cetak Invoice')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->alpineClickHandler(fn (): string => sprintf(
                    'window.albarkatPrintOrFallback(%s, %s, %s)',
                    Js::from(URL::temporarySignedRoute('sales.print', now()->addDays(365), ['id' => $this->record->id])),
                    Js::from(URL::temporarySignedRoute('sales.pdf', now()->addDays(365), ['id' => $this->record->id, 'inline' => 1])),
                    Js::from('Invoice #'.$this->record->invoice_number),
                )),

            Action::make('download_pdf')
                ->label('Unduh PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->url(fn (): string => URL::temporarySignedRoute('sales.pdf', now()->addDays(365), ['id' => $this->record->id]))
                ->openUrlInNewTab(),

            Action::make('kirim_whatsapp')
                ->label('Kirim WhatsApp')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('success')
                ->visible(fn (): bool => filled($this->record->customer_phone))
                ->url(function (): string {
                    $phone = preg_replace('/[^0-9]/', '', (string) $this->record->customer_phone);
                    if (str_starts_with($phone, '0')) {
                        $phone = '62'.substr($phone, 1);
                    }
                    $printUrl = URL::temporarySignedRoute('sales.print', now()->addDays(365), ['id' => $this->record->id]);
                    $pdfUrl = URL::temporarySignedRoute('sales.pdf', now()->addDays(365), ['id' => $this->record->id]);
                    $message = sprintf(
                        "Halo %s,\nBerikut rincian Invoice #%s sebesar %s.\nLihat & cetak invoice: %s\nDownload PDF: %s\nTerima kasih - Al-Barkat Carpets.",
                        $this->record->customer_name ?: 'Pelanggan',
                        $this->record->invoice_number,
                        RupiahInput::format($this->record->total_amount),
                        $printUrl,
                        $pdfUrl,
                    );

                    return 'https://wa.me/'.$phone.'?text='.urlencode($message);
                })
                ->openUrlInNewTab(),

            Action::make('batalkan_invoice')
                ->label('Batalkan Invoice')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => ! $this->record->is_cancelled && Gate::allows('cancel', $this->record))
                ->requiresConfirmation()
                ->modalHeading('Batalkan Invoice Ini?')
                ->modalDescription('Stok barang akan dikembalikan ke cabang dan invoice ini tidak dapat digunakan lagi.')
                ->modalSubmitActionLabel('Ya, Batalkan Invoice')
                ->action(function (): void {
                    $storeId = $this->record->from_store_id ?? $this->record->productTransfer?->from_store_id;

                    DB::transaction(function () use ($storeId): void {
                        if ($storeId) {
                            app(InventoryService::class)->restoreItems((int) $storeId, $this->record->items);
                        }

                        $this->record->update([
                            'is_cancelled' => true,
                            'cancelled_at' => now(),
                            'cancelled_by' => Auth::id(),
                        ]);
                    });

                    $this->record->loadMissing('fromStore');
                    app(FraudNotifier::class)->notifyInvoiceCancelled($this->record, Auth::user());

                    Notification::make()
                        ->success()
                        ->title('Invoice berhasil dibatalkan')
                        ->body('Stok karpet telah dikembalikan ke cabang.')
                        ->send();
                }),
        ];
    }
}
