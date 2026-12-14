<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource;
use App\Models\Invoice;
use App\Models\Store;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditStore extends EditRecord
{
    protected static string $resource = StoreResource::class;

    protected static ?string $title = 'Ubah Data Cabang';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->icon('heroicon-o-trash')
                ->label('Hapus Cabang')
                ->before(function (DeleteAction $action, Store $record): void {
                    if ($record->is_main) {
                        Notification::make()
                            ->danger()
                            ->title('Cabang Utama tidak dapat dihapus')
                            ->send();
                        $action->halt();
                    }

                    $hasUsers = User::where('store_id', $record->id)->exists();
                    $hasProducts = $record->products()->exists();
                    $hasInvoices = Invoice::where('from_store_id', $record->id)->exists();

                    if ($hasUsers || $hasProducts || $hasInvoices) {
                        Notification::make()
                            ->danger()
                            ->title('Cabang masih memiliki data terkait')
                            ->body('Cabang yang masih terhubung dengan pengguna, produk, atau invoice tidak dapat dihapus.')
                            ->send();
                        $action->halt();
                    }
                }),
        ];
    }
}
