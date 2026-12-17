<?php

namespace App\Filament\Resources\ExpenseResource\Pages;

use App\Filament\Resources\ExpenseResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\ExcelReportBuilder;
use App\Models\Store;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListExpenses extends ListRecords
{
    protected static ?string $title = 'Uang Keluar';

    protected static string $resource = ExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon('heroicon-o-plus-circle')
                ->label(' Catat Pengeluaran'),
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

                    foreach ($records as $expense) {
                        $amount = (float) $expense->total;
                        $sumTotal += $amount;

                        $rows[] = [
                            ($expense->transaction_date ?? $expense->created_at)?->format('d/m/Y') ?? '-',
                            $expense->store?->name ?? '-',
                            $expense->is_personal ? 'Pengeluaran Pribadi' : 'Pengeluaran Toko',
                            $expense->description ?: '-',
                            $expense->notes ?: '-',
                            $expense->user?->name ?? '-',
                            $amount,
                        ];
                    }

                    $spreadsheet = ExcelReportBuilder::build(
                        sheetTitle: 'Uang Keluar',
                        reportTitle: 'AL-BARKAT CARPETS — LAPORAN UANG KELUAR (PENGELUARAN)',
                        subtitle: sprintf(
                            'Dicetak: %s · Oleh: %s · Cabang: %s · Total Data: %d transaksi',
                            now()->translatedFormat('d M Y H:i'),
                            Auth::user()?->name ?? '-',
                            $branchLabel,
                            count($rows),
                        ),
                        headers: ['Tanggal', 'Cabang', 'Jenis', 'Deskripsi', 'Catatan', 'Dicatat Oleh', 'Nominal'],
                        rows: $rows,
                        options: [
                            'currencyColumns' => [6],
                            'totalsRow' => [
                                'TOTAL PENGELUARAN',
                                '',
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
                        'uang-keluar-'.now()->format('Y-m-d').'.xlsx',
                    );
                }),
        ];
    }
}
