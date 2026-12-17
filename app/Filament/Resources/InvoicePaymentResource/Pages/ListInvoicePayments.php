<?php

namespace App\Filament\Resources\InvoicePaymentResource\Pages;

use App\Filament\Resources\CashTransferResource;
use App\Filament\Resources\InvoicePaymentResource;
use App\Filament\Resources\InvoicePaymentResource\Widgets\IncomingCashTransfersWidget;
use App\Filament\Resources\InvoicePaymentResource\Widgets\UangMasukStatsWidget;
use App\Models\CashTransfer;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListInvoicePayments extends ListRecords
{
    protected static ?string $title = 'Uang Masuk';

    protected static string $resource = InvoicePaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kirim_cash_cabang')
                ->label('Kirim Cash Cabang')
                ->icon('heroicon-o-arrows-right-left')
                ->color('primary')
                ->visible(fn (): bool => Gate::allows('viewAny', CashTransfer::class))
                ->url(fn (): string => CashTransferResource::getUrl()),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            UangMasukStatsWidget::class,
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            IncomingCashTransfersWidget::class,
        ];
    }
}
