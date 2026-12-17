<?php

namespace App\Filament\Pages;

use App\Filament\Support\BranchScope;
use App\Filament\Support\ExcelReportBuilder;
use App\Filament\Support\RupiahInput;
use App\Models\CashTransfer;
use App\Models\Expense;
use App\Models\FinanceLookup;
use App\Models\InvoicePayment;
use App\Models\Store;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class LaporanKasBulanan extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Laporan Kas Bulanan';

    protected static ?string $title = 'Laporan Kas Bulanan (Neraca)';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.laporan-kas-bulanan';

    public string $startDate = '';

    public string $endDate = '';

    public int|string|null $storeId = '';

    public string $selectedFilter = 'all';

    public function updatedStoreId(): void
    {
        $this->selectedFilter = 'all';
    }

    public function selectFilter(string $filter): void
    {
        if ($filter === 'all') {
            $this->selectedFilter = 'all';

            return;
        }

        $this->selectedFilter = $this->selectedFilter === $filter ? 'all' : $filter;
    }

    public static function canAccess(): bool
    {
        return in_array(Auth::user()?->role, ['super_admin', 'admin_acc', 'admin_toko', 'admin_gudang'], true);
    }

    public function mount(): void
    {
        $this->startDate = now()->startOfMonth()->toDateString();
        $this->endDate = now()->toDateString();
        $this->storeId = BranchScope::effectiveStoreId() ?? '';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download_neraca_excel')
                ->label('Export Excel Neraca')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->action(function () {
                    $neraca = $this->getNeracaData();
                    $selectedStoreId = BranchScope::canViewAllStores()
                        ? (filled($this->storeId) ? (int) $this->storeId : null)
                        : BranchScope::effectiveStoreId();
                    $storeName = $selectedStoreId
                        ? (Store::find($selectedStoreId)?->name ?? 'Cabang Terpilih')
                        : 'Semua Cabang';

                    $rows = [
                        [
                            '-',
                            '-',
                            'SISA SALDO BULAN LALU',
                            'Saldo awal sebelum periode berjalan',
                            0.0,
                            0.0,
                            (float) $neraca['starting_balance'],
                        ],
                    ];

                    foreach ($neraca['rows'] as $row) {
                        $keterangan = ! empty($row['is_internal'])
                            ? 'Mutasi Internal '.RupiahInput::format($row['internal_amount']).' — '.($row['keterangan'] ?: '-')
                            : ($row['keterangan'] ?: '-');

                        $rows[] = [
                            $row['tanggal'],
                            $row['no_bukti'] ?: '-',
                            $row['deskripsi'],
                            $keterangan,
                            (float) $row['masuk'],
                            (float) $row['keluar'],
                            (float) $row['saldo'],
                        ];
                    }

                    $spreadsheet = ExcelReportBuilder::build(
                        sheetTitle: 'Neraca Kas',
                        reportTitle: 'AL-BARKAT CARPETS — LAPORAN KAS BULANAN (NERACA)',
                        subtitle: sprintf(
                            'Periode: %s s/d %s · Cabang: %s · Dicetak oleh: %s',
                            Carbon::parse($this->startDate ?: now()->startOfMonth()->toDateString())->locale('id')->translatedFormat('d M Y'),
                            Carbon::parse($this->endDate ?: now()->toDateString())->locale('id')->translatedFormat('d M Y'),
                            $storeName,
                            Auth::user()?->name ?? '-',
                        ),
                        headers: ['Tanggal', 'No. Bukti', 'Deskripsi', 'Keterangan', 'Uang Masuk', 'Pengeluaran', 'Saldo'],
                        rows: $rows,
                        options: [
                            'currencyColumns' => [4, 5, 6],
                            'totalsRow' => [
                                'TOTAL MUTASI & SALDO AKHIR',
                                '',
                                '',
                                '',
                                (float) $neraca['total_masuk'],
                                (float) $neraca['total_keluar'],
                                (float) $neraca['ending_balance'],
                            ],
                        ],
                    );

                    return ExcelReportBuilder::download(
                        $spreadsheet,
                        'neraca-kas-'.($this->startDate ?: now()->toDateString()).'-sd-'.($this->endDate ?: now()->toDateString()).'.xlsx',
                    );
                }),
            Action::make('download_neraca_csv')
                ->label('Unduh CSV Neraca')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->url(fn (): string => route('finance.export.neraca', [
                    'start_date' => $this->startDate ?: now()->startOfMonth()->toDateString(),
                    'end_date' => $this->endDate ?: now()->toDateString(),
                    'store_id' => BranchScope::canViewAllStores()
                        ? (filled($this->storeId) ? (int) $this->storeId : null)
                        : BranchScope::effectiveStoreId(),
                ]))
                ->openUrlInNewTab(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getNeracaData(): array
    {
        $effectiveStoreId = BranchScope::canViewAllStores()
            ? (filled($this->storeId) ? (int) $this->storeId : null)
            : BranchScope::effectiveStoreId();

        $startDate = $this->startDate ?: now()->startOfMonth()->toDateString();
        $endDate = $this->endDate ?: now()->toDateString();
        $startAt = Carbon::parse($startDate)->startOfDay();
        $endAt = Carbon::parse($endDate)->endOfDay();

        // Starting balance prior to startDate (excluding cancelled invoices)
        $priorIncome = InvoicePayment::join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->where('invoices.is_cancelled', false)
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($sub) use ($effectiveStoreId) {
                    $sub->where('product_transfers.from_store_id', $effectiveStoreId)
                        ->orWhere('invoices.from_store_id', $effectiveStoreId);
                });
            })
            ->where('invoice_payments.created_at', '<', $startAt)
            ->sum('invoice_payments.amount');

        $priorExpense = Expense::query()
            ->where('is_personal', false)
            ->when($effectiveStoreId, fn ($q) => $q->where('store_id', $effectiveStoreId))
            ->where('created_at', '<', $startAt)
            ->sum('total');

        if ($effectiveStoreId) {
            $priorCashIn = CashTransfer::query()
                ->where('status', 'confirmed')
                ->where('to_store_id', $effectiveStoreId)
                ->whereDate('transaction_date', '<', $startDate)
                ->sum('amount');

            $priorCashOut = CashTransfer::query()
                ->where('status', 'confirmed')
                ->where('from_store_id', $effectiveStoreId)
                ->whereDate('transaction_date', '<', $startDate)
                ->sum('amount');

            $priorIncome = (float) $priorIncome + (float) $priorCashIn;
            $priorExpense = (float) $priorExpense + (float) $priorCashOut;
        }

        $startingBalance = (float) $priorIncome - (float) $priorExpense;

        // Period income rows
        $incomes = InvoicePayment::query()
            ->with(['invoice', 'paymentMethod'])
            ->whereHas('invoice', function ($q) use ($effectiveStoreId) {
                $q->where('is_cancelled', false)
                    ->when($effectiveStoreId, function ($sub) use ($effectiveStoreId) {
                        $sub->where(function ($inner) use ($effectiveStoreId) {
                            $inner->where('from_store_id', $effectiveStoreId)
                                ->orWhereHas('productTransfer', fn ($t) => $t->where('from_store_id', $effectiveStoreId));
                        });
                    });
            })
            ->whereBetween('created_at', [$startAt, $endAt])
            ->get();

        // Period expense rows (hanya pengeluaran toko, tidak termasuk pengeluaran pribadi)
        $expenses = Expense::query()
            ->where('is_personal', false)
            ->when($effectiveStoreId, fn ($q) => $q->where('store_id', $effectiveStoreId))
            ->whereBetween('created_at', [$startAt, $endAt])
            ->get();

        $lookupNames = FinanceLookup::pluck('name', 'id');

        $entries = [];
        foreach ($incomes as $p) {
            $entries[] = [
                'timestamp' => $p->created_at?->timestamp ?? 0,
                'tanggal' => $p->created_at?->format('d/m/Y') ?? '-',
                'no_bukti' => $p->invoice?->invoice_number ?? '-',
                'deskripsi' => 'Pembayaran '.($p->invoice?->invoice_number ?? ''),
                'keterangan' => $p->invoice?->customer_name ?: ($p->notes ?: ($p->paymentMethod?->name ?? '')),
                'masuk' => (float) $p->amount,
                'keluar' => 0.0,
            ];
        }

        foreach ($expenses as $e) {
            $desc = ($e->description_lookup_id && isset($lookupNames[$e->description_lookup_id]))
                ? $lookupNames[$e->description_lookup_id]
                : $e->description;

            $entries[] = [
                'timestamp' => $e->created_at?->timestamp ?? 0,
                'tanggal' => $e->created_at?->format('d/m/Y') ?? '-',
                'no_bukti' => '',
                'deskripsi' => $desc ?: 'Pengeluaran',
                'keterangan' => $e->notes ?: '-',
                'masuk' => 0.0,
                'keluar' => (float) $e->total,
            ];
        }

        if ($effectiveStoreId) {
            $cashInTransfers = CashTransfer::query()
                ->with(['fromStore'])
                ->where('status', 'confirmed')
                ->where('to_store_id', $effectiveStoreId)
                ->whereDate('transaction_date', '>=', $startDate)
                ->whereDate('transaction_date', '<=', $endDate)
                ->get();

            foreach ($cashInTransfers as $ct) {
                $txDate = $ct->transaction_date ?? $ct->created_at;
                $entries[] = [
                    'timestamp' => $txDate?->copy()->startOfDay()->timestamp ?? ($ct->created_at?->timestamp ?? 0),
                    'tanggal' => $txDate?->format('d/m/Y') ?? '-',
                    'no_bukti' => $ct->transfer_number,
                    'deskripsi' => 'Terima Cash dari '.($ct->fromStore?->name ?? '-'),
                    'keterangan' => $ct->notes ?: 'Kirim Cash Antar Cabang',
                    'masuk' => (float) $ct->amount,
                    'keluar' => 0.0,
                ];
            }

            $cashOutTransfers = CashTransfer::query()
                ->with(['toStore'])
                ->where('status', 'confirmed')
                ->where('from_store_id', $effectiveStoreId)
                ->whereDate('transaction_date', '>=', $startDate)
                ->whereDate('transaction_date', '<=', $endDate)
                ->get();

            foreach ($cashOutTransfers as $ct) {
                $txDate = $ct->transaction_date ?? $ct->created_at;
                $entries[] = [
                    'timestamp' => $txDate?->copy()->startOfDay()->timestamp ?? ($ct->created_at?->timestamp ?? 0),
                    'tanggal' => $txDate?->format('d/m/Y') ?? '-',
                    'no_bukti' => $ct->transfer_number,
                    'deskripsi' => 'Kirim Cash ke '.($ct->toStore?->name ?? '-'),
                    'keterangan' => $ct->notes ?: 'Kirim Cash Antar Cabang',
                    'masuk' => 0.0,
                    'keluar' => (float) $ct->amount,
                ];
            }
        } else {
            $internalCashTransfers = CashTransfer::query()
                ->with(['fromStore', 'toStore'])
                ->where('status', 'confirmed')
                ->whereDate('transaction_date', '>=', $startDate)
                ->whereDate('transaction_date', '<=', $endDate)
                ->get();

            foreach ($internalCashTransfers as $ct) {
                $txDate = $ct->transaction_date ?? $ct->created_at;
                $entries[] = [
                    'timestamp' => $txDate?->copy()->startOfDay()->timestamp ?? ($ct->created_at?->timestamp ?? 0),
                    'tanggal' => $txDate?->format('d/m/Y') ?? '-',
                    'no_bukti' => $ct->transfer_number,
                    'deskripsi' => 'Mutasi Cash Internal: '.($ct->fromStore?->name ?? '-').' → '.($ct->toStore?->name ?? '-'),
                    'keterangan' => trim(($ct->notes ? $ct->notes.' · ' : '').'Pilih cabang tertentu untuk melihat posisi Masuk/Keluar per cabang'),
                    'masuk' => 0.0,
                    'keluar' => 0.0,
                    'is_internal' => true,
                    'internal_amount' => (float) $ct->amount,
                ];
            }
        }

        usort($entries, fn (array $a, array $b): int => $a['timestamp'] <=> $b['timestamp']);

        $running = $startingBalance;
        $totalMasuk = 0.0;
        $totalKeluar = 0.0;
        foreach ($entries as &$row) {
            $running += $row['masuk'] - $row['keluar'];
            $row['saldo'] = $running;
            $totalMasuk += $row['masuk'];
            $totalKeluar += $row['keluar'];
        }
        unset($row);

        return [
            'prior_income' => (float) $priorIncome,
            'prior_expense' => (float) $priorExpense,
            'starting_balance' => $startingBalance,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
            'ending_balance' => $running,
            'rows' => $entries,
            'stores' => Store::orderByDesc('is_main')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
