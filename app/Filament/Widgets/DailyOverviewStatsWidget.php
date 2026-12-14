<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\PiutangPage;
use App\Filament\Resources\ExpenseResource;
use App\Filament\Resources\InvoicePaymentResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Support\BranchScope;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PendingPayment;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;

class DailyOverviewStatsWidget extends Widget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.daily-overview-stats';

    public ?string $selectedMetric = null;

    public function selectMetric(string $metric): void
    {
        $this->selectedMetric = $this->selectedMetric === $metric ? null : $metric;
    }

    public function clearMetric(): void
    {
        $this->selectedMetric = null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOverviewData(): array
    {
        $effectiveStoreId = BranchScope::effectiveStoreId();
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $todayDate = now()->toDateString();

        // Penjualan Hari Ini (non-cancelled)
        $salesInvoices = Invoice::query()
            ->with(['fromStore'])
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->where('invoices.is_cancelled', false)
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($sub) use ($effectiveStoreId) {
                    $sub->where('invoices.from_store_id', $effectiveStoreId)
                        ->orWhere('product_transfers.from_store_id', $effectiveStoreId);
                });
            })
            ->where(function ($q) use ($todayDate, $todayStart, $todayEnd) {
                $q->whereDate('invoices.transaction_date', $todayDate)
                    ->orWhere(function ($sub) use ($todayStart, $todayEnd) {
                        $sub->whereNull('invoices.transaction_date')
                            ->whereBetween('invoices.created_at', [$todayStart, $todayEnd]);
                    });
            })
            ->orderByDesc('invoices.id')
            ->get(['invoices.*']);

        // Pengeluaran Hari Ini (hanya pengeluaran toko, tidak termasuk pengeluaran pribadi)
        $expensesList = Expense::query()
            ->with(['store'])
            ->where('is_personal', false)
            ->when($effectiveStoreId, fn ($q) => $q->where('store_id', $effectiveStoreId))
            ->where(function ($q) use ($todayDate, $todayStart, $todayEnd) {
                $q->whereDate('transaction_date', $todayDate)
                    ->orWhere(function ($sub) use ($todayStart, $todayEnd) {
                        $sub->whereNull('transaction_date')
                            ->whereBetween('created_at', [$todayStart, $todayEnd]);
                    });
            })
            ->orderByDesc('id')
            ->get();

        // Kas Tunai Belum Disetor
        $unbankedList = InvoicePayment::query()
            ->with(['invoice.fromStore', 'paymentMethod'])
            ->where('is_stored', false)
            ->whereHas('invoice', function ($q) use ($effectiveStoreId) {
                $q->where('is_cancelled', false)
                    ->when($effectiveStoreId, function ($sub) use ($effectiveStoreId) {
                        $sub->where(function ($inner) use ($effectiveStoreId) {
                            $inner->where('from_store_id', $effectiveStoreId)
                                ->orWhereHas('productTransfer', fn ($t) => $t->where('from_store_id', $effectiveStoreId));
                        });
                    });
            })
            ->orderByDesc('id')
            ->get();

        // Total Piutang Belum Lunas (invoice customer unpaid + manual piutang)
        $piutangInvoices = Invoice::query()
            ->with(['fromStore'])
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->where('invoices.is_cancelled', false)
            ->whereColumn('invoices.paid_amount', '<', 'invoices.total_amount')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($sub) use ($effectiveStoreId) {
                    $sub->where('invoices.from_store_id', $effectiveStoreId)
                        ->orWhere('product_transfers.from_store_id', $effectiveStoreId);
                });
            })
            ->orderByDesc('invoices.id')
            ->get(['invoices.*']);

        $manualPiutangList = PendingPayment::query()
            ->with(['store'])
            ->where('type', 'piutang')
            ->when($effectiveStoreId, fn ($q) => $q->where('store_id', $effectiveStoreId))
            ->orderByDesc('id')
            ->get();

        $salesToday = (float) $salesInvoices->sum('total_amount');
        $expensesToday = (float) $expensesList->sum('total');
        $unbankedCash = (float) $unbankedList->sum('amount');
        $invoicePiutangTotal = (float) $piutangInvoices->sum(fn ($inv) => max(0, (float) $inv->total_amount - (float) $inv->paid_amount));
        $manualPiutangTotal = (float) $manualPiutangList->sum('amount');
        $totalPiutang = $invoicePiutangTotal + $manualPiutangTotal;

        $detail = null;
        if ($this->selectedMetric === 'sales_today') {
            $detail = [
                'title' => 'Detail Penjualan Hari Ini',
                'subtitle' => $salesInvoices->count() . ' invoice aktif hari ini',
                'all_url' => InvoiceResource::getUrl(),
                'all_label' => 'Buka Daftar Invoice',
                'rows' => $salesInvoices->take(15)->map(fn (Invoice $inv): array => [
                    'title' => $inv->invoice_number,
                    'meta' => trim(($inv->customer_name ?: '-') . ' · ' . ($inv->fromStore?->name ?? '-')),
                    'badge' => InvoiceResource::statusLabel($inv),
                    'amount' => (float) $inv->total_amount,
                    'url' => InvoiceResource::getUrl('view', ['record' => $inv->id]),
                ])->all(),
            ];
        } elseif ($this->selectedMetric === 'expenses_today') {
            $detail = [
                'title' => 'Detail Pengeluaran Hari Ini',
                'subtitle' => $expensesList->count() . ' catatan pengeluaran hari ini',
                'all_url' => ExpenseResource::getUrl(),
                'all_label' => 'Buka Uang Keluar',
                'rows' => $expensesList->take(15)->map(fn (Expense $exp): array => [
                    'title' => $exp->description ?: 'Pengeluaran',
                    'meta' => trim(($exp->store?->name ?? '-') . ($exp->notes ? ' · ' . $exp->notes : '')),
                    'badge' => ($exp->transaction_date ?? $exp->created_at)?->format('d/m/Y') ?? '-',
                    'amount' => (float) $exp->total,
                    'url' => Gate::allows('update', $exp) ? ExpenseResource::getUrl('edit', ['record' => $exp->id]) : ExpenseResource::getUrl(),
                ])->all(),
            ];
        } elseif ($this->selectedMetric === 'unbanked_cash') {
            $detail = [
                'title' => 'Detail Kas Tunai Belum Disetor',
                'subtitle' => $unbankedList->count() . ' pembayaran menunggu setor bank',
                'all_url' => InvoicePaymentResource::getUrl(),
                'all_label' => 'Buka Uang Masuk',
                'rows' => $unbankedList->take(15)->map(fn (InvoicePayment $pay): array => [
                    'title' => $pay->invoice?->invoice_number ?? "Pembayaran #{$pay->id}",
                    'meta' => trim(($pay->invoice?->customer_name ?: '-') . ' · ' . ($pay->paymentMethod?->name ?? '-') . ' · ' . ($pay->invoice?->fromStore?->name ?? '-')),
                    'badge' => 'Belum Disetor',
                    'amount' => (float) $pay->amount,
                    'url' => InvoicePaymentResource::getUrl('view', ['record' => $pay->id]),
                ])->all(),
            ];
        } elseif ($this->selectedMetric === 'total_piutang') {
            $piutangRows = [];
            foreach ($piutangInvoices->take(10) as $inv) {
                $sisa = max(0.0, (float) $inv->total_amount - (float) $inv->paid_amount);
                $piutangRows[] = [
                    'title' => $inv->invoice_number,
                    'meta' => trim(($inv->customer_name ?: '-') . ' · ' . ($inv->fromStore?->name ?? '-')),
                    'badge' => 'Invoice Pelanggan',
                    'amount' => $sisa,
                    'url' => InvoiceResource::getUrl('view', ['record' => $inv->id]),
                ];
            }
            foreach ($manualPiutangList->take(10) as $mp) {
                $piutangRows[] = [
                    'title' => $mp->description ?: 'Piutang Manual',
                    'meta' => trim(($mp->store?->name ?? '-') . ($mp->notes ? ' · ' . $mp->notes : '')),
                    'badge' => 'Piutang Manual',
                    'amount' => (float) $mp->amount,
                    'url' => PiutangPage::getUrl(),
                ];
            }

            $detail = [
                'title' => 'Detail Piutang Belum Lunas',
                'subtitle' => $piutangInvoices->count() . ' invoice belum lunas & ' . $manualPiutangList->count() . ' piutang manual',
                'all_url' => PiutangPage::getUrl(),
                'all_label' => 'Buka Halaman Piutang',
                'rows' => $piutangRows,
            ];
        }

        return [
            'sales_today' => $salesToday,
            'expenses_today' => $expensesToday,
            'unbanked_cash' => $unbankedCash,
            'total_piutang' => $totalPiutang,
            'detail' => $detail,
        ];
    }
}
