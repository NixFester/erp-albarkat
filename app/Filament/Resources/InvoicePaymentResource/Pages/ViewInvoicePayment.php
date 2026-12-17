<?php

namespace App\Filament\Resources\InvoicePaymentResource\Pages;

use App\Filament\Resources\InvoicePaymentResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Support\BranchScope;
use App\Models\InvoicePayment;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewInvoicePayment extends ViewRecord
{
    protected static string $resource = InvoicePaymentResource::class;

    protected static ?string $title = 'Detail Uang Masuk';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggle_stored')
                ->label(fn (): string => $this->record->is_stored ? 'Tandai Belum Disetor' : 'Tandai Sudah Disetor')
                ->icon(fn (): string => $this->record->is_stored ? 'heroicon-o-arrow-uturn-left' : 'heroicon-o-check-badge')
                ->color(fn (): string => $this->record->is_stored ? 'warning' : 'primary')
                ->visible(function (): bool {
                    if (! in_array(Auth::user()?->role, ['super_admin', 'admin_acc'], true)) {
                        return false;
                    }

                    /** @var InvoicePayment $record */
                    $record = $this->record;

                    return InvoicePaymentResource::isCashPayment($record);
                })
                ->requiresConfirmation()
                ->action(function (): void {
                    /** @var InvoicePayment $record */
                    $record = $this->record;
                    $newState = ! $record->is_stored;
                    $record->is_stored = $newState;
                    $record->stored_by = $newState ? Auth::id() : null;
                    $record->stored_at = $newState ? now() : null;
                    $record->save();
                    $this->record->refresh();

                    Notification::make()
                        ->success()
                        ->title($newState ? 'Kas ditandai sudah disetor' : 'Status setor dikembalikan ke belum disetor')
                        ->send();
                }),

            Action::make('lihat_bukti')
                ->label('Lihat Bukti Pembayaran')
                ->icon('heroicon-o-photo')
                ->color('gray')
                ->visible(fn (): bool => filled($this->record->attachment_path))
                ->url(fn (): ?string => BranchScope::attachmentUrl($this->record->attachment_path))
                ->openUrlInNewTab(),

            Action::make('lihat_invoice')
                ->label('Lihat Invoice')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->visible(fn (): bool => (bool) $this->record->invoice_id)
                ->url(fn (): string => InvoiceResource::getUrl('view', ['record' => $this->record->invoice_id])),
        ];
    }
}
