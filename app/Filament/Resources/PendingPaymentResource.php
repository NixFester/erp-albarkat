<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PendingPaymentResource\Pages;
use App\Filament\Support\BranchScope;
use App\Filament\Support\RupiahInput;
use App\Models\FinanceLookup;
use App\Models\PendingPayment;
use App\Models\Store;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class PendingPaymentResource extends Resource
{
    protected static ?string $model = PendingPayment::class;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Utang';

    protected static ?string $modelLabel = 'Utang';

    protected static ?string $pluralModelLabel = 'Daftar Utang';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-exclamation-circle';

    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('type', 'utang')
            ->with(['store', 'user']);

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
                Section::make('Detail Utang')
                    ->icon('heroicon-o-exclamation-circle')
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
                            ->label('Kategori / Deskripsi Utang')
                            ->options(fn () => FinanceLookup::where('type', 'utang')->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->label('Nama Kategori / Supplier Utang')
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->createOptionUsing(function (array $data): int {
                                $lookup = FinanceLookup::firstOrCreate([
                                    'type' => 'utang',
                                    'name' => trim($data['name']),
                                ]);

                                return $lookup->id;
                            }),
                        RupiahInput::make('amount', 'Nominal Utang')
                            ->required(),
                        Textarea::make('notes')
                            ->label('Catatan / Keterangan Tambahan')
                            ->rows(2),
                        FileUpload::make('attachment_path')
                            ->label('Foto Nota / Dokumen (Opsional)')
                            ->disk('public')
                            ->directory('finance/pending')
                            ->image()
                            ->maxSize(4096),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (PendingPayment $record): ?string => Gate::allows('update', $record) ? static::getUrl('edit', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('transaction_date')
                    ->label('Tanggal & Cabang')
                    ->icon('heroicon-o-calendar')
                    ->state(fn (PendingPayment $record): string => ($record->transaction_date ?? $record->created_at)?->format('d/m/Y') ?? '-')
                    ->description(fn (PendingPayment $record): string => $record->store?->name ?? '-')
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->icon('heroicon-o-tag')
                    ->description(fn (PendingPayment $record): ?string => $record->notes ?: null)
                    ->searchable(['description', 'notes'])
                    ->weight('medium'),
                TextColumn::make('amount')
                    ->label('Nominal')
                    ->state(fn (PendingPayment $record): string => RupiahInput::format($record->amount))
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('attachment_path')
                    ->label('Nota')
                    ->icon(fn (PendingPayment $record): ?string => filled($record->attachment_path) ? 'heroicon-o-paper-clip' : null)
                    ->state(fn (PendingPayment $record): string => filled($record->attachment_path) ? 'Ada Nota' : '-'),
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
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPendingPayments::route('/'),
            'create' => Pages\CreatePendingPayment::route('/create'),
            'edit' => Pages\EditPendingPayment::route('/{record}/edit'),
        ];
    }
}
