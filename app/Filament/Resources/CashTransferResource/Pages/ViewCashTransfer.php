<?php

namespace App\Filament\Resources\CashTransferResource\Pages;

use App\Filament\Resources\CashTransferResource;
use App\Models\CashTransfer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ViewCashTransfer extends ViewRecord
{
    protected static string $resource = CashTransferResource::class;

    protected static ?string $title = 'Detail Kirim Cash Cabang';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('konfirmasi_terima')
                ->label('Konfirmasi Cash Diterima')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => Gate::allows('confirm', $this->record))
                ->requiresConfirmation()
                ->modalHeading('Konfirmasi Cash Sudah Diterima?')
                ->modalDescription('Mutasi kas keluar pengirim dan kas masuk penerima akan otomatis tercatat di Laporan Buku Kas.')
                ->modalSubmitActionLabel('Ya, Cash Sudah Diterima')
                ->action(function (): void {
                    $confirmed = DB::transaction(function (): bool {
                        $transfer = CashTransfer::lockForUpdate()->findOrFail($this->record->id);
                        if ($transfer->status !== 'pending') {
                            return false;
                        }

                        $transfer->update([
                            'status' => 'confirmed',
                            'confirmed_by' => Auth::id(),
                            'confirmed_at' => now(),
                        ]);

                        return true;
                    });

                    $this->record->refresh();

                    if ($confirmed) {
                        Notification::make()
                            ->success()
                            ->title('Cash dikonfirmasi diterima & dicatat di Buku Kas')
                            ->send();
                    }
                }),

            Action::make('batalkan_kirim')
                ->label('Batalkan Kirim Cash')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => Gate::allows('cancel', $this->record))
                ->requiresConfirmation()
                ->modalHeading('Batalkan Kirim Cash Ini?')
                ->modalDescription('Pengiriman cash akan dibatalkan dan tidak tercatat di Laporan Buku Kas.')
                ->modalSubmitActionLabel('Ya, Batalkan')
                ->action(function (): void {
                    $cancelled = DB::transaction(function (): bool {
                        $transfer = CashTransfer::lockForUpdate()->findOrFail($this->record->id);
                        if ($transfer->status !== 'pending') {
                            return false;
                        }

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
                            ->title('Kirim cash dibatalkan')
                            ->send();
                    }
                }),
        ];
    }
}
