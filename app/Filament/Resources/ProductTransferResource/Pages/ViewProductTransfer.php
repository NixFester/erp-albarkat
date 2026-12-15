<?php

namespace App\Filament\Resources\ProductTransferResource\Pages;

use App\Filament\Resources\ProductTransferResource;
use App\Models\ProductTransfer;
use App\Services\InventoryService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Js;

class ViewProductTransfer extends ViewRecord
{
    protected static string $resource = ProductTransferResource::class;

    protected static ?string $title = 'Detail Transfer Stok';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('konfirmasi_terima')
                ->label('Konfirmasi Barang Diterima')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => Gate::allows('confirm', $this->record))
                ->requiresConfirmation()
                ->modalHeading('Konfirmasi Barang Sudah Diterima?')
                ->modalDescription('Stok barang akan langsung ditambahkan ke gudang cabang tujuan.')
                ->modalSubmitActionLabel('Ya, Barang Sudah Diterima')
                ->action(function (): void {
                    $confirmed = DB::transaction(function (): bool {
                        $transfer = ProductTransfer::with('items')
                            ->lockForUpdate()
                            ->findOrFail($this->record->id);

                        if ($transfer->status !== 'pending' || ! $transfer->to_store_id) {
                            return false;
                        }

                        app(InventoryService::class)->restoreItems((int) $transfer->to_store_id, $transfer->items);

                        $transfer->update([
                            'status' => 'completed',
                            'confirmed_by' => Auth::id(),
                            'confirmed_at' => now(),
                        ]);

                        return true;
                    });

                    $this->record->refresh();

                    if ($confirmed) {
                        Notification::make()
                            ->success()
                            ->title('Barang diterima & stok tujuan ditambahkan')
                            ->send();
                    }
                }),

            Action::make('batalkan_pengiriman')
                ->label('Batalkan Pengiriman')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => Gate::allows('cancelTransfer', $this->record))
                ->requiresConfirmation()
                ->modalHeading('Batalkan Pengiriman Ini?')
                ->modalDescription('Stok karpet akan dikembalikan ke cabang asal dan pengiriman tidak dapat dikonfirmasi lagi.')
                ->modalSubmitActionLabel('Ya, Batalkan Pengiriman')
                ->action(function (): void {
                    $cancelled = DB::transaction(function (): bool {
                        $transfer = ProductTransfer::with('items')
                            ->lockForUpdate()
                            ->findOrFail($this->record->id);

                        if ($transfer->status !== 'pending' || ! $transfer->from_store_id) {
                            return false;
                        }

                        app(InventoryService::class)->restoreItems((int) $transfer->from_store_id, $transfer->items);

                        $transfer->update([
                            'status' => 'cancelled',
                            'cancelled_by' => Auth::id(),
                            'cancelled_at' => now(),
                        ]);

                        return true;
                    });

                    $this->record->refresh();

                    if ($cancelled) {
                        Notification::make()
                            ->success()
                            ->title('Pengiriman dibatalkan & stok cabang asal dikembalikan')
                            ->send();
                    }
                }),

            Action::make('cetak_surat_jalan')
                ->label('Cetak Surat Jalan')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->visible(fn (): bool => $this->record->type === 'out')
                ->alpineClickHandler(fn (): string => sprintf(
                    'window.albarkatPrintOrFallback(%s, %s, %s)',
                    Js::from(URL::temporarySignedRoute('gudang.surat-jalan.print', now()->addDays(365), ['id' => $this->record->id])),
                    Js::from(URL::temporarySignedRoute('gudang.surat-jalan.pdf', now()->addDays(365), ['id' => $this->record->id, 'inline' => 1])),
                    Js::from('Surat Jalan ' . ($this->record->transnumber ?: '#' . $this->record->id)),
                )),

            Action::make('download_pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->visible(fn (): bool => $this->record->type === 'out')
                ->url(fn (): string => URL::temporarySignedRoute('gudang.surat-jalan.pdf', now()->addDays(365), ['id' => $this->record->id]))
                ->openUrlInNewTab(),

            Action::make('share_pdf_whatsapp')
                ->label('Share PDF (WhatsApp)')
                ->icon('heroicon-o-share')
                ->color('success')
                ->visible(fn (): bool => $this->record->type === 'out')
                ->url(function (): string {
                    $pdfUrl = URL::temporarySignedRoute('gudang.surat-jalan.pdf', now()->addDays(365), ['id' => $this->record->id]);
                    $destination = $this->record->destination_type === 'store'
                        ? ($this->record->toStore?->name ?? 'Cabang Tujuan')
                        : ($this->record->customer_name ?: 'Pelanggan');
                    $message = sprintf(
                        "Surat Jalan #%s (%s → %s).\nDownload PDF Surat Jalan: %s\nAl-Barkat Carpets.",
                        $this->record->transnumber,
                        $this->record->fromStore?->name ?? '-',
                        $destination,
                        $pdfUrl,
                    );

                    $phone = preg_replace('/[^0-9]/', '', (string) ($this->record->customer_phone ?? ''));
                    if ($phone !== '') {
                        if (str_starts_with($phone, '0')) {
                            $phone = '62' . substr($phone, 1);
                        }

                        return 'https://wa.me/' . $phone . '?text=' . urlencode($message);
                    }

                    return 'https://wa.me/?text=' . urlencode($message);
                })
                ->openUrlInNewTab(),

            EditAction::make()
                ->icon('heroicon-o-pencil-square')
                ->label('Edit Info Masuk')
                ->visible(fn (): bool => $this->record->type === 'in' && Gate::allows('update', $this->record)),

            DeleteAction::make()
                ->icon('heroicon-o-trash')
                ->label('Hapus Transfer')
                ->visible(fn (): bool => Gate::allows('delete', $this->record))
                ->action(function (): void {
                    /** @var ProductTransfer $record */
                    $record = $this->record;
                    DB::transaction(function () use ($record): void {
                        $locked = ProductTransfer::with('items', 'invoice')
                            ->lockForUpdate()
                            ->findOrFail($record->id);

                        if ($locked->status === 'pending' && $locked->from_store_id) {
                            app(InventoryService::class)->restoreItems((int) $locked->from_store_id, $locked->items);
                        }

                        if ($locked->invoice) {
                            $locked->invoice->update(['product_transfer_id' => null]);
                        }
                        $locked->items()->delete();
                        $locked->deleted_by = Auth::id();
                        $locked->saveQuietly();
                        $locked->delete();
                    });

                    $this->redirect(ProductTransferResource::getUrl());
                }),
        ];
    }
}
