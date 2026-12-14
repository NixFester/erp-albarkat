<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CashTransferResource\Pages;
use App\Filament\Support\BranchScope;
use App\Filament\Support\RupiahInput;
use App\Models\CashTransfer;
use App\Models\Store;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CashTransferResource extends Resource
{
    protected static ?string $model = CashTransfer::class;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Kirim Cash Cabang';

    protected static ?string $modelLabel = 'Kirim Cash Cabang';

    protected static ?string $pluralModelLabel = 'Kirim Cash Cabang';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['fromStore', 'toStore', 'createdBy', 'confirmedBy', 'cancelledBy']);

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
                Section::make('Detail Pengiriman Cash Antar Cabang / ke Pusat')
                    ->icon('heroicon-o-banknotes')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Select::make('from_store_id')
                            ->label('Dari Cabang Pengirim')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->default(fn () => BranchScope::defaultStoreId())
                            ->disabled(fn (): bool => ! BranchScope::canViewAllStores())
                            ->dehydrated()
                            ->required(),
                        Select::make('to_store_id')
                            ->label('Ke Cabang Tujuan / Pusat')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->default(fn () => Store::where('is_main', true)->value('id'))
                            ->different('from_store_id')
                            ->required(),
                        DatePicker::make('transaction_date')
                            ->label('Tanggal Kirim Cash')
                            ->default(now()->toDateString())
                            ->maxDate(now()->toDateString())
                            ->required(),
                        RupiahInput::make('amount', 'Nominal Cash Dikirim')
                            ->required(),
                        Textarea::make('notes')
                            ->label('Catatan / Keterangan')
                            ->placeholder('Contoh: Setoran tunai penjualan mingguan ke Pusat')
                            ->rows(2),
                        FileUpload::make('attachment_path')
                            ->label('Foto Bukti Serah Terima / Slip (Opsional)')
                            ->disk('public')
                            ->directory('finance/cash-transfers')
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
                Section::make('Ringkasan Kirim Cash Cabang')
                    ->icon('heroicon-o-banknotes')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                    ->compact()
                    ->schema([
                        TextEntry::make('transfer_number')
                            ->label('No. Kirim Cash')
                            ->weight('bold')
                            ->copyable(),
                        TextEntry::make('status')
                            ->label('Status Konfirmasi')
                            ->badge()
                            ->state(fn (CashTransfer $record): string => static::statusLabel($record))
                            ->color(fn (CashTransfer $record): string => static::statusColor($record)),
                        TextEntry::make('transaction_date')
                            ->label('Tanggal Transaksi')
                            ->state(fn (CashTransfer $record): string => ($record->transaction_date ?? $record->created_at)?->translatedFormat('d F Y') ?? '-'),
                        TextEntry::make('fromStore.name')
                            ->label('Dari Cabang Pengirim')
                            ->state(fn (CashTransfer $record): string => $record->fromStore?->name ?? '-'),
                        TextEntry::make('toStore.name')
                            ->label('Ke Cabang Tujuan / Pusat')
                            ->state(fn (CashTransfer $record): string => $record->toStore?->name ?? '-'),
                        TextEntry::make('amount')
                            ->label('Nominal Cash')
                            ->weight('bold')
                            ->state(fn (CashTransfer $record): string => RupiahInput::format($record->amount)),
                        TextEntry::make('notes')
                            ->label('Catatan')
                            ->columnSpanFull()
                            ->state(fn (CashTransfer $record): string => $record->notes ?: '-'),
                        TextEntry::make('attachment_path')
                            ->label('Bukti Serah Terima')
                            ->state(fn (CashTransfer $record): string => filled($record->attachment_path) ? 'Lihat Foto Bukti' : '-')
                            ->url(fn (CashTransfer $record): ?string => BranchScope::attachmentUrl($record->attachment_path))
                            ->openUrlInNewTab()
                            ->color(fn (CashTransfer $record): ?string => filled($record->attachment_path) ? 'primary' : null),
                        TextEntry::make('createdBy.name')
                            ->label('Dikirim Oleh')
                            ->state(fn (CashTransfer $record): string => $record->createdBy?->name ?? '-'),
                        TextEntry::make('confirmedBy.name')
                            ->label('Dikonfirmasi Diterima Oleh')
                            ->visible(fn (CashTransfer $record): bool => filled($record->confirmed_by))
                            ->state(fn (CashTransfer $record): string => trim(($record->confirmedBy?->name ?: '-') . ($record->confirmed_at ? ' (' . $record->confirmed_at->format('d/m/Y H:i') . ')' : ''))),
                        TextEntry::make('cancelledBy.name')
                            ->label('Dibatalkan Oleh')
                            ->visible(fn (CashTransfer $record): bool => filled($record->cancelled_by))
                            ->state(fn (CashTransfer $record): string => trim(($record->cancelledBy?->name ?: '-') . ($record->cancelled_at ? ' (' . $record->cancelled_at->format('d/m/Y H:i') . ')' : ''))),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (CashTransfer $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('transfer_number')
                    ->label('No. Kirim Cash')
                    ->icon('heroicon-o-document-duplicate')
                    ->description(fn (CashTransfer $record): string => ($record->transaction_date ?? $record->created_at)?->format('d/m/Y') ?? '-')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->wrap(false),
                TextColumn::make('route_label')
                    ->label('Rute Pengiriman')
                    ->icon('heroicon-o-building-storefront')
                    ->state(fn (CashTransfer $record): string => ($record->fromStore?->name ?? '-') . ' → ' . ($record->toStore?->name ?? '-'))
                    ->description(fn (CashTransfer $record): ?string => $record->notes ?: null)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search) {
                            $q->where('notes', 'like', "%{$search}%")
                                ->orWhereHas('fromStore', fn (Builder $s) => $s->where('name', 'like', "%{$search}%"))
                                ->orWhereHas('toStore', fn (Builder $s) => $s->where('name', 'like', "%{$search}%"));
                        });
                    }),
                TextColumn::make('amount')
                    ->label('Nominal')
                    ->state(fn (CashTransfer $record): string => RupiahInput::format($record->amount))
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (CashTransfer $record): string => static::statusLabel($record))
                    ->description(fn (CashTransfer $record): ?string => $record->confirmedBy?->name ?: $record->createdBy?->name)
                    ->color(fn (CashTransfer $record): string => static::statusColor($record)),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Menunggu Konfirmasi',
                        'confirmed' => 'Diterima',
                        'cancelled' => 'Dibatalkan',
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCashTransfers::route('/'),
            'create' => Pages\CreateCashTransfer::route('/create'),
            'view' => Pages\ViewCashTransfer::route('/{record}'),
        ];
    }

    public static function statusLabel(CashTransfer $record): string
    {
        return match ($record->status) {
            'confirmed' => 'Diterima',
            'cancelled' => 'Dibatalkan',
            default => 'Menunggu Konfirmasi',
        };
    }

    public static function statusColor(CashTransfer $record): string
    {
        return match ($record->status) {
            'confirmed' => 'success',
            'cancelled' => 'danger',
            default => 'warning',
        };
    }
}
