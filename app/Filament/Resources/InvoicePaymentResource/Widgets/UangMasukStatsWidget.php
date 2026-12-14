<?php

namespace App\Filament\Resources\InvoicePaymentResource\Widgets;

use App\Filament\Resources\CashTransferResource;
use App\Filament\Resources\InvoicePaymentResource;
use App\Filament\Support\BranchScope;
use App\Models\CashTransfer;
use App\Models\InvoicePayment;
use Filament\Widgets\Widget;

class UangMasukStatsWidget extends Widget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.uang-masuk-stats';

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
    public function getStatsData(): array
    {
        $effectiveStoreId = BranchScope::effectiveStoreId();

        $payments = InvoicePayment::query()
            ->with(['paymentMethod', 'invoice.fromStore'])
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

        $cashTransfersIn = CashTransfer::query()
            ->with(['fromStore', 'toStore', 'confirmedBy'])
            ->where('status', 'confirmed')
            ->when($effectiveStoreId, fn ($q) => $q->where('to_store_id', $effectiveStoreId))
            ->orderByDesc('id')
            ->get();

        $totalCash = 0.0;
        $totalNonCash = 0.0;
        $unbankedCash = 0.0;
        $bankedCash = 0.0;
        $totalCashTransfersIn = (float) $cashTransfersIn->sum('amount');

        $cashPayments = collect();
        $nonCashPayments = collect();
        $unbankedPayments = collect();
        $bankedPayments = collect();

        foreach ($payments as $p) {
            $amount = (float) $p->amount;
            if (InvoicePaymentResource::isCashPayment($p)) {
                $totalCash += $amount;
                $cashPayments->push($p);
                if ($p->is_stored) {
                    $bankedCash += $amount;
                    $bankedPayments->push($p);
                } else {
                    $unbankedCash += $amount;
                    $unbankedPayments->push($p);
                }
            } else {
                $totalNonCash += $amount;
                $nonCashPayments->push($p);
            }
        }

        $detail = null;
        if ($this->selectedMetric === 'cash_transfers_in') {
            $detail = [
                'title' => 'Detail Terima Cash Cabang (Sudah Diterima)',
                'subtitle' => $cashTransfersIn->count() . ' kiriman cash antar cabang',
                'total' => $totalCashTransfersIn,
                'rows' => $cashTransfersIn->take(20)->map(fn (CashTransfer $ct): array => [
                    'id' => $ct->id,
                    'url' => CashTransferResource::getUrl('view', ['record' => $ct->id]),
                    'date' => ($ct->transaction_date ?? $ct->created_at)?->format('d/m/Y') ?? '-',
                    'invoice_number' => $ct->transfer_number,
                    'customer' => 'Dari ' . ($ct->fromStore?->name ?? '-') . ' → ' . ($ct->toStore?->name ?? '-'),
                    'store' => $ct->confirmedBy?->name ? 'Diterima: ' . $ct->confirmedBy->name : 'Diterima',
                    'method' => 'Kirim Cash',
                    'is_stored' => true,
                    'status_label' => 'Diterima',
                    'amount' => (float) $ct->amount,
                ])->values()->all(),
            ];
        } elseif ($this->selectedMetric !== null) {
            [$title, $list] = match ($this->selectedMetric) {
                'total_cash' => ['Detail Semua Pembayaran Tunai', $cashPayments],
                'total_non_cash' => ['Detail Pembayaran Non-Tunai (Transfer/QRIS)', $nonCashPayments],
                'unbanked_cash' => ['Detail Kas Tunai Belum Disetor', $unbankedPayments],
                'banked_cash' => ['Detail Kas Tunai Sudah Disetor', $bankedPayments],
                default => ['Detail Uang Masuk', collect()],
            };

            $detail = [
                'title' => $title,
                'subtitle' => $list->count() . ' transaksi pembayaran',
                'total' => (float) $list->sum('amount'),
                'rows' => $list->take(20)->map(fn (InvoicePayment $p): array => [
                    'id' => $p->id,
                    'url' => InvoicePaymentResource::getUrl('view', ['record' => $p->id]),
                    'date' => $p->created_at?->format('d/m/Y H:i') ?? '-',
                    'invoice_number' => $p->invoice?->invoice_number ?? '-',
                    'customer' => $p->invoice?->customer_name ?: '-',
                    'store' => $p->invoice?->fromStore?->name ?? '-',
                    'method' => $p->paymentMethod?->name ?? '-',
                    'is_stored' => (bool) $p->is_stored,
                    'status_label' => $p->is_stored ? 'Sudah Disetor' : 'Belum Disetor',
                    'amount' => (float) $p->amount,
                ])->values()->all(),
            ];
        }

        return [
            'total_cash' => $totalCash,
            'total_non_cash' => $totalNonCash,
            'unbanked_cash' => $unbankedCash,
            'banked_cash' => $bankedCash,
            'total_cash_transfers_in' => $totalCashTransfersIn,
            'cash_transfers_in_count' => $cashTransfersIn->count(),
            'detail' => $detail,
        ];
    }
}
