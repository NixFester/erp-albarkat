<?php

namespace App\Filament\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Filament\Support\SalesReportExcelBuilder;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Store;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class StatistikPenjualan extends Page
{
    protected static string | UnitEnum | null $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Statistik & Laporan';

    protected static ?string $title = 'Statistik & Laporan Penjualan';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.statistik-penjualan';

    public string $startDate = '';

    public string $endDate = '';

    public ?int $storeId = null;

    public string $metric = 'revenue';

    public ?string $selectedDetailType = null;

    public ?string $selectedDetailValue = null;

    public static function canAccess(): bool
    {
        return in_array(Auth::user()?->role, ['super_admin', 'admin_toko', 'admin_acc'], true);
    }

    public function mount(): void
    {
        $this->startDate = now()->startOfMonth()->toDateString();
        $this->endDate = now()->toDateString();
        $this->storeId = BranchScope::effectiveStoreId();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_sales_report')
                ->label('Export Sales Report (Excel)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(function () {
                    $effectiveStoreId = BranchScope::canViewAllStores()
                        ? ($this->storeId ?: null)
                        : BranchScope::effectiveStoreId();

                    $start = Carbon::parse($this->startDate ?: now()->startOfMonth()->toDateString())->startOfDay();
                    $end = Carbon::parse($this->endDate ?: now()->toDateString())->endOfDay();

                    $invoices = $this->baseInvoiceQuery($effectiveStoreId, $start, $end)
                        ->select('invoices.*')
                        ->with([
                            'items.product',
                            'items.productVariant',
                            'items.productVariantSize',
                            'payments.paymentMethod',
                            'fromStore',
                            'user',
                        ])
                        ->get();

                    $branchLabel = $effectiveStoreId
                        ? (Store::find($effectiveStoreId)?->name ?? 'Cabang Terpilih')
                        : 'Semua Cabang';

                    $periodLabel = $start->translatedFormat('d M Y') . ' – ' . $end->translatedFormat('d M Y');

                    $spreadsheet = SalesReportExcelBuilder::build(
                        invoices: $invoices,
                        branchLabel: $branchLabel,
                        periodLabel: $periodLabel,
                        createdBy: Auth::user()?->name ?? '-',
                        includeCostPrice: true,
                    );

                    return SalesReportExcelBuilder::download(
                        $spreadsheet,
                        'sales-report-detail-' . now()->format('Y-m-d') . '.xlsx',
                    );
                }),
        ];
    }

    public function updatedStartDate(): void
    {
        $this->clearDetail();
    }

    public function updatedEndDate(): void
    {
        $this->clearDetail();
    }

    public function updatedStoreId(): void
    {
        $this->clearDetail();
    }

    public function selectDetail(string $type, ?string $value = null): void
    {
        if ($this->selectedDetailType === $type && $this->selectedDetailValue === $value) {
            $this->clearDetail();

            return;
        }

        $this->selectedDetailType = $type;
        $this->selectedDetailValue = $value;
    }

    public function clearDetail(): void
    {
        $this->selectedDetailType = null;
        $this->selectedDetailValue = null;
    }

    private function baseInvoiceQuery(?int $effectiveStoreId, Carbon $start, Carbon $end): Builder
    {
        return Invoice::query()
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->where('invoices.is_cancelled', false)
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($sub) use ($effectiveStoreId) {
                    $sub->where('invoices.from_store_id', $effectiveStoreId)
                        ->orWhere('product_transfers.from_store_id', $effectiveStoreId);
                });
            })
            ->where(function ($q) use ($start, $end) {
                $startStr = $start->toDateString();
                $endStr = $end->toDateString();
                $q->where(function ($dateQ) use ($startStr, $endStr) {
                    $dateQ->whereDate('invoices.transaction_date', '>=', $startStr)
                        ->whereDate('invoices.transaction_date', '<=', $endStr);
                })
                    ->orWhere(function ($sub) use ($start, $end) {
                        $sub->whereNull('invoices.transaction_date')
                            ->whereBetween('invoices.created_at', [$start, $end]);
                    });
            });
    }

    /**
     * @return array<string, mixed>
     */
    public function getStatsData(): array
    {
        $effectiveStoreId = BranchScope::canViewAllStores()
            ? ($this->storeId ?: null)
            : BranchScope::effectiveStoreId();

        $start = Carbon::parse($this->startDate ?: now()->startOfMonth()->toDateString())->startOfDay();
        $end = Carbon::parse($this->endDate ?: now()->toDateString())->endOfDay();

        // Query 1: Invoices (separate from items/payments to prevent SQL fan-out)
        $invoices = $this->baseInvoiceQuery($effectiveStoreId, $start, $end)
            ->get([
                'invoices.id',
                'invoices.total_amount',
                'invoices.paid_amount',
                'invoices.payment_status',
                'invoices.transaction_date',
                'invoices.created_at',
            ]);

        $invoiceIds = $invoices->pluck('id')->all();

        $totalRevenue = (float) $invoices->sum('total_amount');
        $totalInvoices = $invoices->count();
        $averageOrderValue = $totalInvoices > 0 ? ($totalRevenue / $totalInvoices) : 0.0;

        // Query 2: Items (for qty + unit + cost_price commission classification without fan-out)
        $items = empty($invoiceIds)
            ? collect()
            : InvoiceItem::with('productVariantSize:id,cost_price')
                ->whereIn('invoice_id', $invoiceIds)
                ->get(['id', 'invoice_id', 'product_variant_size_id', 'qty', 'unit', 'cost_price']);
        $qtyByInvoice = $items->groupBy('invoice_id')->map(fn ($rows) => QtyFormatter::normalize((float) $rows->sum('qty')));
        $totalItemsSold = QtyFormatter::normalize((float) $items->sum('qty'));
        $itemsSoldSummary = QtyFormatter::summarizeUnits($items);

        $itemsByInvoice = $items->groupBy('invoice_id');
        foreach ($invoices as $inv) {
            $inv->setRelation('items', $itemsByInvoice->get($inv->id, collect()));
        }

        // Daily aggregation in PHP (100% SQLite + MySQL compatible)
        $daily = [];
        foreach ($invoices as $inv) {
            $dateKey = $inv->transaction_date
                ? Carbon::parse($inv->transaction_date)->toDateString()
                : Carbon::parse($inv->created_at)->toDateString();

            if (! isset($daily[$dateKey])) {
                $daily[$dateKey] = [
                    'date' => $dateKey,
                    'label' => Carbon::parse($dateKey)->translatedFormat('d M'),
                    'revenue' => 0.0,
                    'qty' => 0,
                    'invoices' => 0,
                ];
            }

            $daily[$dateKey]['revenue'] += (float) $inv->total_amount;
            $daily[$dateKey]['qty'] = QtyFormatter::normalize((float) $daily[$dateKey]['qty'] + (float) ($qtyByInvoice[$inv->id] ?? 0));
            $daily[$dateKey]['unit_rows'] = array_merge(
                $daily[$dateKey]['unit_rows'] ?? [],
                $inv->items->map(fn ($it) => ['qty' => (float) $it->qty, 'unit' => $it->unit])->all(),
            );
            $daily[$dateKey]['invoices'] += 1;
        }
        foreach ($daily as $dateKey => $dayRow) {
            $daily[$dateKey]['qty_summary'] = QtyFormatter::summarizeUnits($dayRow['unit_rows'] ?? []);
            unset($daily[$dateKey]['unit_rows']);
        }
        ksort($daily);

        // Status breakdown
        $statusBreakdown = [
            'paid' => ['label' => 'Lunas', 'count' => 0, 'total' => 0.0],
            'partial' => ['label' => 'Sebagian', 'count' => 0, 'total' => 0.0],
            'unpaid' => ['label' => 'Belum Bayar', 'count' => 0, 'total' => 0.0],
        ];
        foreach ($invoices as $inv) {
            $key = isset($statusBreakdown[$inv->payment_status]) ? $inv->payment_status : 'unpaid';
            $statusBreakdown[$key]['count']++;
            $statusBreakdown[$key]['total'] += (float) $inv->total_amount;
        }

        // Query 3: Payments by payment method
        $payments = empty($invoiceIds)
            ? collect()
            : InvoicePayment::with('paymentMethod')
                ->whereIn('invoice_id', $invoiceIds)
                ->get();

        $paymentsByInvoice = $payments->groupBy('invoice_id');
        foreach ($invoices as $inv) {
            $inv->setRelation('payments', $paymentsByInvoice->get($inv->id, collect()));
        }
        $commissionSummary = SalesReportExcelBuilder::summarize($invoices);

        $methodBreakdown = [];
        foreach ($payments as $pay) {
            $methodName = $pay->paymentMethod?->name ?? 'Lainnya';
            if (! isset($methodBreakdown[$methodName])) {
                $methodBreakdown[$methodName] = ['count' => 0, 'total' => 0.0];
            }
            $methodBreakdown[$methodName]['count']++;
            $methodBreakdown[$methodName]['total'] += (float) $pay->amount;
        }

        $maxChartVal = 1.0;
        foreach ($daily as $row) {
            $val = $this->metric === 'qty' ? (float) $row['qty'] : (float) $row['revenue'];
            if ($val > $maxChartVal) {
                $maxChartVal = $val;
            }
        }

        $commissionSummary = SalesReportExcelBuilder::summarize($invoices);

        return [
            'total_revenue' => $totalRevenue,
            'total_items_sold' => $totalItemsSold,
            'items_sold_summary' => $itemsSoldSummary,
            'total_invoices' => $totalInvoices,
            'average_order_value' => $averageOrderValue,
            'daily' => array_values($daily),
            'max_chart_val' => $maxChartVal,
            'status_breakdown' => $statusBreakdown,
            'method_breakdown' => $methodBreakdown,
            'commission_summary' => $commissionSummary,
            'stores' => Store::orderByDesc('is_main')->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSelectedDetailData(): ?array
    {
        if (! $this->selectedDetailType) {
            return null;
        }

        $effectiveStoreId = BranchScope::canViewAllStores()
            ? ($this->storeId ?: null)
            : BranchScope::effectiveStoreId();

        $start = Carbon::parse($this->startDate ?: now()->startOfMonth()->toDateString())->startOfDay();
        $end = Carbon::parse($this->endDate ?: now()->toDateString())->endOfDay();

        $invoicesQuery = $this->baseInvoiceQuery($effectiveStoreId, $start, $end)
            ->with(['fromStore'])
            ->select('invoices.*');

        $type = $this->selectedDetailType;
        $value = $this->selectedDetailValue;

        if ($type === 'items') {
            $invoiceIds = (clone $invoicesQuery)->pluck('invoices.id')->all();
            $items = empty($invoiceIds)
                ? collect()
                : InvoiceItem::query()
                    ->with(['invoice.fromStore', 'product', 'productVariant', 'productVariantSize'])
                    ->whereIn('invoice_id', $invoiceIds)
                    ->orderByDesc('id')
                    ->get();

            return [
                'mode' => 'items',
                'title' => 'Detail Karpet Terjual',
                'subtitle' => QtyFormatter::summarizeUnits($items) . ' terjual dari ' . count($invoiceIds) . ' invoice',
                'rows' => $items->map(function (InvoiceItem $item): array {
                    $inv = $item->invoice;

                    return [
                        'invoice_id' => $item->invoice_id,
                        'invoice_number' => $inv?->invoice_number ?? '-',
                        'invoice_url' => $item->invoice_id ? InvoiceResource::getUrl('view', ['record' => $item->invoice_id]) : null,
                        'date' => ($inv?->transaction_date ?? $inv?->created_at)?->format('d/m/Y') ?? '-',
                        'product' => $item->product?->name ?? '-',
                        'variant_size' => trim(($item->productVariant?->name ?? '-') . ' (' . ($item->productVariantSize?->size ?? '-') . ')'),
                        'qty' => QtyFormatter::normalize((float) $item->qty),
                        'unit' => QtyFormatter::normalizeUnit($item->unit),
                        'price' => (float) $item->price,
                        'subtotal' => (float) $item->subtotal,
                    ];
                })->all(),
                'total_qty' => QtyFormatter::normalize((float) $items->sum('qty')),
                'total_amount' => (float) $items->sum('subtotal'),
            ];
        }

        if ($type === 'method') {
            $invoiceIds = (clone $invoicesQuery)->pluck('invoices.id')->all();
            $payments = empty($invoiceIds)
                ? collect()
                : InvoicePayment::query()
                    ->with(['invoice.fromStore', 'paymentMethod'])
                    ->whereIn('invoice_id', $invoiceIds)
                    ->orderByDesc('id')
                    ->get()
                    ->filter(fn (InvoicePayment $p): bool => ($p->paymentMethod?->name ?? 'Lainnya') === $value);

            return [
                'mode' => 'payments',
                'title' => 'Detail Pembayaran Masuk: ' . ($value ?: 'Lainnya'),
                'subtitle' => $payments->count() . ' transaksi pembayaran diterima',
                'rows' => $payments->map(fn (InvoicePayment $p): array => [
                    'invoice_id' => $p->invoice_id,
                    'invoice_number' => $p->invoice?->invoice_number ?? '-',
                    'invoice_url' => $p->invoice_id ? InvoiceResource::getUrl('view', ['record' => $p->invoice_id]) : null,
                    'date' => $p->created_at?->format('d/m/Y H:i') ?? '-',
                    'customer' => $p->invoice?->customer_name ?: '-',
                    'store' => $p->invoice?->fromStore?->name ?? '-',
                    'is_stored' => (bool) $p->is_stored,
                    'amount' => (float) $p->amount,
                ])->values()->all(),
                'total_amount' => (float) $payments->sum('amount'),
            ];
        }

        // Invoice-based drill-downs: revenue, invoices, average, date, status
        $title = 'Detail Invoice Penjualan';
        if ($type === 'revenue') {
            $title = 'Detail Total Penjualan (Semua Invoice Aktif)';
            $invoicesQuery->orderByDesc('invoices.transaction_date')->orderByDesc('invoices.id');
        } elseif ($type === 'average') {
            $title = 'Detail Nominal Per Invoice (Urutan Tertinggi)';
            $invoicesQuery->orderByDesc('invoices.total_amount')->orderByDesc('invoices.id');
        } elseif ($type === 'date' && $value) {
            $title = 'Detail Penjualan Tanggal ' . Carbon::parse($value)->translatedFormat('d F Y');
            $invoicesQuery->where(function ($q) use ($value) {
                $q->whereDate('invoices.transaction_date', $value)
                    ->orWhere(fn ($sub) => $sub->whereNull('invoices.transaction_date')->whereDate('invoices.created_at', $value));
            })->orderByDesc('invoices.id');
        } elseif ($type === 'status' && $value) {
            $statusNames = ['paid' => 'Lunas', 'partial' => 'Sebagian', 'unpaid' => 'Belum Bayar'];
            $title = 'Detail Invoice Berstatus: ' . ($statusNames[$value] ?? $value);
            $invoicesQuery->where('invoices.payment_status', $value)->orderByDesc('invoices.id');
        } else {
            $title = 'Detail Daftar Invoice Periode Ini';
            $invoicesQuery->orderByDesc('invoices.id');
        }

        $invoices = $invoicesQuery->get();

        return [
            'mode' => 'invoices',
            'title' => $title,
            'subtitle' => $invoices->count() . ' invoice aktif ditemukan',
            'rows' => $invoices->map(fn (Invoice $inv): array => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'url' => InvoiceResource::getUrl('view', ['record' => $inv->id]),
                'date' => ($inv->transaction_date ?? $inv->created_at)?->format('d/m/Y') ?? '-',
                'customer' => $inv->customer_name ?: '-',
                'store' => $inv->fromStore?->name ?? '-',
                'status_label' => InvoiceResource::statusLabel($inv),
                'status' => $inv->payment_status,
                'total_amount' => (float) $inv->total_amount,
                'paid_amount' => (float) $inv->paid_amount,
                'balance_due' => max(0.0, (float) $inv->balance_due),
            ])->all(),
            'total_amount' => (float) $invoices->sum('total_amount'),
        ];
    }
}
