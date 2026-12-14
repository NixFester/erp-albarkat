<?php

namespace App\Filament\Resources\StoreResource\RelationManagers;

use App\Filament\Resources\UserResource;
use App\Filament\Support\BranchScope;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Pengguna Cabang';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Data Akun Cabang')
                    ->icon('heroicon-o-user-plus')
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
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Select::make('role')
                            ->label('Peran / Jabatan')
                            ->options([
                                'admin_toko' => 'Admin Toko',
                                'admin_gudang' => 'Admin Gudang',
                                'admin_acc' => 'Admin Keuangan',
                                'super_admin' => 'Super Admin',
                            ])
                            ->default('admin_toko')
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Akun Aktif (Dapat Login)')
                            ->default(true),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->recordUrl(fn (User $record): string => UserResource::getUrl('edit', ['record' => $record]))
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
                TextColumn::make('role')
                    ->label('Peran')
                    ->badge()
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
                    ->state(fn (User $record): string => $record->is_active ? 'Aktif' : 'Nonaktif')
                    ->color(fn (User $record): string => $record->is_active ? 'success' : 'danger'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->icon('heroicon-o-plus-circle')
                    ->label('+ Tambah Pengguna Cabang'),
            ]);
    }
}
