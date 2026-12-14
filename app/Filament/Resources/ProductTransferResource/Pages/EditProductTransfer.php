<?php

namespace App\Filament\Resources\ProductTransferResource\Pages;

use App\Filament\Resources\ProductTransferResource;
use Filament\Forms\Components\Repeater;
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
                Section::make('Informasi Supplier & Termin Pembayaran')
                    ->description('Jumlah barang masuk tidak dapat diubah di sini untuk menjaga keakuratan stok.')
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        TextInput::make('supplier_name')
                            ->label('Nama Supplier')
                            ->maxLength(255),
                        Repeater::make('payments')
                            ->label('Link Pembayaran / Termin Supplier')
                            ->relationship()
                            ->defaultItems(0)
                            ->addActionlabel(' Tambah Link Pembayaran')
                            ->columnSpanFull()
                            ->columns(1)
                            ->schema([
                                TextInput::make('link')
                                    ->label('URL / Referensi Pembayaran')
                                    ->required()
                                    ->maxLength(2048),
                            ]),
                    ]),
            ]);
    }
}
