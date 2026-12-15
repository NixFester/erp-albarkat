<?php

namespace App\Filament\Support;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\DocProtect;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WordStockReportBuilder
{
    /**
     * Build a read-only Velvet Emerald & Brushed Gold Word (.docx) stock report.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function build(
        string $reportTitle,
        string $subtitle,
        array $headers,
        array $rows,
        float|int $totalStock,
    ): PhpWord {
        $phpWord = new PhpWord;
        $phpWord->getSettings()->setThemeFontLang(new \PhpOffice\PhpWord\Style\Language('id-ID'));

        // Enforce Read-Only document protection so branch viewers cannot edit the file directly.
        $protection = $phpWord->getSettings()->getDocumentProtection();
        $protection->setEditing(DocProtect::READ_ONLY);
        $protection->setPassword('Albarkat2026');

        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'paperSize' => 'A4',
            'marginTop' => 600,
            'marginBottom' => 600,
            'marginLeft' => 650,
            'marginRight' => 650,
        ]);

        // Banner header
        $bannerTable = $section->addTable([
            'borderSize' => 0,
            'cellMargin' => 100,
            'width' => 100 * 50,
            'unit' => TblWidth::PERCENT,
        ]);
        $bannerTable->addRow(420);
        $bannerCell = $bannerTable->addCell(null, ['bgColor' => '0E4A36', 'valign' => 'center']);
        $bannerCell->addText(
            htmlspecialchars($reportTitle, ENT_XML1 | ENT_COMPAT, 'UTF-8'),
            ['bold' => true, 'size' => 13, 'color' => 'FFFFFF'],
            ['spaceAfter' => 0, 'spaceBefore' => 0]
        );

        $bannerTable->addRow(300);
        $subCell = $bannerTable->addCell(null, [
            'bgColor' => 'EAF3EE',
            'borderBottomSize' => 12,
            'borderBottomColor' => 'C68B2C',
            'valign' => 'center',
        ]);
        $subCell->addText(
            htmlspecialchars($subtitle, ENT_XML1 | ENT_COMPAT, 'UTF-8'),
            ['italic' => true, 'size' => 9.5, 'color' => '0F241C'],
            ['spaceAfter' => 0, 'spaceBefore' => 0]
        );

        $section->addTextBreak(1);

        // Main Stock Table
        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => 'D4DDD7',
            'cellMargin' => 80,
            'width' => 100 * 50,
            'unit' => TblWidth::PERCENT,
        ]);

        // Column proportions (total ~15500 twips for A4 landscape)
        $colWidths = [2400, 2600, 1400, 1700, 2200, 2400, 1200];

        $priceColIdx = null;
        $qtyColIdx = null;
        foreach ($headers as $idx => $heading) {
            $normHeading = mb_strtolower(trim((string) $heading));
            if ($normHeading === 'harga') {
                $priceColIdx = $idx;
            } elseif ($normHeading === 'qty') {
                $qtyColIdx = $idx;
            }
        }

        $table->addRow(360, ['tblHeader' => true]);
        foreach ($headers as $idx => $heading) {
            $isNumeric = ($idx === $priceColIdx || $idx === $qtyColIdx);
            $cell = $table->addCell($colWidths[$idx] ?? 2000, [
                'bgColor' => '14634A',
                'valign' => 'center',
                'borderBottomSize' => 12,
                'borderBottomColor' => 'D4A853',
            ]);
            $cell->addText(
                htmlspecialchars((string) $heading, ENT_XML1 | ENT_COMPAT, 'UTF-8'),
                ['bold' => true, 'size' => 10, 'color' => 'FFFFFF'],
                ['alignment' => $isNumeric ? Jc::END : Jc::START, 'spaceAfter' => 0, 'spaceBefore' => 0]
            );
        }

        foreach ($rows as $rowIdx => $row) {
            $bgColor = ($rowIdx % 2 === 1) ? 'F4F8F5' : 'FFFFFF';
            $table->addRow(300, ['cantSplit' => true]);

            foreach ($headers as $colIdx => $unused) {
                $raw = $row[$colIdx] ?? '';
                if ($colIdx === $priceColIdx) {
                    $text = RupiahInput::format((float) $raw);
                    $align = Jc::END;
                } elseif ($colIdx === $qtyColIdx) {
                    $text = QtyFormatter::format((float) $raw);
                    $align = Jc::END;
                } else {
                    $text = (string) $raw;
                    $align = Jc::START;
                }

                $cell = $table->addCell($colWidths[$colIdx] ?? 2000, [
                    'bgColor' => $bgColor,
                    'valign' => 'center',
                ]);
                $cell->addText(
                    htmlspecialchars($text, ENT_XML1 | ENT_COMPAT, 'UTF-8'),
                    ['size' => 9.5, 'color' => '0F241C'],
                    ['alignment' => $align, 'spaceAfter' => 0, 'spaceBefore' => 0]
                );
            }
        }

        // Totals Row
        $table->addRow(340, ['cantSplit' => true]);
        $totals = array_fill(0, max(1, count($headers)), '');
        $totals[0] = 'TOTAL STOK';
        $qtyTargetIdx = $qtyColIdx ?? (count($totals) - 1);
        $totals[$qtyTargetIdx] = QtyFormatter::format($totalStock);
        foreach ($totals as $colIdx => $val) {
            $isNumeric = ($colIdx === $qtyTargetIdx);
            $cell = $table->addCell($colWidths[$colIdx] ?? 2000, [
                'bgColor' => 'FBF6EC',
                'borderTopSize' => 12,
                'borderTopColor' => '14634A',
                'borderBottomSize' => 12,
                'borderBottomColor' => 'C68B2C',
                'valign' => 'center',
            ]);
            $cell->addText(
                htmlspecialchars($val, ENT_XML1 | ENT_COMPAT, 'UTF-8'),
                ['bold' => true, 'size' => 10, 'color' => '0E4A36'],
                ['alignment' => $isNumeric ? Jc::END : Jc::START, 'spaceAfter' => 0, 'spaceBefore' => 0]
            );
        }

        return $phpWord;
    }

    public static function download(PhpWord $phpWord, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($phpWord): void {
            $tmpFile = tempnam(sys_get_temp_dir(), 'word_stock_');
            $writer = IOFactory::createWriter($phpWord, 'Word2007');
            $writer->save($tmpFile);
            readfile($tmpFile);
            @unlink($tmpFile);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
