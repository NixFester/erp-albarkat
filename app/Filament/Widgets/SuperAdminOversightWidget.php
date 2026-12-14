<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ActivityLogResource;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;

class SuperAdminOversightWidget extends TableWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return Auth::user()?->role === 'super_admin';
    }

    public function table(Table $table): Table
    {
        $cancelledCount = Invoice::where('is_cancelled', true)->count();
        $belowCatalogCount = InvoiceItem::whereNotNull('catalog_price')
            ->whereColumn('price', '<', 'catalog_price')
            ->distinct('invoice_id')
            ->count('invoice_id');

        return $table
            ->heading('Pengawasan Super Admin — Aktivitas Terbaru')
            ->description("Total pengawasan: {$belowCatalogCount} invoice di bawah harga katalog, {$cancelledCount} invoice dibatalkan.")
            ->query(
                Activity::query()
                    ->with('causer')
                    ->latest('id')
            )
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Default)
            ->recordUrl(fn (Activity $record): string => ActivityLogResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->icon('heroicon-o-clock')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('causer.name')
                    ->label('Pengguna')
                    ->icon('heroicon-o-user-circle')
                    ->searchable()
                    ->default('Sistem'),
                TextColumn::make('event')
                    ->label('Aksi')
                    ->badge()
                    ->icon(fn (?string $state): string => match ($state) {
                        'created' => 'heroicon-m-plus-circle',
                        'updated' => 'heroicon-m-pencil-square',
                        'deleted' => 'heroicon-m-trash',
                        default => 'heroicon-m-information-circle',
                    })
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'created' => 'Dibuat',
                        'updated' => 'Diubah',
                        'deleted' => 'Dihapus',
                        default => ucfirst((string) $state),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'created' => 'success',
                        'updated' => 'warning',
                        'deleted' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('subject_type')
                    ->label('Modul')
                    ->icon('heroicon-o-squares-2x2')
                    ->description(fn (Activity $record): ?string => $record->subject_id ? "ID #{$record->subject_id}" : null)
                    ->formatStateUsing(fn (?string $state): string => static::friendlySubject($state)),
                TextColumn::make('description')
                    ->label('Keterangan')
                    ->searchable()
                    ->limit(60),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label('Jenis Aksi')
                    ->options([
                        'created' => 'Dibuat',
                        'updated' => 'Diubah',
                        'deleted' => 'Dihapus',
                    ]),
                SelectFilter::make('subject_type')
                    ->label('Modul')
                    ->options([
                        'App\\Models\\Invoice' => 'Invoice Penjualan',
                        'App\\Models\\InvoicePayment' => 'Pembayaran Invoice',
                        'App\\Models\\Expense' => 'Pengeluaran',
                        'App\\Models\\PendingPayment' => 'Utang / Piutang',
                        'App\\Models\\Product' => 'Produk Karpet',
                        'App\\Models\\ProductTransfer' => 'Transfer Stok',
                        'App\\Models\\CashTransfer' => 'Kirim Cash Cabang',
                        'App\\Models\\Store' => 'Cabang',
                        'App\\Models\\User' => 'Pengguna',
                        'App\\Models\\Announcement' => 'Pengumuman',
                    ]),
            ]);
    }

    public static function friendlySubject(?string $subjectType): string
    {
        return match (class_basename((string) $subjectType)) {
            'Invoice' => 'Invoice Penjualan',
            'InvoicePayment' => 'Pembayaran Invoice',
            'Expense' => 'Pengeluaran',
            'PendingPayment' => 'Utang / Piutang',
            'Product' => 'Produk Karpet',
            'ProductTransfer' => 'Transfer Stok',
            'CashTransfer' => 'Kirim Cash Cabang',
            'Store' => 'Cabang',
            'User' => 'Pengguna',
            'Announcement' => 'Pengumuman',
            default => class_basename((string) $subjectType) ?: '-',
        };
    }
}
