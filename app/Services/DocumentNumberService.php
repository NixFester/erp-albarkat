<?php

namespace App\Services;

use App\Models\CashTransfer;
use App\Models\Invoice;
use App\Models\ProductTransfer;
use App\Models\Store;
use Carbon\Carbon;

class DocumentNumberService
{
    /**
     * Generate invoice number: YYYYMMDD + 4-digit sequence per store per day + STORE CODE.
     * Example: 202612060001PST
     */
    public function generateInvoiceNumber(?int $fromStoreId, ?Carbon $date = null): string
    {
        $date = $date ? $date->copy()->startOfDay() : Carbon::today();
        $datePart = $date->format('Ymd');
        $store = $fromStoreId ? Store::find($fromStoreId) : null;
        $code = $store && $store->code ? strtoupper($store->code) : 'NA';

        $seq = 1;
        $max = Invoice::query()
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->whereDate('invoices.created_at', $date)
            ->when($fromStoreId, function ($q) use ($fromStoreId) {
                $q->where(function ($sub) use ($fromStoreId) {
                    $sub->where('invoices.from_store_id', $fromStoreId)
                        ->orWhere('product_transfers.from_store_id', $fromStoreId);
                });
            })
            ->orderByDesc('invoices.id')
            ->value('invoices.invoice_number');

        if ($max && str_starts_with($max, $datePart)) {
            $tail = substr($max, 8);
            $digits = substr($tail, 0, 4);
            if (ctype_digit($digits)) {
                $seq = (int) $digits + 1;
            }
        } else {
            $pattern = $datePart . '____' . $code;
            $maxLike = Invoice::where('invoice_number', 'like', $pattern . '%')
                ->orderByDesc('id')
                ->value('invoice_number');

            if ($maxLike && str_starts_with($maxLike, $datePart)) {
                $tail = substr($maxLike, 8);
                $digits = substr($tail, 0, 4);
                if (ctype_digit($digits)) {
                    $seq = (int) $digits + 1;
                }
            }
        }

        $seqPart = str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        return $datePart . $seqPart . $code;
    }

    /**
     * Generate transfer number: TRF-{IN|OUT}-YYYYMMDD{4-digit}{STORECODE}.
     * Example: TRF-OUT-202612060001PST
     */
    public function generateTransferNumber(string $type, ?int $fromStoreId, ?Carbon $date = null): string
    {
        $date = $date ? $date->copy() : Carbon::today();
        $store = $fromStoreId ? Store::find($fromStoreId) : null;
        $storeCode = $store && $store->code ? strtoupper($store->code) : 'XX';
        $normalizedType = strtoupper($type);
        $datePrefix = $date->format('Ymd');
        $typePrefix = 'TRF-' . $normalizedType . '-' . $datePrefix;

        $lastTransfer = ProductTransfer::where('transnumber', 'like', $typePrefix . '%')
            ->orderBy('id', 'desc')
            ->first();

        $sequence = 1;
        if ($lastTransfer) {
            $pattern = '/^TRF-' . preg_quote($normalizedType, '/') . '-' . $datePrefix . '(\d{4})/';
            if (preg_match($pattern, $lastTransfer->transnumber, $matches)) {
                $sequence = intval($matches[1]) + 1;
            }
        }

        $sequenceFormatted = str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

        return $typePrefix . $sequenceFormatted . $storeCode;
    }

    /**
     * Generate cash transfer number: KAS-YYYYMMDD{4-digit}{STORECODE}.
     * Example: KAS-202612140001KMG
     */
    public function generateCashTransferNumber(?int $fromStoreId, ?Carbon $date = null): string
    {
        $date = $date ? $date->copy() : Carbon::today();
        $store = $fromStoreId ? Store::find($fromStoreId) : null;
        $storeCode = $store && $store->code ? strtoupper($store->code) : 'XX';
        $datePrefix = $date->format('Ymd');
        $prefix = 'KAS-' . $datePrefix;

        $lastTransfer = CashTransfer::withTrashed()
            ->where('transfer_number', 'like', $prefix . '%')
            ->orderBy('id', 'desc')
            ->first();

        $sequence = 1;
        if ($lastTransfer) {
            $pattern = '/^KAS-' . $datePrefix . '(\d{4})/';
            if (preg_match($pattern, $lastTransfer->transfer_number, $matches)) {
                $sequence = intval($matches[1]) + 1;
            }
        }

        $sequenceFormatted = str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

        return $prefix . $sequenceFormatted . $storeCode;
    }
}
