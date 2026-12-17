<?php

namespace App\Filament\Support;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReportExcelBuilder
{
    public static function resolveUnitCost(InvoiceItem $item): float
    {
        foreach ([
            $item->cost_price,
            $item->productVariantSize?->cost_price,
            $item->productVariantSize?->price,
            $item->catalog_price,
        ] as $candidate) {
            if ($candidate !== null && (float) $candidate > 0) {
                return (float) $candidate;
            }
        }

        return 0.0;
    }

    /**
     * Classify an invoice into the 5% ("jual murah" / < 2x cost) or 10% ("jual mahal" / >= 2x cost) bucket.
     *
     * @return array{total_sales: float, total_cost: float, bucket: '5%'|'10%'}
     */
    public static function classifyInvoice(Invoice $invoice): array
    {
        $totalSales = round((float) $invoice->total_amount, 2);

        $totalCost = 0.0;
        foreach ($invoice->items as $item) {
            $unitCost = static::resolveUnitCost($item);
            $totalCost += (float) $item->qty * $unitCost;
        }
        $totalCost = round($totalCost, 2);

        $bucket = ($totalCost > 0 && ($totalSales + 1e-6) >= (2.0 * $totalCost)) ? '10%' : '5%';

        return [
            'total_sales' => $totalSales,
            'total_cost' => $totalCost,
            'bucket' => $bucket,
        ];
    }

    /**
     * Split an invoice's total sales across EDC, CASH, TRANSFER, QRIS, and remaining PIUTANG
     * so that edc + cash + transfer + qris + piutang === total_sales.
     *
     * @return array{edc: float, cash: float, transfer: float, qris: float, piutang: float}
     */
    public static function classifyPayments(Invoice $invoice): array
    {
        $totalSales = round(max(0.0, (float) $invoice->total_amount), 2);
        $buckets = [
            'edc' => 0.0,
            'cash' => 0.0,
            'transfer' => 0.0,
            'qris' => 0.0,
            'piutang' => 0.0,
        ];

        $remainingAllowance = $totalSales;

        foreach ($invoice->payments as $payment) {
            $amount = round(max(0.0, (float) $payment->amount), 2);
            if ($amount <= 0 || $remainingAllowance <= 0) {
                continue;
            }

            $allocated = min($amount, $remainingAllowance);
            $remainingAllowance = round($remainingAllowance - $allocated, 2);

            $methodName = mb_strtolower(trim((string) ($payment->paymentMethod?->name ?? '')));
            if (str_contains($methodName, 'qris')) {
                $buckets['qris'] += $allocated;
            } elseif (str_contains($methodName, 'cash') || str_contains($methodName, 'tunai')) {
                $buckets['cash'] += $allocated;
            } elseif (
                str_contains($methodName, 'debit')
                || str_contains($methodName, 'credit')
                || str_contains($methodName, 'kredit')
                || str_contains($methodName, 'edc')
                || str_contains($methodName, 'kartu')
            ) {
                $buckets['edc'] += $allocated;
            } else {
                $buckets['transfer'] += $allocated;
            }
        }

        // Fallback if paid_amount was recorded directly without payment rows
        $recordedPaid = round($buckets['edc'] + $buckets['cash'] + $buckets['transfer'] + $buckets['qris'], 2);
        if ($recordedPaid <= 0 && (float) $invoice->paid_amount > 0) {
            $fallbackPaid = min($totalSales, round((float) $invoice->paid_amount, 2));
            $buckets['cash'] += $fallbackPaid;
            $recordedPaid = $fallbackPaid;
        }

        $buckets['piutang'] = round(max(0.0, $totalSales - $recordedPaid), 2);

        foreach ($buckets as $k => $val) {
            $buckets[$k] = round($val, 2);
        }

        return $buckets;
    }

    /**
     * Summarize active (non-cancelled) invoices into 5%/10% commissions and payment method totals.
     *
     * @param  iterable<int, Invoice>  $invoices
     * @return array{
     *     total_5: float,
     *     total_10: float,
     *     grand_total: float,
     *     commission_5: float,
     *     commission_10: float,
     *     total_commission: float,
     *     count_5: int,
     *     count_10: int,
     *     total_edc: float,
     *     total_cash: float,
     *     total_transfer: float,
     *     total_qris: float,
     *     total_piutang: float,
     * }
     */
    public static function summarize(iterable $invoices): array
    {
        $total5 = 0.0;
        $total10 = 0.0;
        $count5 = 0;
        $count10 = 0;
        $totalEdc = 0.0;
        $totalCash = 0.0;
        $totalTransfer = 0.0;
        $totalQris = 0.0;
        $totalPiutang = 0.0;

        foreach ($invoices as $invoice) {
            if ($invoice->is_cancelled) {
                continue;
            }

            $classified = static::classifyInvoice($invoice);
            if ($classified['bucket'] === '10%') {
                $total10 += $classified['total_sales'];
                $count10++;
            } else {
                $total5 += $classified['total_sales'];
                $count5++;
            }

            $payBuckets = static::classifyPayments($invoice);
            $totalEdc += $payBuckets['edc'];
            $totalCash += $payBuckets['cash'];
            $totalTransfer += $payBuckets['transfer'];
            $totalQris += $payBuckets['qris'];
            $totalPiutang += $payBuckets['piutang'];
        }

        $total5 = round($total5, 2);
        $total10 = round($total10, 2);
        $grandTotal = round($total5 + $total10, 2);
        $commission5 = round($total5 * 0.05, 2);
        $commission10 = round($total10 * 0.10, 2);

        return [
            'total_5' => $total5,
            'total_10' => $total10,
            'grand_total' => $grandTotal,
            'commission_5' => $commission5,
            'commission_10' => $commission10,
            'total_commission' => round($commission5 + $commission10, 2),
            'count_5' => $count5,
            'count_10' => $count10,
            'total_edc' => round($totalEdc, 2),
            'total_cash' => round($totalCash, 2),
            'total_transfer' => round($totalTransfer, 2),
            'total_qris' => round($totalQris, 2),
            'total_piutang' => round($totalPiutang, 2),
        ];
    }

    /**
     * Build the full 18-column LAPORAN PENJUALAN RINCI workbook (A..R) matching the client's format.
     *
     * @param  iterable<int, Invoice>  $invoices
     */
    public static function build(
        iterable $invoices,
        string $branchLabel,
        string $periodLabel,
        string $createdBy,
        bool $includeCostPrice = true,
    ): Spreadsheet {
        $activeInvoices = collect($invoices)
            ->reject(fn (Invoice $inv): bool => (bool) $inv->is_cancelled)
            ->sortBy(function (Invoice $inv): string {
                $date = ($inv->transaction_date ?? $inv->created_at)?->format('Y-m-d') ?? '0000-00-00';

                return sprintf('%s-%010d', $date, (int) $inv->id);
            })
            ->values();

        $summary = static::summarize($activeInvoices);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Penjualan Rinci');
        $sheet->setShowGridlines(true);

        // Column index map (1-based): A..R when $includeCostPrice = true
        $colTanggal = 1; // A
        $colNoInv = 2; // B
        $colCustomer = 3; // C
        $colBarang = 4; // D
        $colQty = 5; // E
        $colSatuan = 6; // F
        $colHargaPokok = $includeCostPrice ? 7 : null; // G
        $colHargaSatuan = $includeCostPrice ? 8 : 7; // H
        $colSubTotal = $colHargaSatuan + 1; // I
        $colTotalSales = $colHargaSatuan + 2; // J
        $col5 = $colHargaSatuan + 3; // K
        $col10 = $colHargaSatuan + 4; // L
        $colGrand = $colHargaSatuan + 5; // M
        $colEdc = $colHargaSatuan + 6; // N
        $colCash = $colHargaSatuan + 7; // O
        $colTransfer = $colHargaSatuan + 8; // P
        $colQris = $colHargaSatuan + 9; // Q
        $colPiutang = $colHargaSatuan + 10; // R

        $lastColLetter = Coordinate::stringFromColumnIndex($colPiutang);
        $colHargaSatuanLetter = Coordinate::stringFromColumnIndex($colHargaSatuan);
        $colSubTotalLetter = Coordinate::stringFromColumnIndex($colSubTotal);
        $colTotalSalesLetter = Coordinate::stringFromColumnIndex($colTotalSales);
        $col5Letter = Coordinate::stringFromColumnIndex($col5);
        $col10Letter = Coordinate::stringFromColumnIndex($col10);
        $colGrandLetter = Coordinate::stringFromColumnIndex($colGrand);
        $colEdcLetter = Coordinate::stringFromColumnIndex($colEdc);
        $colPiutangLetter = Coordinate::stringFromColumnIndex($colPiutang);

        $rpDashFormat = '"Rp "#,##0;-"Rp "#,##0;"Rp " "-"';

        // Row 1: SALES REPORT DETAIL
        $sheet->mergeCells("A1:{$lastColLetter}1");
        $sheet->setCellValue('A1', 'LAPORAN PENJUALAN RINCI');
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getStyle("A1:{$lastColLetter}1")->applyFromArray([
            'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 14, 'underline' => true, 'color' => ['argb' => 'FF0E4A36']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Row 2: Branch & Period
        $sheet->mergeCells("A2:{$lastColLetter}2");
        $sheet->setCellValue('A2', mb_strtoupper($branchLabel).' | Periode: '.$periodLabel);
        $sheet->getRowDimension(2)->setRowHeight(20);
        $sheet->getStyle("A2:{$lastColLetter}2")->applyFromArray([
            'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 11, 'underline' => true, 'color' => ['argb' => 'FF0F241C']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Row 3: Created by
        $sheet->setCellValue('A3', 'Dibuat : '.$createdBy);
        $sheet->getRowDimension(3)->setRowHeight(18);
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['name' => 'Calibri', 'size' => 10, 'color' => ['argb' => 'FF0F241C']],
        ]);

        // Row 4: Top summary totals bar above GRAND TOTAL (yellow) and EDC..PIUTANG
        $sheet->getRowDimension(4)->setRowHeight(22);
        $sheet->setCellValue("{$colGrandLetter}4", $summary['grand_total']);
        $sheet->getStyle("{$colGrandLetter}4")->applyFromArray([
            'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF0F241C']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF08A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F241C']]],
        ]);
        $sheet->getStyle("{$colGrandLetter}4")->getNumberFormat()->setFormatCode('"Rp "#,##0');

        $paymentTopTotals = [
            $colEdc => $summary['total_edc'],
            $colCash => $summary['total_cash'],
            $colTransfer => $summary['total_transfer'],
            $colQris => $summary['total_qris'],
            $colPiutang => $summary['total_piutang'],
        ];
        foreach ($paymentTopTotals as $pIdx => $pVal) {
            $pLetter = Coordinate::stringFromColumnIndex($pIdx);
            $sheet->setCellValue("{$pLetter}4", $pVal);
            $sheet->getStyle("{$pLetter}4")->applyFromArray([
                'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 10, 'color' => ['argb' => 'FF0F241C']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F241C']]],
            ]);
            $sheet->getStyle("{$pLetter}4")->getNumberFormat()->setFormatCode($rpDashFormat);
        }

        // Row 5-6: Table Headers
        $sheet->getRowDimension(5)->setRowHeight(20);
        $sheet->getRowDimension(6)->setRowHeight(22);

        $mergedSingleHeaders = [
            $colTanggal => 'TANGGAL',
            $colNoInv => 'NO INVOICE',
            $colCustomer => 'NAMA PELANGGAN',
            $colBarang => 'NAMA BARANG',
            $colQty => 'QTY',
            $colSatuan => 'SATUAN',
            $colGrand => 'TOTAL KESELURUHAN',
        ];
        foreach ($mergedSingleHeaders as $idx => $title) {
            $letter = Coordinate::stringFromColumnIndex($idx);
            $sheet->mergeCells("{$letter}5:{$letter}6");
            $sheet->setCellValue("{$letter}5", $title);
        }

        if ($colHargaPokok !== null) {
            $costHeaderLetter = Coordinate::stringFromColumnIndex($colHargaPokok);
            $sheet->setCellValue("{$costHeaderLetter}6", 'HARGA POKOK');
        }

        // Grouped header: PENJUALAN across HARGA SATUAN..TOTAL SALES
        $sheet->mergeCells("{$colHargaSatuanLetter}5:{$colTotalSalesLetter}5");
        $sheet->setCellValue("{$colHargaSatuanLetter}5", 'PENJUALAN');
        $sheet->setCellValue("{$colHargaSatuanLetter}6", 'HARGA SATUAN');
        $sheet->setCellValue("{$colSubTotalLetter}6", 'SUB TOTAL');
        $sheet->setCellValue("{$colTotalSalesLetter}6", 'TOTAL PENJUALAN');

        // Totals above 5% and 10%
        $sheet->setCellValue("{$col5Letter}5", $summary['total_5']);
        $sheet->getStyle("{$col5Letter}5")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->setCellValue("{$col10Letter}5", $summary['total_10']);
        $sheet->getStyle("{$col10Letter}5")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->setCellValue("{$col5Letter}6", '5%');
        $sheet->setCellValue("{$col10Letter}6", '10%');

        // Grouped header: JENIS PEMBAYARAN TRANSAKSI across EDC..PIUTANG
        $sheet->mergeCells("{$colEdcLetter}5:{$colPiutangLetter}5");
        $sheet->setCellValue("{$colEdcLetter}5", 'JENIS PEMBAYARAN TRANSAKSI');
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colEdc).'6', 'EDC');
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colCash).'6', 'CASH');
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colTransfer).'6', 'TRANSFER');
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colQris).'6', 'QRIS');
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colPiutang).'6', 'PIUTANG');

        $sheet->getStyle("A5:{$lastColLetter}6")->applyFromArray([
            'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 10, 'color' => ['argb' => 'FF0E3A2B']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFEAF3EE']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F241C']],
            ],
        ]);
        $sheet->getStyle("{$col5Letter}5:{$col10Letter}5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $sheet->freezePane('A7');

        // Group active invoices by date so we can draw blue separator bars & green end-of-day highlights
        $groupedByDate = $activeInvoices->groupBy(
            fn (Invoice $inv): string => ($inv->transaction_date ?? $inv->created_at)?->format('Y-m-d') ?? '0000-00-00'
        );

        $rowIndex = 7;
        $runningGrandTotal = 0.0;

        foreach ($groupedByDate as $dayInvoices) {
            // Thin light-blue separator bar above each date group (matches client screenshot)
            $sheet->getRowDimension($rowIndex)->setRowHeight(8);
            $sheet->getStyle("A{$rowIndex}:{$lastColLetter}{$rowIndex}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF93C5FD']],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F241C']],
                    'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F241C']],
                ],
            ]);
            $rowIndex++;

            $dayInvoiceCount = $dayInvoices->count();
            foreach ($dayInvoices->values() as $invPosition => $invoice) {
                $isLastInvoiceOfDay = $invPosition === ($dayInvoiceCount - 1);
                $classified = static::classifyInvoice($invoice);
                $paymentBuckets = static::classifyPayments($invoice);
                $runningGrandTotal = round($runningGrandTotal + $classified['total_sales'], 2);

                $effectiveDate = ($invoice->transaction_date ?? $invoice->created_at)
                    ? Carbon::parse($invoice->transaction_date ?? $invoice->created_at)->locale('id')->translatedFormat('d-M-y')
                    : '-';

                $items = $invoice->items->values();
                if ($items->isEmpty()) {
                    $items = collect([null]);
                }

                $itemCount = $items->count();
                foreach ($items as $itemIdx => $item) {
                    $isLastItem = $itemIdx === ($itemCount - 1);
                    $sheet->getRowDimension($rowIndex)->setRowHeight(20);

                    $sheet->setCellValueExplicit("A{$rowIndex}", $effectiveDate, DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit("B{$rowIndex}", (string) $invoice->invoice_number, DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit("C{$rowIndex}", (string) ($invoice->customer_name ?: '-'), DataType::TYPE_STRING);

                    if ($item !== null) {
                        $itemName = implode(' - ', array_filter([
                            $item->product?->name,
                            $item->productVariant?->name,
                            $item->productVariantSize?->size,
                        ])) ?: '-';

                        $qtyVal = QtyFormatter::normalize((float) $item->qty);
                        $unitVal = QtyFormatter::normalizeUnit($item->unit);
                        $unitCost = static::resolveUnitCost($item);
                        $unitPrice = (float) $item->price;
                        $subTotal = round((float) $item->subtotal, 2);

                        $sheet->setCellValueExplicit("D{$rowIndex}", $itemName, DataType::TYPE_STRING);
                        $sheet->setCellValue("E{$rowIndex}", $qtyVal);
                        $sheet->getStyle("E{$rowIndex}")->getNumberFormat()->setFormatCode('#,##0.##');
                        $sheet->setCellValueExplicit("F{$rowIndex}", $unitVal, DataType::TYPE_STRING);

                        if ($colHargaPokok !== null) {
                            $costLetter = Coordinate::stringFromColumnIndex($colHargaPokok);
                            $sheet->setCellValue("{$costLetter}{$rowIndex}", $unitCost);
                            $sheet->getStyle("{$costLetter}{$rowIndex}")->getNumberFormat()->setFormatCode('#,##0');
                        }

                        $sheet->setCellValue("{$colHargaSatuanLetter}{$rowIndex}", $unitPrice);
                        $sheet->getStyle("{$colHargaSatuanLetter}{$rowIndex}")->getNumberFormat()->setFormatCode('#,##0');

                        $sheet->setCellValue("{$colSubTotalLetter}{$rowIndex}", $subTotal);
                        $sheet->getStyle("{$colSubTotalLetter}{$rowIndex}")->getNumberFormat()->setFormatCode('#,##0');
                    } else {
                        $sheet->setCellValueExplicit("D{$rowIndex}", '-', DataType::TYPE_STRING);
                        $sheet->setCellValue("E{$rowIndex}", 0);
                        $sheet->setCellValueExplicit("F{$rowIndex}", 'Pcs', DataType::TYPE_STRING);
                    }

                    // Base row styling & borders
                    $sheet->getStyle("A{$rowIndex}:{$lastColLetter}{$rowIndex}")->applyFromArray([
                        'font' => ['name' => 'Calibri', 'size' => 10, 'color' => ['argb' => 'FF0F241C']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => [
                            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']],
                        ],
                    ]);
                    if ($colHargaPokok !== null) {
                        $costLetter = Coordinate::stringFromColumnIndex($colHargaPokok);
                        $sheet->getStyle("{$costLetter}{$rowIndex}")->getFont()->getColor()->setARGB('FF1D4ED8');
                        $sheet->getStyle("{$costLetter}{$rowIndex}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    }
                    $sheet->getStyle("A{$rowIndex}:B{$rowIndex}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("E{$rowIndex}:F{$rowIndex}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("{$colHargaSatuanLetter}{$rowIndex}:{$lastColLetter}{$rowIndex}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                    if ($isLastItem) {
                        $sheet->setCellValue("{$colTotalSalesLetter}{$rowIndex}", $classified['total_sales']);
                        $sheet->getStyle("{$colTotalSalesLetter}{$rowIndex}")->getNumberFormat()->setFormatCode('#,##0');

                        $bucketLetter = $classified['bucket'] === '10%' ? $col10Letter : $col5Letter;
                        $sheet->setCellValue("{$bucketLetter}{$rowIndex}", $classified['total_sales']);
                        $sheet->getStyle("{$bucketLetter}{$rowIndex}")->getNumberFormat()->setFormatCode('#,##0');

                        $sheet->setCellValue("{$colGrandLetter}{$rowIndex}", $runningGrandTotal);
                        $sheet->getStyle("{$colGrandLetter}{$rowIndex}")->getNumberFormat()->setFormatCode('#,##0');
                        $sheet->getStyle("{$colGrandLetter}{$rowIndex}")->getFont()->setBold(true);

                        if ($isLastInvoiceOfDay) {
                            $sheet->getStyle("{$colGrandLetter}{$rowIndex}")->getFill()
                                ->setFillType(Fill::FILL_SOLID)
                                ->getStartColor()
                                ->setARGB('FFA7D7A9');
                        }

                        $rowPaymentsMap = [
                            $colEdc => $paymentBuckets['edc'],
                            $colCash => $paymentBuckets['cash'],
                            $colTransfer => $paymentBuckets['transfer'],
                            $colQris => $paymentBuckets['qris'],
                            $colPiutang => $paymentBuckets['piutang'],
                        ];
                        foreach ($rowPaymentsMap as $pIdx => $pVal) {
                            if ($pVal > 0) {
                                $pLetter = Coordinate::stringFromColumnIndex($pIdx);
                                $sheet->setCellValue("{$pLetter}{$rowIndex}", $pVal);
                                $sheet->getStyle("{$pLetter}{$rowIndex}")->getNumberFormat()->setFormatCode('#,##0');
                            }
                        }
                    }

                    $rowIndex++;
                }
            }
        }

        // Bottom Summary Row 1: TOTAL PENJUALAN
        $sheet->getRowDimension($rowIndex)->setRowHeight(24);
        $sheet->mergeCells("A{$rowIndex}:{$colSubTotalLetter}{$rowIndex}");
        $sheet->setCellValue("A{$rowIndex}", 'TOTAL PENJUALAN');
        $sheet->setCellValue("{$colTotalSalesLetter}{$rowIndex}", $summary['grand_total']);
        $sheet->setCellValue("{$col5Letter}{$rowIndex}", $summary['total_5']);
        $sheet->setCellValue("{$col10Letter}{$rowIndex}", $summary['total_10']);
        $sheet->setCellValue("{$colGrandLetter}{$rowIndex}", $summary['grand_total']);
        foreach ($paymentTopTotals as $pIdx => $pVal) {
            $pLetter = Coordinate::stringFromColumnIndex($pIdx);
            $sheet->setCellValue("{$pLetter}{$rowIndex}", $pVal);
        }

        $sheet->getStyle("A{$rowIndex}:{$lastColLetter}{$rowIndex}")->applyFromArray([
            'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF0E4A36']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFBF6EC']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => [
                'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF0E4A36']],
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0E4A36']],
                'left' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F241C']],
                'right' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F241C']],
            ],
        ]);
        $sheet->getStyle("{$colTotalSalesLetter}{$rowIndex}:{$lastColLetter}{$rowIndex}")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("{$colTotalSalesLetter}{$rowIndex}:{$lastColLetter}{$rowIndex}")
            ->getNumberFormat()->setFormatCode('"Rp "#,##0');

        // Bottom Summary Row 2: ESTIMASI KOMISI (5% / 10%)
        $rowIndex++;
        $sheet->getRowDimension($rowIndex)->setRowHeight(24);
        $sheet->mergeCells("A{$rowIndex}:{$colTotalSalesLetter}{$rowIndex}");
        $sheet->setCellValue("A{$rowIndex}", 'ESTIMASI KOMISI (5% / 10%)');
        $sheet->setCellValue("{$col5Letter}{$rowIndex}", $summary['commission_5']);
        $sheet->setCellValue("{$col10Letter}{$rowIndex}", $summary['commission_10']);
        $sheet->setCellValue("{$colGrandLetter}{$rowIndex}", $summary['total_commission']);

        $sheet->getStyle("A{$rowIndex}:{$lastColLetter}{$rowIndex}")->applyFromArray([
            'font' => ['name' => 'Calibri', 'bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF0E4A36']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFEAF3EE']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F241C']],
                'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['argb' => 'FFC68B2C']],
            ],
        ]);
        $sheet->getStyle("{$col5Letter}{$rowIndex}:{$colGrandLetter}{$rowIndex}")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("{$col5Letter}{$rowIndex}:{$colGrandLetter}{$rowIndex}")
            ->getNumberFormat()->setFormatCode('"Rp "#,##0');

        // Set readable column widths
        $widths = [
            $colTanggal => 12,
            $colNoInv => 18,
            $colCustomer => 23,
            $colBarang => 30,
            $colQty => 8,
            $colSatuan => 9,
            $colHargaSatuan => 14,
            $colSubTotal => 14,
            $colTotalSales => 15,
            $col5 => 15,
            $col10 => 15,
            $colGrand => 16,
            $colEdc => 14,
            $colCash => 14,
            $colTransfer => 14,
            $colQris => 14,
            $colPiutang => 14,
        ];
        if ($colHargaPokok !== null) {
            $widths[$colHargaPokok] = 14;
        }
        foreach ($widths as $colIdx => $width) {
            $letter = Coordinate::stringFromColumnIndex($colIdx);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);

        return $spreadsheet;
    }

    public static function download(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        return ExcelReportBuilder::download($spreadsheet, $filename);
    }
}
