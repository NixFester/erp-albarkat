<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InvoicePaymentResource\Pages;
use App\Filament\Support\BranchScope;
use App\Filament\Support\RupiahInput;
use App\Models\InvoicePayment;
use App\Models\PaymentMethod;
use App\Models\Store;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class InvoicePaymentResource extends Resource
{
    protected static ?string $model = InvoicePayment::class;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Uang Masuk';

    protected static ?string $modelLabel = 'Uang Masuk';

    protected static ?string $pluralModelLabel = 'Uang Masuk';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-down-circle';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['invoice.fromStore', 'paymentMethod', 'user', 'storedBy'])
            ->whereHas('invoice', fn (Builder $q) => $q->where('is_cancelled', false));

        $effectiveStoreId = BranchScope::effectiveStoreId();
        if ($effectiveStoreId) {
            $query->whereHas('invoice', function (Builder $q) use ($effectiveStoreId) {
                $q->where('from_store_id', $effectiveStoreId)
                    ->orWhereHas('productTransfer', fn (Builder $sub) => $sub->where('from_store_id', $effectiveStoreId));
            });
        }

        return $query;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Rincian Pembayaran Masuk')
                    ->icon('heroicon-o-banknotes')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                    ->compact()
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Tanggal Pembayaran')
                            ->dateTime('d F Y H:i'),
                        TextEntry::make('invoice.invoice_number')
                            ->label('No. Invoice')
                            ->weight('bold')
                            ->copyable(),
                        TextEntry::make('invoice.customer_name')
                            ->label('Pelanggan')
                            ->state(fn (InvoicePayment $record): string => $record->invoice?->customer_name ?: '-'),
                        TextEntry::make('invoice.fromStore.name')
                            ->label('Cabang')
                            ->state(fn (InvoicePayment $record): string => $record->invoice?->fromStore?->name ?: '-'),
                        TextEntry::make('paymentMethod.name')
                            ->label('Metode Pembayaran')
                            ->badge()
                            ->icon(fn (InvoicePayment $record): string => static::isCashPayment($record) ? 'heroicon-m-banknotes' : 'heroicon-m-credit-card')
                            ->color('gray'),
                        TextEntry::make('amount')
                            ->label('Nominal')
                            ->weight('bold')
                            ->state(fn (InvoicePayment $record): string => RupiahInput::format($record->amount)),
                        TextEntry::make('is_stored')
                            ->label('Status Setor')
                            ->badge()
                            ->icon(fn (InvoicePayment $record): string => $record->is_stored ? 'heroicon-m-check-badge' : 'heroicon-m-clock')
                            ->state(fn (InvoicePayment $record): string => $record->is_stored ? 'Sudah Disetor' : 'Belum Disetor')
                            ->color(fn (InvoicePayment $record): string => $record->is_stored ? 'success' : 'warning'),
                        TextEntry::make('storedBy.name')
                            ->label('Diverifikasi Oleh')
                            ->state(fn (InvoicePayment $record): string => ($record->is_stored && $record->storedBy)
                                ? $record->storedBy->name.($record->stored_at ? ' ('.$record->stored_at->format('d/m/Y H:i').')' : '')
                                : '-'),
                        TextEntry::make('user.name')
                            ->label('Dicatat Oleh')
                            ->state(fn (InvoicePayment $record): string => $record->user?->name ?: '-'),
                        TextEntry::make('reference_number')
                            ->label('No. Referensi')
                            ->state(fn (InvoicePayment $record): string => $record->reference_number ?: '-'),
                        TextEntry::make('notes')
                            ->label('Catatan')
                            ->columnSpanFull()
                            ->state(fn (InvoicePayment $record): string => $record->notes ?: '-'),
                        ViewEntry::make('attachment_path')
                            ->label('Foto Bukti Pembayaran')
                            ->columnSpanFull()
                            ->visible(fn (InvoicePayment $record): bool => filled($record->attachment_path))
                            ->view('filament.invoice-payments.proof-preview'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (InvoicePayment $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Tanggal & Invoice')
                    ->icon('heroicon-o-calendar')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (InvoicePayment $record): ?string => $record->invoice?->invoice_number)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('invoice', fn (Builder $i) => $i->where('invoice_number', 'like', "%{$search}%"));
                    })
                    ->sortable(),
                TextColumn::make('invoice.customer_name')
                    ->label('Pelanggan')
                    ->icon('heroicon-o-user')
                    ->description(fn (InvoicePayment $record): string => $record->invoice?->fromStore?->name ?? '-')
                    ->searchable()
                    ->default('-'),
                TextColumn::make('paymentMethod.name')
                    ->label('Metode')
                    ->badge()
                    ->icon(fn (InvoicePayment $record): string => static::isCashPayment($record) ? 'heroicon-m-banknotes' : 'heroicon-m-credit-card')
                    ->description(fn (InvoicePayment $record): ?string => filled($record->attachment_path) ? 'Ada Bukti Pembayaran' : null)
                    ->color('gray'),
                TextColumn::make('amount')
                    ->label('Nominal')
                    ->state(fn (InvoicePayment $record): string => RupiahInput::format($record->amount))
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('is_stored')
                    ->label('Status Setor')
                    ->badge()
                    ->icon(fn (InvoicePayment $record): string => $record->is_stored ? 'heroicon-m-check-badge' : 'heroicon-m-clock')
                    ->state(fn (InvoicePayment $record): string => $record->is_stored ? 'Sudah Disetor' : 'Belum Disetor')
                    ->description(fn (InvoicePayment $record): ?string => ($record->is_stored && $record->storedBy) ? $record->storedBy->name : null)
                    ->color(fn (InvoicePayment $record): string => $record->is_stored ? 'success' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label('Cabang')
                    ->options(fn () => Store::orderBy('name')->pluck('name', 'id'))
                    ->visible(fn (): bool => BranchScope::canViewAllStores())
                    ->query(function (Builder $query, array $data): Builder {
                        $storeId = $data['value'] ?? null;
                        if (! $storeId) {
                            return $query;
                        }

                        return $query->whereHas('invoice', fn (Builder $q) => $q->where('from_store_id', $storeId));
                    }),
                SelectFilter::make('payment_method_id')
                    ->label('Metode Pembayaran')
                    ->options(fn () => PaymentMethod::orderBy('name')->pluck('name', 'id')),
                TernaryFilter::make('is_stored')
                    ->label('Status Setor')
                    ->trueLabel('Sudah Disetor')
                    ->falseLabel('Belum Disetor'),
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
                            ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoicePayments::route('/'),
            'view' => Pages\ViewInvoicePayment::route('/{record}'),
        ];
    }

    public static function isCashPayment(InvoicePayment $payment): bool
    {
        return PaymentMethod::isCashName($payment->paymentMethod?->name);
    }
}
