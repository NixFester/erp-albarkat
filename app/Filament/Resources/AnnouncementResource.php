<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AnnouncementResource\Pages;
use App\Models\Announcement;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static string | UnitEnum | null $navigationGroup = 'Administrasi';

    protected static ?string $navigationLabel = 'Pengumuman';

    protected static ?string $modelLabel = 'Pengumuman';

    protected static ?string $pluralModelLabel = 'Pengumuman';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Isi Pengumuman')
                    ->icon('heroicon-o-megaphone')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul Pengumuman')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('content')
                            ->label('Isi Pesan Pengumuman')
                            ->required()
                            ->rows(4),
                        Toggle::make('is_active')
                            ->label('Tampilkan di Beranda Semua Pengguna')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Announcement $record): string => static::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('title')
                    ->label('Judul')
                    ->icon('heroicon-o-megaphone')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('content')
                    ->label('Isi')
                    ->limit(60),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->icon(fn (Announcement $record): string => $record->is_active ? 'heroicon-m-check-circle' : 'heroicon-m-pause-circle')
                    ->state(fn (Announcement $record): string => $record->is_active ? 'Aktif' : 'Nonaktif')
                    ->color(fn (Announcement $record): string => $record->is_active ? 'success' : 'gray'),
                TextColumn::make('creator.name')
                    ->label('Dibuat Oleh')
                    ->icon('heroicon-o-user')
                    ->default('-'),
                TextColumn::make('created_at')
                    ->label('Tanggal')
                    ->icon('heroicon-o-calendar')
                    ->dateTime('d/m/Y H:i'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAnnouncements::route('/'),
            'create' => Pages\CreateAnnouncement::route('/create'),
            'edit' => Pages\EditAnnouncement::route('/{record}/edit'),
        ];
    }
}
