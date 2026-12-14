<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\BranchScope;
use App\Models\Store;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string | UnitEnum | null $navigationGroup = 'Administrasi';

    protected static ?string $navigationLabel = 'Pengguna (HR)';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna (HR)';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Data Akun & Jabatan')
                    ->icon('heroicon-o-identification')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Lengkap')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('initials')
                            ->label('Inisial (Opsional)')
                            ->maxLength(10),
                        TextInput::make('username')
                            ->label('Username Login')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(100),
                        TextInput::make('email')
                            ->label('Alamat Email')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        TextInput::make('password')
                            ->label('Kata Sandi')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText('Saat mengubah pengguna, kosongkan jika tidak ingin mengganti kata sandi.'),
                        Select::make('role')
                            ->label('Peran / Jabatan')
                            ->options([
                                'super_admin' => 'Super Admin',
                                'admin_toko' => 'Admin Toko',
                                'admin_gudang' => 'Admin Gudang',
                                'admin_acc' => 'Admin Keuangan',
                            ])
                            ->live()
                            ->required(),
                        Select::make('store_id')
                            ->label('Cabang Penugasan')
                            ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(fn (Get $get): bool => filled($get('role')) && $get('role') !== 'super_admin')
                            ->helperText('Wajib dipilih untuk Admin Toko, Admin Gudang, dan Admin Keuangan agar stok, penjualan, dan kas terhubung ke cabangnya.'),
                        Toggle::make('is_active')
                            ->label('Akun Aktif (Dapat Login)')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->recordUrl(fn (User $record): string => static::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Lengkap')
                    ->icon('heroicon-o-user')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('username')
                    ->label('Username')
                    ->icon('heroicon-o-at-symbol')
                    ->searchable(),
                TextColumn::make('store.name')
                    ->label('Cabang')
                    ->icon('heroicon-o-building-storefront')
                    ->default('-'),
                TextColumn::make('role')
                    ->label('Peran')
                    ->badge()
                    ->icon(fn (User $record): string => $record->role === 'super_admin' ? 'heroicon-m-shield-check' : 'heroicon-m-user')
                    ->state(fn (User $record): string => BranchScope::roleLabel($record->role))
                    ->color(fn (User $record): string => match ($record->role) {
                        'super_admin' => 'primary',
                        'admin_acc' => 'info',
                        'admin_gudang' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->icon(fn (User $record): string => $record->is_active ? 'heroicon-m-check-circle' : 'heroicon-m-no-symbol')
                    ->state(fn (User $record): string => $record->is_active ? 'Aktif' : 'Nonaktif')
                    ->color(fn (User $record): string => $record->is_active ? 'success' : 'danger'),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label('Cabang')
                    ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('role')
                    ->label('Peran')
                    ->options([
                        'super_admin' => 'Super Admin',
                        'admin_toko' => 'Admin Toko',
                        'admin_gudang' => 'Admin Gudang',
                        'admin_acc' => 'Admin Keuangan',
                    ]),
                TernaryFilter::make('is_active')
                    ->label('Status Aktif')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
