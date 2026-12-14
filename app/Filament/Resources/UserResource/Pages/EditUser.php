<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Ubah Data Pengguna';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggle_active')
                ->label(fn (): string => $this->record->is_active ? 'Nonaktifkan Akun' : 'Aktifkan Akun')
                ->icon(fn (): string => $this->record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                ->color(fn (): string => $this->record->is_active ? 'danger' : 'primary')
                ->visible(fn (): bool => (int) $this->record->id !== (int) Auth::id())
                ->requiresConfirmation()
                ->action(function (): void {
                    /** @var User $record */
                    $record = $this->record;
                    $record->is_active = ! $record->is_active;
                    $record->save();
                    $this->record->refresh();

                    Notification::make()
                        ->success()
                        ->title($record->is_active ? 'Akun pengguna diaktifkan' : 'Akun pengguna dinonaktifkan')
                        ->send();
                }),
        ];
    }
}
