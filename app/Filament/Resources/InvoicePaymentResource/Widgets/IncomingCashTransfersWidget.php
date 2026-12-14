<?php

namespace App\Filament\Resources\InvoicePaymentResource\Widgets;

use App\Filament\Resources\CashTransferResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\RupiahInput;
use App\Models\CashTransfer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class IncomingCashTransfersWidget extends TableWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $effectiveStoreId = BranchScope::effectiveStoreId();

        return $table
            ->heading('Daftar Terima Cash Cabang (Sudah Diterima)')
            ->query(
                CashTransfer::query()
                    ->with(['fromStore', 'toStore', 'confirmedBy'])
                    ->where('status', 'confirmed')
                    ->when($effectiveStoreId, fn (Builder $q, int $id) => $q->where('to_store_id', $id))
            )
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (CashTransfer $record): string => CashTransferResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada kiriman cash cabang yang diterima')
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
                    ->label('Dari Cabang → Tujuan')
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
                TextColumn::make('confirmedBy.name')
                    ->label('Diterima Oleh')
                    ->badge()
                    ->icon('heroicon-m-check-circle')
                    ->state(fn (): string => 'Diterima')
                    ->color('success')
                    ->description(fn (CashTransfer $record): ?string => $record->confirmedBy
                        ? $record->confirmedBy->name . ($record->confirmed_at ? ' (' . $record->confirmed_at->format('d/m/Y H:i') . ')' : '')
                        : null),
            ]);
    }
}
