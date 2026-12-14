<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StoreResource\Pages;
use App\Models\Store;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StoreResource extends Resource
{
    protected static ?string $model = Store::class;

    protected static string | UnitEnum | null $navigationGroup = 'Administrasi';

    protected static ?string $navigationLabel = 'Cabang';

    protected static ?string $modelLabel = 'Cabang';

    protected static ?string $pluralModelLabel = 'Daftar Cabang';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('users');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Cabang & Kop Surat Cetak')
                    ->icon('heroicon-o-building-storefront')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Cabang')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('Kode Cabang (Untuk Nomor Invoice)')
                            ->required()
                            ->maxLength(20)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state ? strtoupper(trim($state)) : null),
                        Toggle::make('is_main')
                            ->label('Cabang Utama (Pusat)')
                            ->helperText('Pengguna di Cabang Utama dapat melihat data seluruh cabang.'),
                        TextInput::make('phone_number')
                            ->label('Telepon')
                            ->maxLength(50),
                        TextInput::make('fax')
                            ->label('Fax')
                            ->maxLength(50),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('website')
                            ->label('Website')
                            ->maxLength(255),
                        Textarea::make('address')
                            ->label('Alamat Lengkap')
                            ->rows(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('is_main', 'desc')
            ->recordUrl(fn (Store $record): string => static::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Cabang')
                    ->icon('heroicon-o-building-storefront')
                    ->description(fn (Store $record): ?string => $record->address ? \Illuminate\Support\Str::limit($record->address, 55) : null)
                    ->searchable(['name', 'address'])
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('code')
                    ->label('Kode')
                    ->badge()
                    ->icon('heroicon-m-hashtag')
                    ->color('gray'),
                TextColumn::make('is_main')
                    ->label('Jenis')
                    ->badge()
                    ->icon(fn (Store $record): string => $record->is_main ? 'heroicon-m-star' : 'heroicon-m-building-office')
                    ->state(fn (Store $record): string => $record->is_main ? 'Pusat' : 'Cabang')
                    ->color(fn (Store $record): string => $record->is_main ? 'primary' : 'gray'),
                TextColumn::make('phone_number')
                    ->label('Telepon')
                    ->icon('heroicon-o-phone')
                    ->description(fn (Store $record): ?string => $record->fax ? 'Fax: ' . $record->fax : null)
                    ->default('-'),
                TextColumn::make('users_count')
                    ->label('Akun')
                    ->badge()
                    ->icon('heroicon-o-users')
                    ->state(fn (Store $record): string => $record->users_count . ' akun')
                    ->color(fn (Store $record): string => $record->users_count > 0 ? 'info' : 'gray'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\UsersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStores::route('/'),
            'create' => Pages\CreateStore::route('/create'),
            'edit' => Pages\EditStore::route('/{record}/edit'),
        ];
    }
}
