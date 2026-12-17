<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InvoiceResource\Pages;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Filament\Support\RupiahInput;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\ProductVariantSize;
use App\Models\Store;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Daftar Invoice';

    protected static ?string $modelLabel = 'Invoice';

    protected static ?string $pluralModelLabel = 'Daftar Invoice';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['fromStore', 'user', 'items.product', 'items.productVariant', 'items.productVariantSize', 'payments.paymentMethod']);

        $effectiveStoreId = BranchScope::effectiveStoreId();
        if ($effectiveStoreId) {
            $query->where(function (Builder $q) use ($effectiveStoreId) {
                $q->where('from_store_id', $effectiveStoreId)
                    ->orWhereHas('productTransfer', fn (Builder $sub) => $sub->where('from_store_id', $effectiveStoreId));
            });
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Invoice & Pelanggan')
                    ->icon('heroicon-o-user-circle')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Select::make('from_store_id')
                            ->label('Cabang Penjualan')
                            ->prefixIcon('heroicon-o-building-storefront')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->default(fn () => BranchScope::defaultStoreId())
                            ->disabled(fn (): bool => ! BranchScope::canViewAllStores())
                            ->dehydrated()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('items', [['product_variant_size_id' => null, 'qty' => 1, 'unit' => 'Pcs', 'price' => null]])),
                        DatePicker::make('transaction_date')
                            ->label('Tanggal Transaksi')
                            ->prefixIcon('heroicon-o-calendar-days')
                            ->default(now()->toDateString())
                            ->maxDate(now()->toDateString())
                            ->required(),
                        TextInput::make('customer_name')
                            ->label('Nama Pelanggan')
                            ->prefixIcon('heroicon-o-user')
                            ->placeholder('Contoh: Bpk. Ahmad')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('customer_phone')
                            ->label('No. WhatsApp / Telepon')
                            ->prefixIcon('heroicon-o-phone')
                            ->placeholder('Contoh: 081234567890')
                            ->tel()
                            ->maxLength(30),
                        Textarea::make('customer_address')
                            ->label('Alamat Pelanggan')
                            ->rows(2),
                        Textarea::make('notes')
                            ->label('Catatan Invoice')
                            ->rows(2),
                    ]),

                Section::make('Daftar Karpet yang Dijual')
                    ->icon('heroicon-o-shopping-bag')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Repeater::make('items')
                            ->label('Barang')
                            ->minItems(1)
                            ->addActionLabel('Tambah Karpet')
                            ->defaultItems(1)
                            ->columnSpanFull()
                            ->columns(1)
                            ->schema([
                                Select::make('product_variant_size_id')
                                    ->label('Karpet & Ukuran (Stok Tersedia)')
                                    ->searchable()
                                    ->required()
                                    ->options(fn (Get $get): array => static::availableStockOptions((int) ($get('../../from_store_id') ?: BranchScope::defaultStoreId())))
                                    ->live()
                                    ->afterStateUpdated(function (?string $state, Set $set): void {
                                        $set('price', null);

                                        if (! $state) {
                                            $set('unit', 'Pcs');

                                            return;
                                        }

                                        $size = ProductVariantSize::find($state);
                                        $set('unit', QtyFormatter::normalizeUnit($size?->unit));
                                    }),
                                TextInput::make('qty')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->step('0.01')
                                    ->minValue(0.01)
                                    ->default(1)
                                    ->required()
                                    ->live(onBlur: true),
                                Select::make('unit')
                                    ->label('Satuan')
                                    ->options(QtyFormatter::UNIT_OPTIONS)
                                    ->default('Pcs')
                                    ->required(),
                                RupiahInput::make('price', 'Harga Satuan')
                                    ->placeholder('Masukkan harga jual manual')
                                    ->required()
                                    ->live(onBlur: true),
                                TextEntry::make('line_subtotal')
                                    ->label('Subtotal Harga')
                                    ->state(function (Get $get): string {
                                        $qty = QtyFormatter::parse($get('qty'));
                                        $price = static::parseRupiah($get('price'));

                                        return RupiahInput::format(round($qty * $price, 2));
                                    }),
                            ]),
                    ]),

                Section::make('Pembayaran Awal (Opsional)')
                    ->icon('heroicon-o-banknotes')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextEntry::make('computed_total')
                            ->label('Total Belanja')
                            ->state(fn (Get $get): string => RupiahInput::format(static::calculateItemsTotal($get('items') ?? []))),
                        Select::make('payment_method_id')
                            ->label('Metode Pembayaran')
                            ->options(fn () => PaymentMethod::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if (! PaymentMethod::isNonCashId($state)) {
                                    $set('payment_attachment_path', null);
                                }
                            }),
                        RupiahInput::make('initial_payment', 'Jumlah Bayar Awal')
                            ->default(0),
                        TextInput::make('payment_reference')
                            ->label('Nomor Referensi (Jika Transfer/QRIS)')
                            ->maxLength(255),
                        TextInput::make('payment_notes')
                            ->label('Catatan Pembayaran')
                            ->maxLength(255),
                        FileUpload::make('payment_attachment_path')
                            ->label('Foto Bukti Pembayaran (Opsional)')
                            ->helperText('Unggah foto bukti transfer / QRIS / kartu (opsional, bisa dikosongkan).')
                            ->disk('public')
                            ->visibility('public')
                            ->directory('finance/invoice-payments')
                            ->image()
                            ->maxSize(4096)
                            ->visible(fn (Get $get): bool => PaymentMethod::isNonCashId($get('payment_method_id'))),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Ringkasan Invoice')
                    ->icon('heroicon-o-document-text')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                    ->compact()
                    ->schema([
                        TextEntry::make('invoice_number')
                            ->label('No. Invoice')
                            ->weight('bold')
                            ->copyable(),
                        TextEntry::make('transaction_date')
                            ->label('Tanggal Transaksi')
                            ->state(fn (Invoice $record): string => ($record->transaction_date ?? $record->created_at)?->translatedFormat('d F Y') ?? '-'),
                        TextEntry::make('status_label')
                            ->label('Status')
                            ->badge()
                            ->state(fn (Invoice $record): string => static::statusLabel($record))
                            ->color(fn (Invoice $record): string => static::statusColor($record)),
                        TextEntry::make('customer_name')
                            ->label('Pelanggan')
                            ->state(fn (Invoice $record): string => $record->customer_name ?: '-'),
                        TextEntry::make('customer_phone')
                            ->label('No. WhatsApp')
                            ->state(fn (Invoice $record): string => $record->customer_phone ?: '-'),
                        TextEntry::make('fromStore.name')
                            ->label('Cabang')
                            ->state(fn (Invoice $record): string => $record->fromStore?->name ?: '-'),
                        TextEntry::make('customer_address')
                            ->label('Alamat')
                            ->columnSpanFull()
                            ->state(fn (Invoice $record): string => $record->customer_address ?: '-'),
                        TextEntry::make('user.name')
                            ->label('Dibuat Oleh')
                            ->state(fn (Invoice $record): string => $record->user?->name ?: '-'),
                        TextEntry::make('total_amount')
                            ->label('Total Tagihan')
                            ->weight('bold')
                            ->state(fn (Invoice $record): string => RupiahInput::format($record->total_amount)),
                        TextEntry::make('paid_amount')
                            ->label('Sudah Dibayar')
                            ->state(fn (Invoice $record): string => RupiahInput::format($record->paid_amount)),
                        TextEntry::make('balance_due')
                            ->label('Sisa Tagihan')
                            ->weight('bold')
                            ->color(fn (Invoice $record): string => (! $record->is_cancelled && $record->balance_due > 0) ? 'danger' : 'success')
                            ->state(fn (Invoice $record): string => RupiahInput::format(max(0, (float) $record->balance_due))),
                        TextEntry::make('notes')
                            ->label('Catatan')
                            ->columnSpanFull()
                            ->state(fn (Invoice $record): string => $record->notes ?: '-'),
                    ]),
                Section::make('Detail Barang & Riwayat Pembayaran')
                    ->icon('heroicon-o-queue-list')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        ViewEntry::make('items_and_payments')
                            ->hiddenLabel()
                            ->view('filament.invoices.items-and-payments'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $isSuperAdmin = Auth::user()?->role === 'super_admin';

        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Invoice $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('invoice_number')
                    ->label('No. Invoice')
                    ->icon('heroicon-o-document-text')
                    ->description(fn (Invoice $record): string => ($record->transaction_date ?? $record->created_at)?->format('d/m/Y') ?? '-')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->wrap(),
                TextColumn::make('customer_name')
                    ->label('Pelanggan')
                    ->icon('heroicon-o-user')
                    ->searchable(['customer_name', 'customer_phone'])
                    ->description(fn (Invoice $record): string => trim(implode(' · ', array_filter([
                        $record->customer_phone,
                        $record->fromStore?->name,
                    ]))) ?: '-')
                    ->wrap(),
                TextColumn::make('total_amount')
                    ->label('Tagihan')
                    ->state(fn (Invoice $record): string => RupiahInput::format($record->total_amount))
                    ->description(fn (Invoice $record): string => (! $record->is_cancelled && $record->balance_due > 0)
                        ? 'Sisa: '.RupiahInput::format($record->balance_due)
                        : 'Dibayar: '.RupiahInput::format($record->paid_amount))
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('payment_status')
                    ->label('Status')
                    ->badge()
                    ->icon(fn (Invoice $record): string => static::statusIcon($record))
                    ->state(fn (Invoice $record): string => static::statusLabel($record))
                    ->color(fn (Invoice $record): string => static::statusColor($record))
                    ->description(fn (Invoice $record): ?string => ($isSuperAdmin && static::hasBelowCatalogItem($record))
                        ? '⚠ Harga di bawah katalog'
                        : null),
            ])
            ->filters([
                SelectFilter::make('from_store_id')
                    ->label('Cabang')
                    ->options(fn () => Store::orderBy('name')->pluck('name', 'id'))
                    ->visible(fn (): bool => BranchScope::canViewAllStores()),
                SelectFilter::make('status_filter')
                    ->label('Status Pembayaran')
                    ->options([
                        'paid' => 'Lunas',
                        'partial' => 'Sebagian',
                        'unpaid' => 'Belum Bayar',
                        'cancelled' => 'Dibatalkan',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $val = $data['value'] ?? null;
                        if (! $val) {
                            return $query;
                        }

                        if ($val === 'cancelled') {
                            return $query->where('is_cancelled', true);
                        }

                        return $query->where('is_cancelled', false)->where('payment_status', $val);
                    }),
                Filter::make('tanggal')
                    ->label('Rentang Tanggal')
                    ->columns(2)
                    ->columnSpan(['default' => 1, 'sm' => 2])
                    ->form([
                        DatePicker::make('from')->label('Dari Tanggal'),
                        DatePicker::make('until')->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->where(function ($sub) use ($date) {
                                $sub->whereDate('transaction_date', '>=', $date)
                                    ->orWhere(fn ($s) => $s->whereNull('transaction_date')->whereDate('created_at', '>=', $date));
                            }))
                            ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->where(function ($sub) use ($date) {
                                $sub->whereDate('transaction_date', '<=', $date)
                                    ->orWhere(fn ($s) => $s->whereNull('transaction_date')->whereDate('created_at', '<=', $date));
                            }));
                    }),
                TernaryFilter::make('below_catalog')
                    ->label('Harga Di Bawah Katalog')
                    ->visible($isSuperAdmin)
                    ->queries(
                        true: fn (Builder $q) => $q->whereHas('items', fn (Builder $sub) => $sub->whereNotNull('catalog_price')->whereColumn('price', '<', 'catalog_price')),
                        false: fn (Builder $q) => $q->whereDoesntHave('items', fn (Builder $sub) => $sub->whereNotNull('catalog_price')->whereColumn('price', '<', 'catalog_price')),
                    ),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'view' => Pages\ViewInvoice::route('/{record}'),
        ];
    }

    public static function statusLabel(Invoice $record): string
    {
        if ($record->is_cancelled) {
            return 'Dibatalkan';
        }

        return match ($record->payment_status) {
            'paid' => 'Lunas',
            'partial' => 'Sebagian',
            default => 'Belum Bayar',
        };
    }

    public static function statusColor(Invoice $record): string
    {
        if ($record->is_cancelled) {
            return 'danger';
        }

        return match ($record->payment_status) {
            'paid' => 'success',
            'partial' => 'warning',
            default => 'danger',
        };
    }

    public static function statusIcon(Invoice $record): string
    {
        if ($record->is_cancelled) {
            return 'heroicon-m-x-circle';
        }

        return match ($record->payment_status) {
            'paid' => 'heroicon-m-check-circle',
            'partial' => 'heroicon-m-clock',
            default => 'heroicon-m-exclamation-circle',
        };
    }

    public static function hasBelowCatalogItem(Invoice $record): bool
    {
        return $record->items->contains(
            fn ($item): bool => $item->catalog_price !== null
                && (float) $item->catalog_price > 0
                && (float) $item->price < (float) $item->catalog_price
        );
    }

    /**
     * @return array<int, string>
     */
    public static function availableStockOptions(int $storeId): array
    {
        if (! $storeId) {
            return [];
        }

        $rows = Inventory::query()
            ->with(['productVariantSize.variant.product'])
            ->where('store_id', $storeId)
            ->where('qty', '>', 0)
            ->get();

        $options = [];
        foreach ($rows as $inv) {
            $size = $inv->productVariantSize;
            $variant = $size?->variant;
            $product = $variant?->product;
            if (! $size || ! $variant || ! $product) {
                continue;
            }

            $options[$size->id] = sprintf(
                '%s — %s (%s) | Stok: %s %s',
                $product->name,
                $variant->name,
                $size->size,
                QtyFormatter::format($inv->qty),
                QtyFormatter::normalizeUnit($size->unit),
            );
        }

        asort($options);

        return $options;
    }

    public static function parseRupiah(mixed $value): float
    {
        return RupiahInput::parse($value);
    }

    /**
     * Normalize a Filament FileUpload state (string or single-element array) into a clean storage path.
     */
    public static function normalizeUploadedPath(mixed $raw): ?string
    {
        if (is_array($raw)) {
            $raw = reset($raw) ?: null;
        }

        $trimmed = trim((string) $raw);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $items
     */
    public static function calculateItemsTotal(array $items): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $qty = QtyFormatter::parse($item['qty'] ?? 0);
            $price = static::parseRupiah($item['price'] ?? 0);
            $total += $qty * $price;
        }

        return round($total, 2);
    }
}
