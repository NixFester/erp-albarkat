<?php

namespace App\Filament\Resources\PendingPaymentResource\Pages;

use App\Filament\Resources\PendingPaymentResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\ExcelReportBuilder;
use App\Models\Store;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListPendingPayments extends ListRecords
{
    protected static ?string $title = 'Utang';

    protected static string $resource = PendingPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon('heroicon-o-plus-circle')
                ->label(' Catat Utang'),
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $records = $this->getFilteredTableQuery()
                        ->with(['store', 'user'])
                        ->get();

                    $branchLabel = BranchScope::canViewAllStores()
                        ? 'Semua Cabang'
                        : (Store::find(BranchScope::effectiveStoreId())?->name ?? 'Cabang Terpilih');

                    $rows = [];
                    $sumTotal = 0.0;

                    foreach ($records as $pending) {
                        $amount = (float) $pending->amount;
                        $sumTotal += $amount;

                        $rows[] = [
                            ($pending->transaction_date ?? $pending->created_at)?->format('d/m/Y') ?? '-',
                            $pending->store?->name ?? '-',
                            $pending->description ?: '-',
                            $pending->notes ?: '-',
                            $pending->user?->name ?? '-',
                            $amount,
                        ];
                    }

                    $spreadsheet = ExcelReportBuilder::build(
                        sheetTitle: 'Daftar Utang Supplier',
                        reportTitle: 'AL-BARKAT CARPETS — DATA HUTANG SUPPLIER',
                        subtitle: sprintf(
                            'Dicetak: %s · Oleh: %s · Cabang: %s · Total Data: %d transaksi',
                            now()->translatedFormat('d M Y H:i'),
                            Auth::user()?->name ?? '-',
                            $branchLabel,
                            count($rows),
                        ),
                        headers: ['Tanggal', 'Cabang', 'Supplier / Deskripsi Utang', 'Catatan', 'Dicatat Oleh', 'Nominal Utang'],
                        rows: $rows,
                        options: [
                            'currencyColumns' => [5],
                            'totalsRow' => [
                                'TOTAL HUTANG SUPPLIER',
                                '',
                                '',
                                '',
                                '',
                                $sumTotal,
                            ],
                        ],
                    );

                    return ExcelReportBuilder::download(
                        $spreadsheet,
                        'daftar-utang-supplier-'.now()->format('Y-m-d').'.xlsx',
                    );
                }),
        ];
    }
}
