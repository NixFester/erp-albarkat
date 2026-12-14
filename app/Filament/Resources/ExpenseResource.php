<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExpenseResource\Pages;
use App\Filament\Support\BranchScope;
use App\Filament\Support\RupiahInput;
use App\Models\Expense;
use App\Models\FinanceLookup;
use App\Models\Store;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Uang Keluar';

    protected static ?string $modelLabel = 'Pengeluaran';

    protected static ?string $pluralModelLabel = 'Uang Keluar (Pengeluaran)';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-up-circle';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['store', 'user']);

        $effectiveStoreId = BranchScope::effectiveStoreId();
        if ($effectiveStoreId) {
            $query->where('store_id', $effectiveStoreId);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Detail Pengeluaran')
                    ->icon('heroicon-o-receipt-percent')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Select::make('store_id')
                            ->label('Cabang')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->default(fn () => BranchScope::defaultStoreId())
                            ->disabled(fn (): bool => ! BranchScope::canViewAllStores())
                            ->dehydrated()
                            ->required(),
                        DatePicker::make('transaction_date')
                            ->label('Tanggal Transaksi')
                            ->default(now()->toDateString())
                            ->maxDate(now()->toDateString())
                            ->required(),
                        Select::make('description_lookup_id')
                            ->label('Kategori / Deskripsi Pengeluaran')
                            ->options(fn () => FinanceLookup::where('type', 'expense')->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->label('Nama Kategori Pengeluaran')
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->createOptionUsing(function (array $data): int {
                                $lookup = FinanceLookup::firstOrCreate([
                                    'type' => 'expense',
                                    'name' => trim($data['name']),
                                ]);

                                return $lookup->id;
                            }),
                        RupiahInput::make('total', 'Nominal Pengeluaran')
                            ->required(),
                        Radio::make('is_personal')
                            ->label('Jenis Pengeluaran')
                            ->options([
                                0 => 'Pengeluaran Toko (Masuk Laporan Buku Kas)',
                                1 => 'Pengeluaran Pribadi Kepala Toko (Tidak Masuk Buku Kas)',
                            ])
                            ->default(0)
                            ->required()
                            ->columns(1)
                            ->helperText('Contoh pengeluaran pribadi: beli susu, parfum, baju. Pengeluaran pribadi tidak dihitung ke kolom Pengeluaran Toko / Laporan Buku Kas.'),
                        Textarea::make('notes')
                            ->label('Catatan / Keterangan Tambahan')
                            ->rows(2),
                        FileUpload::make('attachment_path')
                            ->label('Foto Nota / Bukti (Opsional)')
                            ->disk('public')
                            ->directory('finance/expenses')
                            ->image()
                            ->maxSize(4096),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Expense $record): ?string => Gate::allows('update', $record) ? static::getUrl('edit', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('transaction_date')
                    ->label('Tanggal & Cabang')
                    ->icon('heroicon-o-calendar')
                    ->state(fn (Expense $record): string => ($record->transaction_date ?? $record->created_at)?->format('d/m/Y') ?? '-')
                    ->description(fn (Expense $record): string => $record->store?->name ?? '-')
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->icon('heroicon-o-tag')
                    ->description(function (Expense $record): ?string {
                        $prefix = $record->is_personal ? '[Pengeluaran Pribadi]' : '[Pengeluaran Toko]';

                        return $record->notes ? "{$prefix} {$record->notes}" : $prefix;
                    })
                    ->searchable(['description', 'notes'])
                    ->weight('medium'),
                TextColumn::make('total')
                    ->label('Nominal')
                    ->state(fn (Expense $record): string => RupiahInput::format($record->total))
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('attachment_path')
                    ->label('Nota')
                    ->icon(fn (Expense $record): ?string => filled($record->attachment_path) ? 'heroicon-o-paper-clip' : null)
                    ->state(fn (Expense $record): string => filled($record->attachment_path) ? 'Ada Nota' : '-'),
                TextColumn::make('user.name')
                    ->label('Dicatat Oleh')
                    ->icon('heroicon-o-user')
                    ->default('-'),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label('Cabang')
                    ->options(fn () => Store::orderBy('name')->pluck('name', 'id'))
                    ->visible(fn (): bool => BranchScope::canViewAllStores()),
                TernaryFilter::make('is_personal')
                    ->label('Jenis Pengeluaran')
                    ->trueLabel('Pengeluaran Pribadi')
                    ->falseLabel('Pengeluaran Toko'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExpenses::route('/'),
            'create' => Pages\CreateExpense::route('/create'),
            'edit' => Pages\EditExpense::route('/{record}/edit'),
        ];
    }
}
