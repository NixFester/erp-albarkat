<?php

namespace App\Filament\Resources\SupplierPurchaseResource\Pages;

use App\Filament\Resources\SupplierPurchaseResource;
use App\Filament\Support\RupiahInput;
use App\Models\PaymentMethod;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EditSupplierPurchase extends EditRecord
{
    protected static string $resource = SupplierPurchaseResource::class;

    protected static ?string $title = 'Edit Beli dari Supplier';

    protected function getRedirectUrl(): string
    {
        return SupplierPurchaseResource::getUrl('view', ['record' => $this->record]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Supplier & Catatan Pembayaran')
                    ->description('Jumlah barang yang sudah masuk tidak dapat diubah di sini untuk menjaga keakuratan stok.')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextInput::make('supplier_name')
                            ->label('Nama Supplier')
                            ->required()
                            ->maxLength(255),
                        Repeater::make('payments')
                            ->label('Riwayat Pembayaran / Termin Supplier')
                            ->relationship()
                            ->defaultItems(0)
                            ->addActionLabel('Tambah Catatan Pembayaran')
                            ->columnSpanFull()
                            ->columns(1)
                            ->schema([
                                Select::make('payment_method_id')
                                    ->label('Metode Pembayaran')
                                    ->placeholder('Pilih metode (Cash, Transfer, QRIS, dll.)')
                                    ->options(fn () => PaymentMethod::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                                    ->searchable(),
                                RupiahInput::make('amount', 'Nominal Pembayaran (Opsional)')
                                    ->helperText('Bisa dikosongkan.'),
                                TextInput::make('notes')
                                    ->label('Catatan Pembayaran (Opsional)')
                                    ->placeholder('Contoh: Bayar termin 1 via QRIS / DP 50%')
                                    ->maxLength(500),
                                FileUpload::make('link')
                                    ->label('Foto Bukti Pembayaran / Nota (Opsional)')
                                    ->disk('public')
                                    ->directory('transfers/payments')
                                    ->image()
                                    ->maxSize(4096),
                            ]),
                    ]),
            ]);
    }
}
