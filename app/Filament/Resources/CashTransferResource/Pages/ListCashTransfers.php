<?php

namespace App\Filament\Resources\CashTransferResource\Pages;

use App\Filament\Resources\CashTransferResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\ExcelReportBuilder;
use App\Models\Store;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListCashTransfers extends ListRecords
{
    protected static ?string $title = 'Kirim Cash Cabang';

    protected static string $resource = CashTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon('heroicon-o-plus-circle')
                ->label(' Kirim Cash'),
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $records = $this->getFilteredTableQuery()
                        ->with(['fromStore', 'toStore', 'createdBy', 'confirmedBy'])
                        ->get();

                    $branchLabel = BranchScope::canViewAllStores()
                        ? 'Semua Cabang'
                        : (Store::find(BranchScope::effectiveStoreId())?->name ?? 'Cabang Terpilih');

                    $rows = [];
                    $sumConfirmed = 0.0;

                    foreach ($records as $ct) {
                        $amount = (float) $ct->amount;
                        if ($ct->status === 'confirmed') {
                            $sumConfirmed += $amount;
                        }

                        $rows[] = [
                            $ct->transfer_number,
                            ($ct->transaction_date ?? $ct->created_at)?->format('d/m/Y') ?? '-',
                            $ct->fromStore?->name ?? '-',
                            $ct->toStore?->name ?? '-',
                            $amount,
                            CashTransferResource::statusLabel($ct),
                            $ct->createdBy?->name ?? '-',
                            $ct->confirmedBy?->name ?? '-',
                            $ct->notes ?: '-',
                        ];
                    }

                    $spreadsheet = ExcelReportBuilder::build(
                        sheetTitle: 'Kirim Cash Cabang',
                        reportTitle: 'AL-BARKAT CARPETS — LAPORAN KIRIM CASH ANTAR CABANG & PUSAT',
                        subtitle: sprintf(
                            'Dicetak: %s · Oleh: %s · Cabang: %s · Total Data: %d transaksi',
                            now()->translatedFormat('d M Y H:i'),
                            Auth::user()?->name ?? '-',
                            $branchLabel,
                            count($rows),
                        ),
                        headers: ['No. Transfer', 'Tanggal', 'Dari Cabang', 'Ke Cabang / Pusat', 'Nominal', 'Status', 'Dikirim Oleh', 'Diterima Oleh', 'Catatan'],
                        rows: $rows,
                        options: [
                            'currencyColumns' => [4],
                            'totalsRow' => [
                                'TOTAL DITERIMA',
                                '',
                                '',
                                '',
                                $sumConfirmed,
                                '',
                                '',
                                '',
                                '',
                            ],
                        ],
                    );

                    return ExcelReportBuilder::download(
                        $spreadsheet,
                        'kirim-cash-cabang-'.now()->format('Y-m-d').'.xlsx',
                    );
                }),
        ];
    }

    public function getTabs(): array
    {
        $pendingCount = CashTransferResource::getEloquentQuery()
            ->where('status', 'pending')
            ->count();

        return [
            'semua' => Tab::make('Semua')
                ->icon('heroicon-o-squares-2x2'),
            'menunggu' => Tab::make('Menunggu Konfirmasi')
                ->icon('heroicon-o-clock')
                ->badge($pendingCount > 0 ? $pendingCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'pending')),
            'diterima' => Tab::make('Diterima')
                ->icon('heroicon-o-check-circle')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'confirmed')),
            'dibatalkan' => Tab::make('Dibatalkan')
                ->icon('heroicon-o-x-circle')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'cancelled')),
        ];
    }
}
