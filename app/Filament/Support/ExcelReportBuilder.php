<?php

namespace App\Filament\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExcelReportBuilder
{
    /**
     * Build a branded Velvet Emerald & Brushed Gold Excel report.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array{
     *     currencyColumns?: array<int, int>,
     *     integerColumns?: array<int, int>,
     *     decimalColumns?: array<int, int>,
     *     statusColumn?: int|null,
     *     totalsRow?: array<int, mixed>|null,
     * }  $options
     */
    public static function build(
        string $sheetTitle,
        string $reportTitle,
        string $subtitle,
        array $headers,
        array $rows,
        array $options = [],
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $safeSheetTitle = mb_substr(preg_replace('/[\\\\\\/?*\\[\\]:]/', '-', $sheetTitle) ?: 'Laporan', 0, 31);
        $sheet->setTitle($safeSheetTitle);
        $sheet->setShowGridlines(true);

        $colCount = max(1, count($headers));
        $lastCol = Coordinate::stringFromColumnIndex($colCount);

        $currencyCols = array_flip($options['currencyColumns'] ?? []);
        $integerCols = array_flip($options['integerColumns'] ?? []);
        $decimalCols = array_flip($options['decimalColumns'] ?? []);
        $statusCol = $options['statusColumn'] ?? null;
        $totalsRow = $options['totalsRow'] ?? null;

        // Row 1: Executive Velvet Emerald Banner
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->setCellValue('A1', $reportTitle);
        $sheet->getRowDimension(1)->setRowHeight(34);
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => [
                'name' => 'Calibri',
                'bold' => true,
                'size' => 14,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF0E4A36'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
                'indent' => 1,
            ],
        ]);

        // Row 2: Subtitle bar with Gold Bottom Accent
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->setCellValue('A2', $subtitle);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getStyle("A2:{$lastCol}2")->applyFromArray([
            'font' => [
                'name' => 'Calibri',
                'italic' => true,
                'size' => 10,
                'color' => ['argb' => 'FF0F241C'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFEAF3EE'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
                'indent' => 1,
            ],
            'borders' => [
                'bottom' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color' => ['argb' => 'FFC68B2C'],
                ],
            ],
        ]);

        // Row 3: Spacer
        $sheet->getRowDimension(3)->setRowHeight(8);

        // Row 4: Column Header Bar
        $headerRowIndex = 4;
        $sheet->getRowDimension($headerRowIndex)->setRowHeight(26);
        foreach ($headers as $colIdx => $heading) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->setCellValue("{$colLetter}{$headerRowIndex}", $heading);

            $isNumeric = isset($currencyCols[$colIdx]) || isset($integerCols[$colIdx]) || isset($decimalCols[$colIdx]);
            $hAlign = $isNumeric
                ? Alignment::HORIZONTAL_RIGHT
                : ($statusCol === $colIdx ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_LEFT);

            $sheet->getStyle("{$colLetter}{$headerRowIndex}")->applyFromArray([
                'font' => [
                    'name' => 'Calibri',
                    'bold' => true,
                    'size' => 10.5,
                    'color' => ['argb' => 'FFFFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF14634A'],
                ],
                'alignment' => [
                    'horizontal' => $hAlign,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => [
                    'bottom' => [
                        'borderStyle' => Border::BORDER_MEDIUM,
                        'color' => ['argb' => 'FFD4A853'],
                    ],
                    'left' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => 'FF0E4A36'],
                    ],
                    'right' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => 'FF0E4A36'],
                    ],
                ],
            ]);
        }

        // Freeze pane beneath header
        $sheet->freezePane('A5');

        // Track column widths
        $colWidths = [];
        foreach ($headers as $colIdx => $heading) {
            $colWidths[$colIdx] = max(12, mb_strlen((string) $heading) + 4);
        }

        // Data Rows
        $rowIndex = 5;
        foreach ($rows as $idx => $row) {
            $sheet->getRowDimension($rowIndex)->setRowHeight(22);
            $isAlt = $idx % 2 === 1;
            $rowBg = $isAlt ? 'FFF4F8F5' : 'FFFFFFFF';

            for ($colIdx = 0; $colIdx < $colCount; $colIdx++) {
                $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
                $cellCoord = "{$colLetter}{$rowIndex}";
                $value = $row[$colIdx] ?? '';

                if (isset($currencyCols[$colIdx]) || isset($integerCols[$colIdx]) || isset($decimalCols[$colIdx])) {
                    $numVal = is_numeric($value) ? (float) $value : 0.0;
                    if (isset($integerCols[$colIdx])) {
                        $sheet->setCellValue($cellCoord, (int) round($numVal));
                    } elseif (isset($decimalCols[$colIdx])) {
                        $sheet->setCellValue($cellCoord, QtyFormatter::normalize($numVal));
                    } else {
                        $sheet->setCellValue($cellCoord, $numVal);
                    }
                    $formatLen = mb_strlen(number_format($numVal, 2, ',', '.')) + (isset($currencyCols[$colIdx]) ? 6 : 3);
                    $colWidths[$colIdx] = max($colWidths[$colIdx], $formatLen);
                } else {
                    $strVal = (string) $value;
                    $sheet->setCellValueExplicit($cellCoord, $strVal, DataType::TYPE_STRING);
                    $colWidths[$colIdx] = max($colWidths[$colIdx], mb_strlen($strVal) + 3);
                }

                $fillColor = $rowBg;
                $fontColor = 'FF0F241C';
                $isBold = false;
                $hAlign = Alignment::HORIZONTAL_LEFT;

                if (isset($currencyCols[$colIdx])) {
                    $hAlign = Alignment::HORIZONTAL_RIGHT;
                } elseif (isset($integerCols[$colIdx]) || isset($decimalCols[$colIdx])) {
                    $hAlign = Alignment::HORIZONTAL_RIGHT;
                } elseif ($statusCol === $colIdx) {
                    $hAlign = Alignment::HORIZONTAL_CENTER;
                    $isBold = true;
                    $normStatus = mb_strtolower(trim((string) $value));
                    if (in_array($normStatus, ['lunas', 'sudah disetor', 'masuk'], true)) {
                        $fillColor = 'FFE6F4EA';
                        $fontColor = 'FF0E4A36';
                    } elseif (in_array($normStatus, ['sebagian', 'belum disetor', 'keluar'], true)) {
                        $fillColor = 'FFFEF3C7';
                        $fontColor = 'FF925E0A';
                    } elseif (in_array($normStatus, ['belum bayar', 'dibatalkan'], true)) {
                        $fillColor = 'FFFEE2E2';
                        $fontColor = 'FF9F1239';
                    }
                }

                $styleArray = [
                    'font' => [
                        'name' => 'Calibri',
                        'size' => 10.5,
                        'bold' => $isBold,
                        'color' => ['argb' => $fontColor],
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => $fillColor],
                    ],
                    'alignment' => [
                        'horizontal' => $hAlign,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => 'FFD4DDD7'],
                        ],
                    ],
                ];

                $sheet->getStyle($cellCoord)->applyFromArray($styleArray);
                if (isset($currencyCols[$colIdx])) {
                    $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode('"Rp "#,##0');
                } elseif (isset($integerCols[$colIdx])) {
                    $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode('#,##0');
                } elseif (isset($decimalCols[$colIdx])) {
                    $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode('#,##0.##');
                }
            }

            $rowIndex++;
        }

        $lastDataRow = max($headerRowIndex, $rowIndex - 1);
        $sheet->setAutoFilter("A{$headerRowIndex}:{$lastCol}{$lastDataRow}");

        // Optional Summary / Totals Row
        if ($totalsRow !== null) {
            $sheet->getRowDimension($rowIndex)->setRowHeight(26);
            for ($colIdx = 0; $colIdx < $colCount; $colIdx++) {
                $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
                $cellCoord = "{$colLetter}{$rowIndex}";
                $val = $totalsRow[$colIdx] ?? '';

                $hasNumericVal = $val !== '' && (isset($currencyCols[$colIdx]) || isset($integerCols[$colIdx]) || isset($decimalCols[$colIdx]));
                if ($hasNumericVal) {
                    $numVal = is_numeric($val) ? (float) $val : 0.0;
                    if (isset($integerCols[$colIdx])) {
                        $sheet->setCellValue($cellCoord, (int) round($numVal));
                    } elseif (isset($decimalCols[$colIdx])) {
                        $sheet->setCellValue($cellCoord, QtyFormatter::normalize($numVal));
                    } else {
                        $sheet->setCellValue($cellCoord, $numVal);
                    }
                    $formatLen = mb_strlen(number_format($numVal, 2, ',', '.')) + (isset($currencyCols[$colIdx]) ? 6 : 3);
                    $colWidths[$colIdx] = max($colWidths[$colIdx], $formatLen);
                } else {
                    $strVal = (string) $val;
                    $sheet->setCellValueExplicit($cellCoord, $strVal, DataType::TYPE_STRING);
                    $colWidths[$colIdx] = max($colWidths[$colIdx], mb_strlen($strVal) + 3);
                }

                $hAlign = $hasNumericVal ? Alignment::HORIZONTAL_RIGHT : Alignment::HORIZONTAL_LEFT;

                $sheet->getStyle($cellCoord)->applyFromArray([
                    'font' => [
                        'name' => 'Calibri',
                        'size' => 11,
                        'bold' => true,
                        'color' => ['argb' => 'FF0E4A36'],
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFFBF6EC'],
                    ],
                    'alignment' => [
                        'horizontal' => $hAlign,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                    'borders' => [
                        'top' => [
                            'borderStyle' => Border::BORDER_MEDIUM,
                            'color' => ['argb' => 'FF14634A'],
                        ],
                        'bottom' => [
                            'borderStyle' => Border::BORDER_DOUBLE,
                            'color' => ['argb' => 'FFC68B2C'],
                        ],
                        'left' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => 'FFD4DDD7'],
                        ],
                        'right' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => 'FFD4DDD7'],
                        ],
                    ],
                ]);

                if ($hasNumericVal && isset($currencyCols[$colIdx])) {
                    $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode('"Rp "#,##0');
                } elseif ($hasNumericVal && isset($integerCols[$colIdx])) {
                    $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode('#,##0');
                } elseif ($hasNumericVal && isset($decimalCols[$colIdx])) {
                    $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode('#,##0.##');
                }
            }
        }

        // Apply capped column widths & landscape fit-to-page
        foreach ($colWidths as $colIdx => $width) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->getColumnDimension($colLetter)->setWidth(min(42, max(12, $width)));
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
        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
