<?php

namespace App\Filament\Resources\ProductTransferResource\Pages;

use App\Filament\Resources\ProductTransferResource;
use App\Filament\Support\RupiahInput;
use App\Models\PaymentMethod;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EditProductTransfer extends EditRecord
{
    protected static string $resource = ProductTransferResource::class;

    protected static ?string $title = 'Edit Informasi Barang Masuk';

    public function mount(int | string $record): void
    {
        parent::mount($record);

        if ($this->record->type !== 'in') {
            $this->redirect(ProductTransferResource::getUrl('view', ['record' => $this->record]));
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Supplier & Catatan Pembayaran')
                    ->description('Jumlah barang masuk tidak dapat diubah di sini untuk menjaga keakuratan stok.')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextInput::make('supplier_name')
                            ->label('Nama Supplier')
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
                                    ->placeholder('Pilih metode (QRIS, Transfer, Cash, dll.)')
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
