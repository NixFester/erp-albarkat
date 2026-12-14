<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages;
use App\Filament\Widgets\SuperAdminOversightWidget;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string | UnitEnum | null $navigationGroup = 'Administrasi';

    protected static ?string $navigationLabel = 'Log Aktivitas';

    protected static ?string $modelLabel = 'Log Aktivitas';

    protected static ?string $pluralModelLabel = 'Log Aktivitas Audit';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 4;

    public static function canAccess(): bool
    {
        return Auth::user()?->role === 'super_admin';
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->role === 'super_admin';
    }

    public static function canView(Model $record): bool
    {
        return Auth::user()?->role === 'super_admin';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Audit')
                    ->icon('heroicon-o-shield-check')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                    ->compact()
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Waktu')
                            ->dateTime('d F Y H:i:s'),
                        TextEntry::make('causer.name')
                            ->label('Pengguna')
                            ->state(fn (Activity $record): string => $record->causer?->name ?? 'Sistem'),
                        TextEntry::make('event')
                            ->label('Aksi')
                            ->badge()
                            ->state(fn (Activity $record): string => match ($record->event) {
                                'created' => 'Dibuat',
                                'updated' => 'Diubah',
                                'deleted' => 'Dihapus',
                                default => ucfirst((string) $record->event),
                            }),
                        TextEntry::make('subject_type')
                            ->label('Modul')
                            ->state(fn (Activity $record): string => SuperAdminOversightWidget::friendlySubject($record->subject_type)),
                        TextEntry::make('subject_id')
                            ->label('ID Data')
                            ->state(fn (Activity $record): string => $record->subject_id ? "#{$record->subject_id}" : '-'),
                        TextEntry::make('description')
                            ->label('Keterangan')
                            ->columnSpanFull(),
                    ]),
                Section::make('Perubahan Data (Sebelum → Sesudah)')
                    ->icon('heroicon-o-document-magnifying-glass')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        ViewEntry::make('attribute_changes')
                            ->hiddenLabel()
                            ->view('filament.activity.changes'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Activity $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->icon('heroicon-o-clock')
                    ->dateTime('d/m/Y H:i')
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
                    ->formatStateUsing(fn (?string $state): string => SuperAdminOversightWidget::friendlySubject($state)),
                TextColumn::make('changes_summary')
                    ->label('Ringkasan Perubahan')
                    ->state(function (Activity $record): string {
                        $changes = $record->attribute_changes?->toArray() ?? [];
                        $attrs = array_keys($changes['attributes'] ?? $changes['old'] ?? []);

                        return empty($attrs) ? ($record->description ?: '-') : implode(', ', array_slice($attrs, 0, 5));
                    })
                    ->limit(50),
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

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivityLogs::route('/'),
            'view' => Pages\ViewActivityLog::route('/{record}'),
        ];
    }
}
