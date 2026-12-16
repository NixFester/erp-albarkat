<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierPurchaseResource\Pages;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Filament\Support\RupiahInput;
use App\Models\ProductTransfer;
use App\Models\ProductVariantSize;
use App\Models\Store;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class SupplierPurchaseResource extends Resource
{
    protected static ?string $model = ProductTransfer::class;

    protected static ?string $slug = 'pembelian-barang';

    protected static string | UnitEnum | null $navigationGroup = 'Gudang';

    protected static ?string $navigationLabel = 'Beli dari Supplier';

    protected static ?string $modelLabel = 'Beli dari Supplier';

    protected static ?string $pluralModelLabel = 'Beli dari Supplier';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        return in_array(Auth::user()?->role, ['super_admin', 'admin_gudang', 'admin_toko', 'admin_acc'], true);
    }

    public static function canCreate(): bool
    {
        return in_array(Auth::user()?->role, ['super_admin', 'admin_gudang', 'admin_toko', 'admin_acc'], true);
    }

    public static function canView(Model $record): bool
    {
        if (! static::canViewAny()) {
            return false;
        }

        if (BranchScope::canViewAllStores()) {
            return true;
        }

        $effectiveStoreId = BranchScope::effectiveStoreId();

        return $effectiveStoreId === null || (int) $record->to_store_id === $effectiveStoreId;
    }

    public static function canEdit(Model $record): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ($user->role === 'super_admin') {
            return true;
        }

        if ($user->role === 'admin_acc') {
            return (bool) $user->store?->is_main;
        }

        if ($user->role === 'admin_gudang') {
            return (bool) $user->store?->is_main
                || ($user->store_id !== null && (int) $user->store_id === (int) $record->to_store_id);
        }

        if ($user->role === 'admin_toko') {
            return $user->store_id !== null && (int) $user->store_id === (int) $record->to_store_id;
        }

        return false;
    }

    public static function canDelete(Model $record): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ($user->role === 'super_admin') {
            return true;
        }

        if ($user->role !== 'admin_gudang') {
            return false;
        }

        return (bool) $user->store?->is_main
            || ($user->store_id !== null && (int) $user->store_id === (int) $record->to_store_id);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('type', 'in')
            ->with([
                'toStore',
                'user',
                'items.product',
                'items.productVariant',
                'items.productVariantSize',
                'payments.paymentMethod',
                'pendingPayment',
            ]);

        $effectiveStoreId = BranchScope::effectiveStoreId();
        if ($effectiveStoreId) {
            $query->where('to_store_id', $effectiveStoreId);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Pembelian & Supplier')
                    ->icon('heroicon-o-building-storefront')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Select::make('to_store_id')
                            ->label('Masuk ke Cabang / Gudang')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->default(fn () => BranchScope::defaultStoreId())
                            ->disabled(fn (): bool => ! BranchScope::canViewAllStores())
                            ->dehydrated()
                            ->required(),
                        DatePicker::make('transaction_date')
                            ->label('Tanggal Pembelian')
                            ->default(now()->toDateString())
                            ->maxDate(now()->toDateString())
                            ->required(),
                        TextInput::make('supplier_name')
                            ->label('Nama Supplier')
                            ->placeholder('Contoh: PT Karpet Persia Raya')
                            ->required()
                            ->maxLength(255),
                    ]),

                Section::make('Daftar Karpet yang Dibeli')
                    ->icon('heroicon-o-cube')
                    ->columnSpanFull()
                    ->columns(1)
                    ->headerActions([
                        Action::make('tambah_karpet_baru')
                            ->label('+ Tambah Karpet / Merk Baru')
                            ->icon('heroicon-o-plus-circle')
                            ->color('primary')
                            ->visible(fn ($livewire): bool => $livewire instanceof Pages\CreateSupplierPurchase)
                            ->action(function ($livewire): void {
                                if ($livewire instanceof Pages\CreateSupplierPurchase) {
                                    $livewire->goToCreateProduct();
                                }
                            }),
                    ])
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
                                    ->options(fn (): array => ProductTransferResource::allCatalogOptions())
                                    ->hintAction(
                                        Action::make('tambah_karpet_baris')
                                            ->label('+ Tambah Karpet / Merk Baru')
                                            ->icon('heroicon-o-plus-circle')
                                            ->color('primary')
                                            ->visible(fn ($livewire): bool => $livewire instanceof Pages\CreateSupplierPurchase)
                                            ->action(function ($component, $livewire): void {
                                                if (! ($livewire instanceof Pages\CreateSupplierPurchase)) {
                                                    return;
                                                }

                                                $itemKey = null;
                                                if (preg_match('/items\.([^.]+)\./', (string) $component->getStatePath(), $matches)) {
                                                    $itemKey = $matches[1];
                                                }

                                                $livewire->goToCreateProduct($itemKey);
                                            })
                                    )
                                    ->live()
                                    ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                                        if (! $state) {
                                            $set('unit', 'Pcs');
                                            $set('unit_price', null);
                                            static::syncPaymentAmountFromItems($get, $set);

                                            return;
                                        }

                                        $size = ProductVariantSize::find($state);
                                        $set('unit', QtyFormatter::normalizeUnit($size?->unit));

                                        if (ProductResource::canViewCostPrice() && $size?->cost_price !== null && (float) $size->cost_price > 0) {
                                            $set('unit_price', number_format((float) $size->cost_price, 0, ',', '.'));
                                        } else {
                                            $set('unit_price', null);
                                        }

                                        static::syncPaymentAmountFromItems($get, $set);
                                    }),
                                TextInput::make('qty')
                                    ->label('Jumlah (Qty)')
                                    ->numeric()
                                    ->step('0.01')
                                    ->minValue(0.01)
                                    ->default(1)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => static::syncPaymentAmountFromItems($get, $set)),
                                Select::make('unit')
                                    ->label('Satuan')
                                    ->options(QtyFormatter::UNIT_OPTIONS)
                                    ->default('Pcs')
                                    ->required(),
                                RupiahInput::make('unit_price', 'Harga Satuan (Harga Beli)')
                                    ->helperText('Opsional. Jika harga pokoknya masih sama dengan yang ada di data maka tidak perlu diisi')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => static::syncPaymentAmountFromItems($get, $set)),
                                TextEntry::make('line_subtotal')
                                    ->label('Subtotal Barang')
                                    ->state(function (Get $get): string {
                                        $qty = QtyFormatter::parse($get('qty'));
                                        $unitPrice = InvoiceResource::parseRupiah($get('unit_price'));

                                        return RupiahInput::format(round($qty * $unitPrice, 2));
                                    }),
                            ]),
                    ]),

                Section::make('Pembayaran Pembelian Supplier')
                    ->icon('heroicon-o-banknotes')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextEntry::make('computed_purchase_total')
                            ->label('Total Harga Barang')
                            ->weight('bold')
                            ->state(fn (Get $get): string => RupiahInput::format(static::calculateItemsTotal($get('items') ?? []))),
                        Radio::make('payment_status')
                            ->label('Pembayaran Melalui')
                            ->options([
                                'cash' => 'Cash',
                                'transfer' => 'Transfer',
                                'qris' => 'QRIS',
                                'unpaid' => 'Belum Bayar (Masuk ke Menu Utang)',
                            ])
                            ->default('cash')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                $total = static::calculateItemsTotal($get('items') ?? []);
                                if ($total > 0 && ($state === 'unpaid' || blank($get('payment_amount')))) {
                                    $set('payment_amount', number_format($total, 0, ',', '.'));
                                }
                            })
                            ->columns(1),
                        RupiahInput::make('payment_amount', 'Nominal Pembayaran / Utang')
                            ->label(fn (Get $get): string => $get('payment_status') === 'unpaid' ? 'Nominal Utang' : 'Nominal Dibayar Sekarang')
                            ->required(fn (Get $get): bool => $get('payment_status') === 'unpaid' && static::calculateItemsTotal($get('items') ?? []) <= 0)
                            ->disabled(fn (Get $get): bool => $get('payment_status') === 'unpaid' && static::calculateItemsTotal($get('items') ?? []) > 0)
                            ->dehydrated()
                            ->live(onBlur: true)
                            ->helperText(function (Get $get): string {
                                $itemsTotal = static::calculateItemsTotal($get('items') ?? []);
                                if ($get('payment_status') === 'unpaid') {
                                    return $itemsTotal > 0
                                        ? 'Otomatis mengikuti Total Harga Barang agar nilai utang selalu sesuai dengan total pembelian.'
                                        : 'Wajib diisi karena Harga Satuan barang belum diisi. Otomatis masuk ke menu Keuangan → Utang.';
                                }

                                return $itemsTotal > 0
                                    ? 'Isi sesuai Total Harga Barang untuk langsung lunas, atau isi lebih kecil (DP/bayar sebagian) maka selisihnya otomatis masuk ke menu Keuangan → Utang.'
                                    : 'Nominal ini otomatis masuk ke Uang Keluar & Laporan Kas Bulanan (bisa dikosongkan).';
                            }),
                        TextEntry::make('remaining_utang_preview')
                            ->label('Sisa Utang yang Masuk ke Keuangan → Utang')
                            ->weight('bold')
                            ->color('warning')
                            ->visible(function (Get $get): bool {
                                $itemsTotal = static::calculateItemsTotal($get('items') ?? []);
                                if ($itemsTotal <= 0) {
                                    return false;
                                }

                                if ($get('payment_status') === 'unpaid') {
                                    return true;
                                }

                                $paid = InvoiceResource::parseRupiah($get('payment_amount'));

                                return $paid > 0 && $paid < $itemsTotal;
                            })
                            ->state(function (Get $get): string {
                                $itemsTotal = static::calculateItemsTotal($get('items') ?? []);
                                if ($get('payment_status') === 'unpaid') {
                                    return RupiahInput::format($itemsTotal);
                                }

                                $paid = InvoiceResource::parseRupiah($get('payment_amount'));

                                return RupiahInput::format(round(max(0.0, $itemsTotal - $paid), 2));
                            }),
                        TextInput::make('payment_notes')
                            ->label('Catatan Pembayaran (Opsional)')
                            ->placeholder('Contoh: Bayar via QRIS BCA / Jatuh tempo 30 hari')
                            ->maxLength(500),
                        FileUpload::make('payment_link')
                            ->label('Foto Bukti Pembayaran / Nota (Opsional)')
                            ->helperText('Unggah foto struk/nota pembayaran (bisa dikosongkan).')
                            ->disk('public')
                            ->directory('transfers/payments')
                            ->image()
                            ->maxSize(4096),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Ringkasan Pembelian Supplier')
                    ->icon('heroicon-o-shopping-cart')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                    ->compact()
                    ->schema([
                        TextEntry::make('transnumber')
                            ->label('No. Pembelian / Barang Masuk')
                            ->weight('bold')
                            ->copyable(),
                        TextEntry::make('transaction_date')
                            ->label('Tanggal Pembelian')
                            ->state(fn (ProductTransfer $record): string => ($record->transaction_date ?? $record->created_at)?->translatedFormat('d F Y') ?? '-'),
                        TextEntry::make('payment_status')
                            ->label('Status Pembayaran')
                            ->badge()
                            ->state(fn (ProductTransfer $record): string => static::paymentStatusLabel($record))
                            ->color(fn (ProductTransfer $record): string => static::paymentStatusColor($record)),
                        TextEntry::make('toStore.name')
                            ->label('Masuk ke Cabang / Gudang')
                            ->state(fn (ProductTransfer $record): string => $record->toStore?->name ?? '-'),
                        TextEntry::make('supplier_name')
                            ->label('Nama Supplier')
                            ->state(fn (ProductTransfer $record): string => $record->supplier_name ?: '-'),
                        TextEntry::make('user.name')
                            ->label('Dicatat Oleh')
                            ->state(fn (ProductTransfer $record): string => $record->user?->name ?: '-'),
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
                    ->label('No. Pembelian')
                    ->icon('heroicon-o-document-text')
                    ->description(fn (ProductTransfer $record): string => ($record->transaction_date ?? $record->created_at)?->format('d/m/Y') ?? '-')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->wrap(false),
                TextColumn::make('supplier_name')
                    ->label('Supplier & Cabang')
                    ->icon('heroicon-o-building-storefront')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search) {
                            $q->where('supplier_name', 'like', "%{$search}%")
                                ->orWhereHas('toStore', fn (Builder $s) => $s->where('name', 'like', "%{$search}%"));
                        });
                    })
                    ->state(fn (ProductTransfer $record): string => $record->supplier_name ?: 'Supplier')
                    ->description(fn (ProductTransfer $record): string => $record->toStore?->name ?? '-')
                    ->wrap(),
                TextColumn::make('payment_status')
                    ->label('Pembayaran')
                    ->badge()
                    ->state(fn (ProductTransfer $record): string => static::paymentStatusLabel($record))
                    ->description(fn (ProductTransfer $record): ?string => static::formattedPurchaseTotal($record))
                    ->color(fn (ProductTransfer $record): string => static::paymentStatusColor($record)),
                TextColumn::make('total_qty')
                    ->label('Total Qty')
                    ->icon('heroicon-o-cube')
                    ->state(fn (ProductTransfer $record): string => QtyFormatter::summarizeUnits($record->items))
                    ->description(fn (ProductTransfer $record): string => 'Oleh: ' . ($record->user?->name ?? '-')),
            ])
            ->filters([
                SelectFilter::make('to_store_id')
                    ->label('Cabang Tujuan')
                    ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                    ->visible(fn (): bool => BranchScope::canViewAllStores()),
                SelectFilter::make('payment_status')
                    ->label('Status Pembayaran')
                    ->options([
                        'cash' => 'Cash',
                        'transfer' => 'Transfer',
                        'qris' => 'QRIS',
                        'unpaid' => 'Belum Bayar (Utang)',
                    ]),
            ]);
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $items
     */
    public static function calculateItemsTotal(array $items): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $qty = QtyFormatter::parse($item['qty'] ?? 0);
            $unitPrice = InvoiceResource::parseRupiah($item['unit_price'] ?? 0);
            $total += round($qty * $unitPrice, 2);
        }

        return round($total, 2);
    }

    public static function syncPaymentAmountFromItems(Get $get, Set $set, bool $fromItemContext = true): void
    {
        $items = $get($fromItemContext ? '../../items' : 'items') ?? [];
        $total = static::calculateItemsTotal(is_array($items) ? $items : []);

        if ($total > 0) {
            $set(
                $fromItemContext ? '../../payment_amount' : 'payment_amount',
                number_format($total, 0, ',', '.'),
            );
        }
    }

    public static function formattedPurchaseTotal(ProductTransfer $record): ?string
    {
        if ($record->payment_status === 'unpaid' && $record->pendingPayment && (float) $record->pendingPayment->amount > 0) {
            return 'Sisa Utang: ' . RupiahInput::format($record->pendingPayment->amount);
        }

        $paidTotal = (float) $record->payments->sum(fn ($p) => (float) ($p->amount ?? 0));
        if ($paidTotal > 0) {
            return RupiahInput::format($paidTotal);
        }

        $utangTotal = (float) ($record->pendingPayment?->amount ?? 0);
        if ($utangTotal > 0) {
            return RupiahInput::format($utangTotal);
        }

        $itemsTotal = (float) $record->items->sum(
            fn ($item) => round((float) $item->qty * (float) ($item->unit_price ?? 0), 2)
        );

        return $itemsTotal > 0 ? RupiahInput::format($itemsTotal) : null;
    }

    public static function paymentStatusLabel(ProductTransfer $record): string
    {
        if ($record->payment_status === 'unpaid') {
            return $record->payments->isNotEmpty() ? 'Belum Lunas (Cicilan)' : 'Belum Bayar (Utang)';
        }

        return match ($record->payment_status) {
            'cash' => 'Cash',
            'transfer' => 'Transfer',
            'qris' => 'QRIS',
            default => $record->payments->isNotEmpty() ? 'Tercatat' : '-',
        };
    }

    public static function paymentStatusColor(ProductTransfer $record): string
    {
        if ($record->payment_status === 'unpaid') {
            return $record->payments->isNotEmpty() ? 'warning' : 'danger';
        }

        return match ($record->payment_status) {
            'cash', 'transfer', 'qris' => 'success',
            default => 'gray',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSupplierPurchases::route('/'),
            'create' => Pages\CreateSupplierPurchase::route('/create'),
            'view' => Pages\ViewSupplierPurchase::route('/{record}'),
            'edit' => Pages\EditSupplierPurchase::route('/{record}/edit'),
        ];
    }
}
