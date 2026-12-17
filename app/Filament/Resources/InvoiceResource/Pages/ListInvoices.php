<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\ExcelReportBuilder;
use App\Filament\Support\SalesReportExcelBuilder;
use App\Models\Store;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListInvoices extends ListRecords
{
    protected static ?string $title = 'Daftar Invoice';

    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon('heroicon-o-plus-circle')
                ->label('Buat Invoice Baru'),
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $records = $this->getFilteredTableQuery()
                        ->with(['fromStore'])
                        ->get();

                    $branchLabel = BranchScope::canViewAllStores()
                        ? 'Semua Cabang'
                        : (Store::find(BranchScope::effectiveStoreId())?->name ?? 'Cabang Terpilih');

                    $rows = [];
                    $sumTotal = 0.0;
                    $sumPaid = 0.0;
                    $sumRemaining = 0.0;

                    foreach ($records as $invoice) {
                        $total = (float) $invoice->total_amount;
                        $paid = (float) $invoice->paid_amount;
                        $remaining = max(0.0, (float) $invoice->balance_due);

                        if (! $invoice->is_cancelled) {
                            $sumTotal += $total;
                            $sumPaid += $paid;
                            $sumRemaining += $remaining;
                        }

                        $rows[] = [
                            $invoice->invoice_number,
                            ($invoice->transaction_date ?? $invoice->created_at)?->format('d/m/Y') ?? '-',
                            $invoice->customer_name ?: '-',
                            $invoice->customer_phone ?: '-',
                            $invoice->fromStore?->name ?? '-',
                            $total,
                            $paid,
                            $remaining,
                            InvoiceResource::statusLabel($invoice),
                        ];
                    }

                    $spreadsheet = ExcelReportBuilder::build(
                        sheetTitle: 'Daftar Invoice',
                        reportTitle: 'AL-BARKAT CARPETS — LAPORAN DAFTAR INVOICE PENJUALAN',
                        subtitle: sprintf(
                            'Dicetak: %s · Oleh: %s · Cabang: %s · Total Data: %d invoice aktif/terfilter',
                            now()->translatedFormat('d M Y H:i'),
                            Auth::user()?->name ?? '-',
                            $branchLabel,
                            count($rows),
                        ),
                        headers: [
                            'No. Invoice',
                            'Tanggal',
                            'Pelanggan',
                            'No. WhatsApp',
                            'Cabang',
                            'Total Tagihan',
                            'Sudah Dibayar',
                            'Sisa Tagihan',
                            'Status',
                        ],
                        rows: $rows,
                        options: [
                            'currencyColumns' => [5, 6, 7],
                            'statusColumn' => 8,
                            'totalsRow' => [
                                'TOTAL (NON-BATAL)',
                                '',
                                '',
                                '',
                                '',
                                $sumTotal,
                                $sumPaid,
                                $sumRemaining,
                                '',
                            ],
                        ],
                    );

                    return ExcelReportBuilder::download(
                        $spreadsheet,
                        'daftar-invoice-'.now()->format('Y-m-d').'.xlsx',
                    );
                }),
            Action::make('export_sales_report')
                ->label('Export Laporan Penjualan (5% / 10%)')
                ->icon('heroicon-o-document-chart-bar')
                ->color('success')
                ->action(function () {
                    $records = $this->getFilteredTableQuery()
                        ->where('is_cancelled', false)
                        ->with([
                            'items.product',
                            'items.productVariant',
                            'items.productVariantSize',
                            'payments.paymentMethod',
                            'fromStore',
                            'user',
                        ])
                        ->get();

                    $branchLabel = BranchScope::canViewAllStores()
                        ? 'Semua Cabang'
                        : (Store::find(BranchScope::effectiveStoreId())?->name ?? 'Cabang Terpilih');

                    $spreadsheet = SalesReportExcelBuilder::build(
                        invoices: $records,
                        branchLabel: $branchLabel,
                        periodLabel: now()->translatedFormat('F Y'),
                        createdBy: Auth::user()?->name ?? '-',
                        includeCostPrice: true,
                    );

                    return SalesReportExcelBuilder::download(
                        $spreadsheet,
                        'sales-report-detail-'.now()->format('Y-m-d').'.xlsx',
                    );
                }),
        ];
    }
}
