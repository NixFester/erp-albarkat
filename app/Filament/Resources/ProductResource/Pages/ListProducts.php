<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Support\ExcelReportBuilder;
use App\Filament\Support\QtyFormatter;
use App\Filament\Support\WordStockReportBuilder;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantSize;
use App\Models\Store;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ListProducts extends ListRecords
{
    protected static ?string $title = 'Master Karpet';

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon('heroicon-o-plus-circle')
                ->label(' Tambah Karpet')
                ->visible(fn (): bool => in_array(Auth::user()?->role, ['super_admin', 'admin_gudang', 'admin_toko'], true)),

            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => Auth::user()?->role !== 'admin_toko')
                ->action(function () {
                    $export = $this->collectStockExportData();

                    $spreadsheet = ExcelReportBuilder::build(
                        sheetTitle: 'Master Karpet',
                        reportTitle: 'AL-BARKAT CARPETS — MASTER KATALOG & STOK KARPET',
                        subtitle: $export['subtitle'],
                        headers: $export['headers'],
                        rows: $export['rows'],
                        options: [
                            'decimalColumns' => [6],
                            'totalsRow' => ['TOTAL STOK', '', '', '', '', '', $export['total_stock']],
                        ],
                    );

                    return ExcelReportBuilder::download(
                        $spreadsheet,
                        'master-karpet-'.now()->format('Y-m-d').'.xlsx',
                    );
                }),

            Action::make('export_word')
                ->label('Export Word (Hanya Baca)')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->visible(fn (): bool => in_array(Auth::user()?->role, ['admin_toko', 'super_admin'], true))
                ->action(function () {
                    $export = $this->collectStockExportData();

                    $phpWord = WordStockReportBuilder::build(
                        reportTitle: 'AL-BARKAT CARPETS — MASTER KATALOG & STOK KARPET (HANYA BACA)',
                        subtitle: $export['subtitle'],
                        headers: $export['headers'],
                        rows: $export['rows'],
                        totalStock: $export['total_stock'],
                    );

                    return WordStockReportBuilder::download(
                        $phpWord,
                        'stok-barang-'.now()->format('Y-m-d').'.docx',
                    );
                }),

            Action::make('import_excel')
                ->label('Import Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn (): bool => in_array(Auth::user()?->role, ['super_admin', 'admin_gudang', 'admin_toko'], true))
                ->form([
                    FileUpload::make('file')
                        ->label('File Excel / CSV (Kolom: Merk, Varian, Ketebalan, Ukuran, Satuan, Qty, Toko — opsional: Harga Pokok)')
                        ->disk('local')
                        ->directory('tmp-imports')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                            'text/csv',
                        ])
                        ->required(),
                    Toggle::make('dry_run')
                        ->label('Cek Validasi Saja (Tanpa Menyimpan Data)')
                        ->default(false),
                ])
                ->action(function (array $data): void {
                    $relativePath = $data['file'] ?? null;
                    if (! $relativePath || ! Storage::disk('local')->exists($relativePath)) {
                        Notification::make()->danger()->title('File import tidak ditemukan')->send();

                        return;
                    }

                    $fullPath = Storage::disk('local')->path($relativePath);
                    $dryRun = (bool) ($data['dry_run'] ?? false);

                    try {
                        $spreadsheet = IOFactory::load($fullPath);
                        $sheetRows = $spreadsheet->getActiveSheet()->toArray(null, true, true, true);
                    } finally {
                        Storage::disk('local')->delete($relativePath);
                    }

                    if (count($sheetRows) < 2) {
                        Notification::make()->warning()->title('File kosong atau tidak memiliki baris data')->send();

                        return;
                    }

                    $norm = fn ($v): string => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $v)));
                    $clean = fn ($v): string => preg_replace('/\s+/u', ' ', trim((string) $v));

                    // Scan first 10 rows so both row-1 plain files and styled multi-row banner exports work
                    $colMap = [];
                    $headerExcelRowNum = null;
                    $scanned = 0;
                    foreach ($sheetRows as $excelRowNum => $row) {
                        $scanned++;
                        $candidate = [];
                        foreach ($row as $colLetter => $cellVal) {
                            $k = $norm($cellVal);
                            if ($k !== '') {
                                $candidate[$k] = $colLetter;
                            }
                        }
                        if (isset($candidate['merk']) && isset($candidate['varian'])) {
                            $colMap = $candidate;
                            $headerExcelRowNum = $excelRowNum;
                            break;
                        }
                        if ($scanned >= 10) {
                            break;
                        }
                    }

                    if ($headerExcelRowNum === null) {
                        $firstKey = array_key_first($sheetRows);
                        $headerExcelRowNum = $firstKey;
                        foreach ($sheetRows[$firstKey] as $colLetter => $headerVal) {
                            $colMap[$norm($headerVal)] = $colLetter;
                        }
                    }

                    $dataRows = array_filter(
                        $sheetRows,
                        fn ($row, $rowKey): bool => $rowKey > $headerExcelRowNum,
                        ARRAY_FILTER_USE_BOTH,
                    );

                    $stores = Store::select('id', 'name', 'code')->get();
                    $storeByKey = [];
                    foreach ($stores as $s) {
                        $storeByKey[$norm($s->name)] = $s;
                        if ($s->code) {
                            $storeByKey[$norm($s->code)] = $s;
                        }
                    }

                    $defaultStoreId = Auth::user()?->store_id ?? Store::where('is_main', true)->value('id');
                    $errors = [];
                    $parsed = [];

                    foreach ($dataRows as $rowNo => $row) {
                        $merk = $clean($row[$colMap['merk'] ?? 'A'] ?? '');
                        $varian = $clean($row[$colMap['varian'] ?? 'B'] ?? '');
                        $ketebalan = $clean($row[$colMap['ketebalan'] ?? 'C'] ?? '');
                        $ukuran = $clean($row[$colMap['ukuran'] ?? 'D'] ?? '');
                        $satuanCol = $colMap['satuan'] ?? $colMap['unit'] ?? null;
                        $satuan = $satuanCol !== null ? QtyFormatter::normalizeUnit($clean($row[$satuanCol] ?? '')) : 'Pcs';
                        $hargaCol = $colMap['harga'] ?? $colMap['harga jual'] ?? $colMap['harga katalog'] ?? null;
                        $rawHarga = $hargaCol !== null ? ($row[$hargaCol] ?? null) : null;
                        $rawQty = $row[$colMap['qty'] ?? 'G'] ?? ($row[$colMap['qty'] ?? 'F'] ?? 0);
                        $toko = $clean($row[$colMap['toko'] ?? 'F'] ?? '');

                        // Support both [..., Toko, Qty] and [..., Qty, Toko]
                        if (isset($colMap['toko']) && isset($colMap['qty'])) {
                            $toko = $clean($row[$colMap['toko']] ?? '');
                            $rawQty = $row[$colMap['qty']] ?? 0;
                        }

                        if ($merk === '' && $varian === '' && $ukuran === '') {
                            continue;
                        }

                        // Skip styled export TOTAL summary rows
                        if (str_starts_with(mb_strtolower($merk), 'total') && $varian === '' && $ukuran === '') {
                            continue;
                        }

                        if ($toko === '-') {
                            $toko = '';
                        }

                        if ($merk === '' || $varian === '' || $ukuran === '') {
                            $errors[] = "Baris {$rowNo}: Merk, Varian, dan Ukuran wajib diisi.";

                            continue;
                        }

                        $digitsHarga = $rawHarga !== null ? preg_replace('/[^0-9]/', '', (string) $rawHarga) : '';
                        $harga = ($digitsHarga === '' || $digitsHarga === null) ? null : (float) $digitsHarga;
                        $costCol = $colMap['harga pokok'] ?? $colMap['harga modal'] ?? $colMap['modal'] ?? null;
                        $costPrice = null;
                        if ($costCol !== null && isset($row[$costCol]) && trim((string) $row[$costCol]) !== '') {
                            $digitsModal = preg_replace('/[^0-9]/', '', (string) $row[$costCol]);
                            if ($digitsModal !== '') {
                                $costPrice = (float) $digitsModal;
                            }
                        }
                        $qty = QtyFormatter::normalize(max(0.0, QtyFormatter::parse($rawQty)));

                        $storeId = $defaultStoreId;
                        if ($toko !== '') {
                            $matchedStore = $storeByKey[$norm($toko)] ?? null;
                            if (! $matchedStore) {
                                $errors[] = "Baris {$rowNo}: Toko \"{$toko}\" tidak ditemukan.";

                                continue;
                            }
                            $storeId = $matchedStore->id;
                        }

                        $parsed[] = compact('merk', 'varian', 'ketebalan', 'ukuran', 'satuan', 'harga', 'costPrice', 'qty', 'storeId');
                    }

                    if (! empty($errors)) {
                        Notification::make()
                            ->danger()
                            ->title('Validasi Import Gagal ('.count($errors).' baris)')
                            ->body(implode(' | ', array_slice($errors, 0, 5)))
                            ->persistent()
                            ->send();

                        return;
                    }

                    if ($dryRun) {
                        Notification::make()
                            ->info()
                            ->title('Cek Validasi Berhasil (Tanpa Menyimpan Data)')
                            ->body(count($parsed).' baris valid dan siap diimport.')
                            ->send();

                        return;
                    }

                    $canPersistCostPrice = ProductResource::canViewCostPrice();
                    $createdCount = 0;
                    DB::transaction(function () use ($parsed, $canPersistCostPrice, &$createdCount): void {
                        foreach ($parsed as $item) {
                            $product = Product::firstOrCreate(
                                ['name' => $item['merk']],
                            );
                            $variant = ProductVariant::firstOrCreate(
                                ['product_id' => $product->id, 'name' => $item['varian']],
                                ['ketebalan' => $item['ketebalan'] ?: null]
                            );
                            $sizeAttributes = [
                                'unit' => $item['satuan'],
                                'price' => $item['harga'],
                            ];
                            if ($canPersistCostPrice && $item['costPrice'] !== null) {
                                $sizeAttributes['cost_price'] = $item['costPrice'];
                            }
                            $size = ProductVariantSize::firstOrCreate(
                                ['product_variant_id' => $variant->id, 'size' => $item['ukuran']],
                                $sizeAttributes
                            );

                            if ($item['storeId'] && $item['qty'] > 0) {
                                $inv = Inventory::firstOrCreate(
                                    ['store_id' => $item['storeId'], 'product_variant_size_id' => $size->id],
                                    ['qty' => 0]
                                );
                                $inv->qty = QtyFormatter::normalize((float) $inv->qty + (float) $item['qty']);
                                $inv->save();
                            }

                            $createdCount++;
                        }
                    });

                    Notification::make()
                        ->success()
                        ->title('Import Excel Berhasil')
                        ->body("{$createdCount} baris barang berhasil diproses.")
                        ->send();
                }),
        ];
    }

    /**
     * @return array{
     *     headers: array<int, string>,
     *     rows: array<int, array<int, mixed>>,
     *     total_stock: int,
     *     subtitle: string,
     * }
     */
    private function collectStockExportData(): array
    {
        $canViewAll = ProductResource::canViewAllStoreStocks();
        $scopedStoreId = ProductResource::scopedStoreId();

        $products = (! $canViewAll && $scopedStoreId === null)
            ? collect()
            : Product::select('id', 'name')
                ->when(! $canViewAll, function ($query) use ($scopedStoreId): void {
                    $query->whereHas('variants.sizes.inventory', function ($q) use ($scopedStoreId): void {
                        $q->where('store_id', $scopedStoreId)
                            ->where('qty', '>', 0);
                    });
                })
                ->with([
                    'variants.sizes.inventory' => function ($q) use ($scopedStoreId): void {
                        if ($scopedStoreId !== null) {
                            $q->where('store_id', $scopedStoreId);
                        }
                    },
                    'variants.sizes.inventory.store',
                ])
                ->orderBy('name')
                ->get();

        $branchLabel = $canViewAll
            ? 'Semua Cabang'
            : (Store::find($scopedStoreId)?->name ?? 'Cabang Terpilih');

        $rows = [];
        $totalStock = 0;

        foreach ($products as $product) {
            foreach ($product->variants as $variant) {
                foreach ($variant->sizes as $size) {
                    $unit = QtyFormatter::normalizeUnit($size->unit);
                    $inventories = $size->inventory;
                    if ($inventories->isEmpty()) {
                        if (! $canViewAll) {
                            continue;
                        }

                        $rows[] = [
                            $product->name,
                            $variant->name,
                            $variant->ketebalan ?? '',
                            $size->size,
                            $unit,
                            '-',
                            0,
                        ];

                        continue;
                    }

                    foreach ($inventories as $inv) {
                        $qty = QtyFormatter::normalize((float) $inv->qty);
                        if (! $canViewAll && $qty <= 0) {
                            continue;
                        }

                        $totalStock = QtyFormatter::normalize($totalStock + $qty);
                        $rows[] = [
                            $product->name,
                            $variant->name,
                            $variant->ketebalan ?? '',
                            $size->size,
                            $unit,
                            $inv->store?->name ?? '',
                            $qty,
                        ];
                    }
                }
            }
        }

        return [
            'headers' => ['Merk', 'Varian', 'Ketebalan', 'Ukuran', 'Satuan', 'Toko', 'Qty'],
            'rows' => $rows,
            'total_stock' => $totalStock,
            'subtitle' => sprintf(
                'Dicetak: %s · Oleh: %s · Cabang: %s · Total Baris: %d item',
                now()->translatedFormat('d M Y H:i'),
                Auth::user()?->name ?? '-',
                $branchLabel,
                count($rows),
            ),
        ];
    }
}
