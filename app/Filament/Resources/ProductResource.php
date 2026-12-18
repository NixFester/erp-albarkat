<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Filament\Support\RupiahInput;
use App\Models\Product;
use App\Models\ProductVariantSize;
use App\Models\Store;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|UnitEnum|null $navigationGroup = 'Gudang';

    protected static ?string $navigationLabel = 'Master Karpet';

    protected static ?string $modelLabel = 'Karpet';

    protected static ?string $pluralModelLabel = 'Master Karpet';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 1;

    public static function canViewAllStoreStocks(?User $user = null): bool
    {
        return ($user ?? Auth::user())?->role === 'super_admin';
    }

    public static function canViewCostPrice(?User $user = null): bool
    {
        return in_array(($user ?? Auth::user())?->role, ['super_admin', 'admin_gudang', 'admin_toko', 'admin_acc'], true);
    }

    public static function canInputInitialStock(mixed $livewire = null, ?User $user = null): bool
    {
        if (! ($livewire instanceof Pages\CreateProduct)) {
            return false;
        }

        if ($livewire->fromPurchase) {
            return false;
        }

        return in_array(($user ?? Auth::user())?->role, ['super_admin', 'admin_gudang', 'admin_toko'], true);
    }

    public static function canCreateFromPurchase(?User $user = null): bool
    {
        return ($user ?? Auth::user())?->role === 'admin_acc'
            && session()->has('supplier_purchase_draft');
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        if (static::canCreateFromPurchase()) {
            return Response::allow();
        }

        return parent::getCreateAuthorizationResponse();
    }

    public static function canCreate(): bool
    {
        return static::getCreateAuthorizationResponse()->allowed();
    }

    public static function scopedStoreId(?User $user = null): ?int
    {
        $user = $user ?? Auth::user();
        if (! $user || static::canViewAllStoreStocks($user)) {
            return null;
        }

        return $user->store_id ? (int) $user->store_id : BranchScope::defaultStoreId($user);
    }

    public static function getEloquentQuery(): Builder
    {
        $scopedStoreId = static::scopedStoreId();

        return parent::getEloquentQuery()
            ->with([
                'variants.sizes.inventory' => function ($q) use ($scopedStoreId) {
                    if ($scopedStoreId !== null) {
                        $q->where('store_id', $scopedStoreId);
                    }
                },
                'variants.sizes.inventory.store',
            ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Merk Karpet')
                    ->icon('heroicon-o-cube')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextEntry::make('existing_brand_notice')
                            ->label('Mode Edit Merk Terdaftar')
                            ->color('warning')
                            ->weight('bold')
                            ->visible(fn ($livewire): bool => $livewire instanceof Pages\CreateProduct && $livewire->existingProductId !== null)
                            ->state(fn ($livewire): string => $livewire instanceof Pages\CreateProduct
                                ? "Merk \"{$livewire->duplicateProductName}\" sudah ada di database. Detail varian & ukuran sudah diisi otomatis — Anda dapat memperbarui atau menambah varian/ukuran baru lalu simpan."
                                : ''),
                        TextInput::make('name')
                            ->label('Nama / Merk Karpet')
                            ->prefixIcon('heroicon-o-tag')
                            ->placeholder('Contoh: Karpet Turki Al-Aqsa')
                            ->helperText(fn ($livewire): ?string => $livewire instanceof Pages\CreateProduct
                                ? 'Nama merk dicek otomatis (tidak membedakan huruf besar/kecil). Jika sudah terdaftar, sistem akan menawarkan untuk mengisi detailnya secara otomatis.'
                                : null)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, $livewire): void {
                                if ($livewire instanceof Pages\CreateProduct) {
                                    $livewire->checkDuplicateBrand($state);
                                }
                            })
                            ->required()
                            ->maxLength(255),
                        Select::make('stock_store_id')
                            ->label('Cabang / Gudang Tujuan Stok')
                            ->prefixIcon('heroicon-o-building-storefront')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->default(fn () => static::scopedStoreId() ?? BranchScope::defaultStoreId())
                            ->disabled(fn (): bool => ! static::canViewAllStoreStocks())
                            ->dehydrated()
                            ->required(fn ($livewire): bool => static::canInputInitialStock($livewire))
                            ->visible(fn ($livewire): bool => static::canInputInitialStock($livewire))
                            ->helperText(fn (): string => static::canViewAllStoreStocks()
                                ? 'Pilih cabang atau gudang tempat stok awal karpet ini dimasukkan.'
                                : 'Stok awal otomatis dimasukkan ke cabang/gudang Anda.'),
                    ]),

                Section::make('Varian & Ukuran Karpet')
                    ->icon('heroicon-o-squares-2x2')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Repeater::make('variants')
                            ->label('Daftar Varian')
                            ->relationship()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('Tambah Varian')
                            ->columnSpanFull()
                            ->columns(1)
                            ->deleteAction(fn (Action $action) => $action->hidden(function (array $arguments, $livewire): bool {
                                if (! ($livewire instanceof Pages\CreateProduct) || $livewire->existingProductId === null) {
                                    return false;
                                }

                                if (in_array(Auth::user()?->role, ['super_admin', 'admin_gudang'], true)) {
                                    return false;
                                }

                                return str_starts_with((string) ($arguments['item'] ?? ''), 'record-');
                            }))
                            ->schema([
                                TextInput::make('name')
                                    ->label('Nama Varian / Motif')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('ketebalan')
                                    ->label('Ketebalan (Opsional)')
                                    ->placeholder('Contoh: 14 mm')
                                    ->maxLength(100),
                                FileUpload::make('image')
                                    ->label('Foto Karpet (Opsional)')
                                    ->disk('public')
                                    ->directory('products/variants')
                                    ->image()
                                    ->maxSize(4096),
                                Repeater::make('sizes')
                                    ->label(fn ($livewire): string => static::canInputInitialStock($livewire)
                                        ? 'Ukuran, Satuan, Jumlah (Qty) & Harga Pokok'
                                        : 'Ukuran, Satuan & Harga Pokok')
                                    ->relationship()
                                    ->minItems(1)
                                    ->defaultItems(1)
                                    ->addActionLabel('Tambah Ukuran')
                                    ->columnSpanFull()
                                    ->columns(1)
                                    ->afterCreate(function (array $data, Model $record, $livewire): void {
                                        if ($livewire instanceof Pages\CreateProduct && $record instanceof ProductVariantSize) {
                                            $livewire->applyInitialStock($record, $data['initial_qty'] ?? null);
                                        }
                                    })
                                    ->afterUpdate(function (array $data, Model $record, $livewire): void {
                                        if ($livewire instanceof Pages\CreateProduct && $record instanceof ProductVariantSize) {
                                            $livewire->applyInitialStock($record, $data['initial_qty'] ?? null);
                                        }
                                    })
                                    ->deleteAction(fn (Action $action) => $action->hidden(function (array $arguments, $livewire): bool {
                                        if (! ($livewire instanceof Pages\CreateProduct) || $livewire->existingProductId === null) {
                                            return false;
                                        }

                                        if (in_array(Auth::user()?->role, ['super_admin', 'admin_gudang'], true)) {
                                            return false;
                                        }

                                        return str_starts_with((string) ($arguments['item'] ?? ''), 'record-');
                                    }))
                                    ->schema([
                                        TextInput::make('size')
                                            ->label('Ukuran')
                                            ->placeholder('Contoh: 200x300')
                                            ->required()
                                            ->maxLength(100),
                                        Select::make('unit')
                                            ->label('Satuan Default')
                                            ->options(QtyFormatter::UNIT_OPTIONS)
                                            ->default('Pcs')
                                            ->required(),
                                        TextInput::make('initial_qty')
                                            ->label(fn (?Model $record): string => $record instanceof ProductVariantSize
                                                ? 'Tambah Stok (Qty)'
                                                : 'Jumlah Stok (Qty)')
                                            ->prefixIcon('heroicon-o-archive-box')
                                            ->numeric()
                                            ->step('0.01')
                                            ->minValue(0)
                                            ->nullable()
                                            ->placeholder('Contoh: 10')
                                            ->helperText(fn (?Model $record): string => $record instanceof ProductVariantSize
                                                ? 'Opsional: isi angka jika ingin menambah stok ukuran ini di cabang terpilih. Kosongkan jika tidak menambah stok.'
                                                : 'Masukkan jumlah stok awal untuk cabang terpilih (misal: 10 atau 2.5). Kosongkan atau isi 0 jika belum ada stok.')
                                            ->visible(fn ($livewire): bool => static::canInputInitialStock($livewire)),
                                        TextEntry::make('original_price_hint')
                                            ->label('Harga Original')
                                            ->icon('heroicon-o-tag')
                                            ->badge()
                                            ->color('warning')
                                            ->visible(fn (?Model $record): bool => $record instanceof ProductVariantSize
                                                && $record->price !== null
                                                && (float) $record->price > 0)
                                            ->state(fn (?Model $record): string => $record instanceof ProductVariantSize && $record->price !== null
                                                ? RupiahInput::format($record->price)
                                                : '-')
                                            ->helperText('Referensi harga original yang tersimpan pada data karpet ini.'),
                                        RupiahInput::make('cost_price', 'Harga Pokok / Modal')
                                            ->helperText('Bisa dikosongkan. Digunakan sebagai harga modal / dasar perhitungan laporan penjualan.')
                                            ->visible(fn (): bool => static::canViewCostPrice()),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                if (static::canViewAllStoreStocks()) {
                    return $query;
                }

                $scopedStoreId = static::scopedStoreId();
                if ($scopedStoreId === null) {
                    return $query->whereRaw('1 = 0');
                }

                return $query->whereHas('variants.sizes.inventory', function (Builder $q) use ($scopedStoreId): void {
                    $q->where('store_id', $scopedStoreId)
                        ->where('qty', '>', 0);
                });
            })
            ->defaultSort('name')
            ->recordUrl(fn (Product $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Karpet')
                    ->icon('heroicon-o-cube')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search) {
                            $q->where('name', 'like', "%{$search}%")
                                ->orWhereHas('variants', fn (Builder $v) => $v->where('name', 'like', "%{$search}%"))
                                ->orWhereHas('variants.sizes', fn (Builder $s) => $s->where('size', 'like', "%{$search}%"));
                        });
                    })
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('variants_count')
                    ->label('Jumlah Varian')
                    ->icon('heroicon-o-swatch')
                    ->state(fn (Product $record): string => $record->variants->count().' varian'),
                TextColumn::make('total_stock')
                    ->label('Total Stok'.(static::canViewAllStoreStocks() ? ' (Semua Cabang)' : ' ('.(Auth::user()?->store?->name ?? 'Cabang Ini').')'))
                    ->state(function (Product $record): string {
                        $rows = [];
                        foreach ($record->variants as $variant) {
                            foreach ($variant->sizes as $size) {
                                $rows[] = [
                                    'qty' => (float) $size->inventory->sum('qty'),
                                    'unit' => $size->unit ?? 'Pcs',
                                ];
                            }
                        }

                        return QtyFormatter::summarizeUnits($rows);
                    })
                    ->badge()
                    ->icon('heroicon-m-archive-box')
                    ->color(fn (Product $record): string => $record->variants->sum(fn ($v) => $v->sizes->sum(fn ($s) => $s->inventory->sum('qty'))) > 0 ? 'success' : 'gray'),
                TextColumn::make('branch_stocks')
                    ->label('Stok per Cabang')
                    ->visible(fn (): bool => static::canViewAllStoreStocks())
                    ->state(function (Product $record): array {
                        $grouped = [];

                        foreach ($record->variants as $variant) {
                            foreach ($variant->sizes as $size) {
                                $unit = $size->unit ?? 'Pcs';

                                foreach ($size->inventory as $inv) {
                                    $qty = (float) $inv->qty;
                                    if ($qty <= 0 || ! $inv->store) {
                                        continue;
                                    }

                                    $storeId = (int) $inv->store_id;
                                    if (! isset($grouped[$storeId])) {
                                        $grouped[$storeId] = [
                                            'name' => $inv->store->name,
                                            'is_main' => (bool) $inv->store->is_main,
                                            'rows' => [],
                                        ];
                                    }

                                    $grouped[$storeId]['rows'][] = [
                                        'qty' => $qty,
                                        'unit' => $unit,
                                    ];
                                }
                            }
                        }

                        if ($grouped === []) {
                            return ['Stok Habis'];
                        }

                        uasort($grouped, function (array $a, array $b): int {
                            if ($a['is_main'] !== $b['is_main']) {
                                return $a['is_main'] ? -1 : 1;
                            }

                            return strcmp($a['name'], $b['name']);
                        });

                        $badges = [];
                        foreach ($grouped as $storeData) {
                            $badges[] = sprintf(
                                '%s: %s',
                                $storeData['name'],
                                QtyFormatter::summarizeUnits($storeData['rows']),
                            );
                        }

                        return $badges;
                    })
                    ->badge()
                    ->listWithLineBreaks()
                    ->color(fn (mixed $state): string => $state === 'Stok Habis' ? 'gray' : 'success'),
            ])
            ->filters([
                TernaryFilter::make('in_stock')
                    ->label('Status Stok')
                    ->visible(fn (): bool => static::canViewAllStoreStocks())
                    ->trueLabel('Stok Tersedia (> 0)')
                    ->falseLabel('Stok Habis (0)')
                    ->queries(
                        true: function (Builder $query): Builder {
                            $scopedStoreId = static::scopedStoreId();

                            return $query->whereHas('variants.sizes.inventory', function (Builder $q) use ($scopedStoreId): void {
                                $q->where('qty', '>', 0);
                                if ($scopedStoreId !== null) {
                                    $q->where('store_id', $scopedStoreId);
                                }
                            });
                        },
                        false: function (Builder $query): Builder {
                            $scopedStoreId = static::scopedStoreId();

                            return $query->whereDoesntHave('variants.sizes.inventory', function (Builder $q) use ($scopedStoreId): void {
                                $q->where('qty', '>', 0);
                                if ($scopedStoreId !== null) {
                                    $q->where('store_id', $scopedStoreId);
                                }
                            });
                        },
                    ),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'view' => Pages\ViewProduct::route('/{record}'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
