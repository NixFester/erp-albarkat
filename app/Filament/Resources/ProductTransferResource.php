<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductTransferResource\Pages;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Filament\Support\RupiahInput;
use App\Models\Inventory;
use App\Models\PaymentMethod;
use App\Models\ProductTransfer;
use App\Models\ProductVariantSize;
use App\Models\Store;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class ProductTransferResource extends Resource
{
    protected static ?string $model = ProductTransfer::class;

    protected static string | UnitEnum | null $navigationGroup = 'Gudang';

    protected static ?string $navigationLabel = 'Transfer & Stok';

    protected static ?string $modelLabel = 'Transfer Stok';

    protected static ?string $pluralModelLabel = 'Transfer & Stok';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['fromStore', 'toStore', 'user', 'confirmedBy', 'cancelledBy', 'items.product', 'items.productVariant', 'items.productVariantSize', 'payments.paymentMethod', 'invoice']);

        $effectiveStoreId = BranchScope::effectiveStoreId();
        if ($effectiveStoreId) {
            $query->where(function (Builder $q) use ($effectiveStoreId) {
                $q->where('from_store_id', $effectiveStoreId)
                    ->orWhere('to_store_id', $effectiveStoreId);
            });
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Jenis Transaksi Stok')
                    ->icon('heroicon-o-arrows-right-left')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Radio::make('mode')
                            ->label('Pilih Jenis Transfer')
                            ->options(function (): array {
                                if (Auth::user()?->role === 'admin_toko') {
                                    return [
                                        'out_store' => 'Barang Keluar — Transfer Antar Cabang / ke Pusat',
                                    ];
                                }

                                return [
                                    'out_store' => 'Barang Keluar — Transfer Antar Cabang / ke Pusat',
                                    'out_customer' => 'Barang Keluar — Kirim ke Pelanggan',
                                    'in_supplier' => 'Barang Masuk — dari Supplier',
                                ];
                            })
                            ->default('out_store')
                            ->required()
                            ->live()
                            ->columns(1)
                            ->afterStateUpdated(fn (Set $set) => $set('items', [['product_variant_size_id' => null, 'qty' => 1, 'unit' => 'Pcs']])),
                        DatePicker::make('transaction_date')
                            ->label('Tanggal Transaksi')
                            ->default(now()->toDateString())
                            ->maxDate(now()->toDateString())
                            ->required(),
                    ]),

                Section::make('Cabang & Pihak Terkait')
                    ->icon('heroicon-o-building-storefront')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Select::make('from_store_id')
                            ->label('Dari Cabang / Gudang Asal')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->default(fn () => BranchScope::defaultStoreId())
                            ->disabled(fn (): bool => ! BranchScope::canViewAllStores())
                            ->dehydrated()
                            ->visible(fn (Get $get): bool => in_array($get('mode'), ['out_store', 'out_customer'], true))
                            ->required(fn (Get $get): bool => in_array($get('mode'), ['out_store', 'out_customer'], true))
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('items', [['product_variant_size_id' => null, 'qty' => 1, 'unit' => 'Pcs']])),

                        Select::make('to_store_id')
                            ->label(fn (Get $get): string => $get('mode') === 'in_supplier' ? 'Masuk ke Cabang / Gudang' : 'Ke Cabang Tujuan')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->default(fn (Get $get) => $get('mode') === 'in_supplier' ? BranchScope::defaultStoreId() : null)
                            ->visible(fn (Get $get): bool => in_array($get('mode'), ['out_store', 'in_supplier'], true))
                            ->required(fn (Get $get): bool => in_array($get('mode'), ['out_store', 'in_supplier'], true))
                            ->different('from_store_id'),

                        TextInput::make('supplier_name')
                            ->label('Nama Supplier')
                            ->placeholder('Contoh: PT Karpet Nusantara')
                            ->visible(fn (Get $get): bool => $get('mode') === 'in_supplier')
                            ->maxLength(255),

                        TextInput::make('customer_name')
                            ->label('Nama Pelanggan')
                            ->visible(fn (Get $get): bool => $get('mode') === 'out_customer')
                            ->required(fn (Get $get): bool => $get('mode') === 'out_customer')
                            ->maxLength(255),

                        TextInput::make('customer_phone')
                            ->label('No. Telepon / WhatsApp')
                            ->visible(fn (Get $get): bool => $get('mode') === 'out_customer')
                            ->maxLength(30),

                        Textarea::make('customer_address')
                            ->label('Alamat Pengiriman')
                            ->rows(2)
                            ->visible(fn (Get $get): bool => $get('mode') === 'out_customer'),
                    ]),

                Section::make('Daftar Karpet')
                    ->icon('heroicon-o-cube')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Repeater::make('items')
                            ->label('Barang')
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('Tambah Karpet')
                            ->columnSpanFull()
                            ->columns(1)
                            ->schema([
                                Select::make('product_variant_size_id')
                                    ->label('Karpet & Ukuran')
                                    ->searchable()
                                    ->required()
                                    ->options(function (Get $get): array {
                                        $mode = $get('../../mode');
                                        if ($mode === 'in_supplier') {
                                            return static::allCatalogOptions();
                                        }

                                        $storeId = (int) ($get('../../from_store_id') ?: BranchScope::defaultStoreId());

                                        return InvoiceResource::availableStockOptions($storeId);
                                    })
                                    ->live()
                                    ->afterStateUpdated(function (?string $state, Set $set): void {
                                        if (! $state) {
                                            $set('unit', 'Pcs');

                                            return;
                                        }

                                        $size = ProductVariantSize::find($state);
                                        $set('unit', QtyFormatter::normalizeUnit($size?->unit));
                                    }),
                                TextInput::make('qty')
                                    ->label('Jumlah (Qty)')
                                    ->numeric()
                                    ->step('0.01')
                                    ->minValue(0.01)
                                    ->default(1)
                                    ->required(),
                                Select::make('unit')
                                    ->label('Satuan')
                                    ->options(QtyFormatter::UNIT_OPTIONS)
                                    ->default('Pcs')
                                    ->required(),
                            ]),
                    ]),

                Section::make('Catatan Pembayaran / Termin Supplier (Opsional)')
                    ->icon('heroicon-o-banknotes')
                    ->columnSpanFull()
                    ->columns(1)
                    ->visible(fn (Get $get): bool => $get('mode') === 'in_supplier')
                    ->schema([
                        Repeater::make('payment_links')
                            ->label('Riwayat Pembayaran / Termin Supplier')
                            ->defaultItems(0)
                            ->addActionLabel('Tambah Catatan Pembayaran')
                            ->columnSpanFull()
                            ->columns(1)
                            ->schema([
                                Select::make('payment_method_id')
                                    ->label('Metode Pembayaran')
                                    ->placeholder('Pilih metode (QRIS, Transfer, Cash, dll.)')
                                    ->options(fn () => PaymentMethod::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                                    ->searchable(),
                                RupiahInput::make('amount', 'Nominal Pembayaran (Opsional)')
                                    ->helperText('Bisa dikosongkan.'),
                                TextInput::make('notes')
                                    ->label('Catatan Pembayaran (Opsional)')
                                    ->placeholder('Contoh: Bayar termin 1 via QRIS / DP 50%')
                                    ->maxLength(500),
                                TextInput::make('link')
                                    ->label('Link Bukti Pembayaran / Referensi (Opsional)')
                                    ->placeholder('https://... (bisa dikosongkan)')
                                    ->maxLength(2048),
                            ]),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Ringkasan Transfer')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                    ->compact()
                    ->schema([
                        TextEntry::make('transnumber')
                            ->label('No. Transfer / Surat Jalan')
                            ->weight('bold')
                            ->copyable(),
                        TextEntry::make('type')
                            ->label('Jenis')
                            ->badge()
                            ->state(fn (ProductTransfer $record): string => $record->type === 'in' ? 'Barang Masuk (IN)' : 'Barang Keluar (OUT)')
                            ->color(fn (ProductTransfer $record): string => $record->type === 'in' ? 'success' : 'warning'),
                        TextEntry::make('status')
                            ->label('Status Pengiriman')
                            ->badge()
                            ->state(fn (ProductTransfer $record): string => static::statusLabel($record))
                            ->color(fn (ProductTransfer $record): string => static::statusColor($record)),
                        TextEntry::make('transaction_date')
                            ->label('Tanggal')
                            ->state(fn (ProductTransfer $record): string => ($record->transaction_date ?? $record->created_at)?->translatedFormat('d F Y') ?? '-'),
                        TextEntry::make('fromStore.name')
                            ->label('Dari Cabang')
                            ->state(fn (ProductTransfer $record): string => $record->fromStore?->name ?: ($record->type === 'in' ? 'Supplier Luar' : '-')),
                        TextEntry::make('tujuan')
                            ->label('Tujuan / Supplier')
                            ->state(function (ProductTransfer $record): string {
                                if ($record->type === 'in') {
                                    $store = $record->toStore?->name ?? '-';
                                    return $record->supplier_name ? "{$record->supplier_name} → {$store}" : $store;
                                }

                                if ($record->destination_type === 'store') {
                                    return $record->toStore?->name ?? '-';
                                }

                                return $record->customer_name ?: 'Pelanggan';
                            }),
                        TextEntry::make('user.name')
                            ->label('Dicatat Oleh')
                            ->state(fn (ProductTransfer $record): string => $record->user?->name ?: '-'),
                        TextEntry::make('confirmedBy.name')
                            ->label('Dikonfirmasi Oleh')
                            ->visible(fn (ProductTransfer $record): bool => filled($record->confirmed_by))
                            ->state(fn (ProductTransfer $record): string => trim(($record->confirmedBy?->name ?: '-') . ($record->confirmed_at ? ' (' . $record->confirmed_at->format('d/m/Y H:i') . ')' : ''))),
                        TextEntry::make('cancelledBy.name')
                            ->label('Dibatalkan Oleh')
                            ->visible(fn (ProductTransfer $record): bool => filled($record->cancelled_by))
                            ->state(fn (ProductTransfer $record): string => trim(($record->cancelledBy?->name ?: '-') . ($record->cancelled_at ? ' (' . $record->cancelled_at->format('d/m/Y H:i') . ')' : ''))),
                        TextEntry::make('customer_address')
                            ->label('Alamat / Info Pelanggan')
                            ->columnSpanFull()
                            ->visible(fn (ProductTransfer $record): bool => $record->destination_type === 'customer')
                            ->state(fn (ProductTransfer $record): string => trim(($record->customer_phone ? $record->customer_phone . ' — ' : '') . ($record->customer_address ?: '-')) ?: '-'),
                    ]),

                Section::make('Detail Barang & Catatan Pembayaran')
                    ->icon('heroicon-o-queue-list')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        ViewEntry::make('transfer_details')
                            ->hiddenLabel()
                            ->view('filament.transfers.transfer-details'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (ProductTransfer $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('transnumber')
                    ->label('No. Transfer')
                    ->icon('heroicon-o-document-duplicate')
                    ->description(fn (ProductTransfer $record): string => ($record->transaction_date ?? $record->created_at)?->format('d/m/Y') ?? '-')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->wrap(false),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->icon(fn (ProductTransfer $record): string => $record->type === 'in' ? 'heroicon-m-arrow-down-tray' : 'heroicon-m-truck')
                    ->state(fn (ProductTransfer $record): string => $record->type === 'in' ? 'Masuk' : 'Keluar')
                    ->color(fn (ProductTransfer $record): string => $record->type === 'in' ? 'success' : 'warning'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (ProductTransfer $record): string => static::shortStatusLabel($record))
                    ->color(fn (ProductTransfer $record): string => static::statusColor($record)),
                TextColumn::make('destination_label')
                    ->label('Rute / Pihak Terkait')
                    ->icon('heroicon-o-building-storefront')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search) {
                            $q->where('customer_name', 'like', "%{$search}%")
                                ->orWhere('supplier_name', 'like', "%{$search}%")
                                ->orWhereHas('fromStore', fn (Builder $s) => $s->where('name', 'like', "%{$search}%"))
                                ->orWhereHas('toStore', fn (Builder $s) => $s->where('name', 'like', "%{$search}%"));
                        });
                    })
                    ->state(function (ProductTransfer $record): string {
                        if ($record->type === 'in') {
                            $from = $record->supplier_name ?: 'Supplier';
                            $to = $record->toStore?->name ?? '-';

                            return "{$from} → {$to}";
                        }

                        $from = $record->fromStore?->name ?? '-';
                        $to = $record->destination_type === 'store'
                            ? ($record->toStore?->name ?? '-')
                            : ($record->customer_name ?: 'Pelanggan');

                        return "{$from} → {$to}";
                    }),
                TextColumn::make('total_qty')
                    ->label('Total Qty')
                    ->icon('heroicon-o-cube')
                    ->state(fn (ProductTransfer $record): string => QtyFormatter::summarizeUnits($record->items))
                    ->description(fn (ProductTransfer $record): string => 'Oleh: ' . ($record->user?->name ?? '-')),
            ]);
    }

    public static function statusLabel(ProductTransfer $record): string
    {
        return match ($record->status ?? 'completed') {
            'pending' => 'Menunggu Konfirmasi',
            'cancelled' => 'Dibatalkan',
            default => 'Diterima',
        };
    }

    public static function shortStatusLabel(ProductTransfer $record): string
    {
        return match ($record->status ?? 'completed') {
            'pending' => 'Menunggu',
            'cancelled' => 'Batal',
            default => 'Diterima',
        };
    }

    public static function statusColor(ProductTransfer $record): string
    {
        return match ($record->status ?? 'completed') {
            'pending' => 'warning',
            'cancelled' => 'danger',
            default => 'success',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProductTransfers::route('/'),
            'create' => Pages\CreateProductTransfer::route('/create'),
            'view' => Pages\ViewProductTransfer::route('/{record}'),
            'edit' => Pages\EditProductTransfer::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function allCatalogOptions(): array
    {
        $sizes = ProductVariantSize::with('variant.product')->get();
        $options = [];
        foreach ($sizes as $size) {
            $variant = $size->variant;
            $product = $variant?->product;
            if (! $variant || ! $product) {
                continue;
            }

            $options[$size->id] = sprintf(
                '%s — %s (%s) [%s]',
                $product->name,
                $variant->name,
                $size->size,
                QtyFormatter::normalizeUnit($size->unit),
            );
        }

        asort($options);

        return $options;
    }
}
