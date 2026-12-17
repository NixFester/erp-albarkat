<?php

namespace App\Filament\Resources\ProductTransferResource\Pages;

use App\Filament\Resources\ProductTransferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProductTransfers extends ListRecords
{
    protected static ?string $title = 'Transfer & Stok';

    protected static string $resource = ProductTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon('heroicon-o-plus-circle')
                ->label(' Catat Transfer / Barang Masuk'),
        ];
    }

    public function getTabs(): array
    {
        $pendingCount = ProductTransferResource::getEloquentQuery()
            ->where('status', 'pending')
            ->count();

        return [
            'semua' => Tab::make('Semua')
                ->icon('heroicon-o-squares-2x2'),
            'menunggu' => Tab::make('Menunggu Konfirmasi')
                ->icon('heroicon-o-clock')
                ->badge($pendingCount > 0 ? $pendingCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'pending')),
            'out' => Tab::make('Barang Keluar (OUT)')
                ->icon('heroicon-o-truck')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', 'out')),
            'in' => Tab::make('Barang Masuk (IN)')
                ->icon('heroicon-o-inbox-arrow-down')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', 'in')),
        ];
    }
}
