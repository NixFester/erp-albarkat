<?php

namespace App\Filament\Resources\ExpenseResource\Pages;

use App\Filament\Resources\ExpenseResource;
use App\Filament\Support\BranchScope;
use App\Models\FinanceLookup;
use App\Services\FraudNotifier;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditExpense extends EditRecord
{
    protected static string $resource = ExpenseResource::class;

    protected static ?string $title = 'Ubah Pengeluaran';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['is_personal'] = (bool) ($data['is_personal'] ?? false);

        if (! empty($data['description_lookup_id'])) {
            $lookup = FinanceLookup::find($data['description_lookup_id']);
            $data['description'] = $lookup?->name ?? ($data['description'] ?? '');
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $record = $this->record->loadMissing('store');
        app(FraudNotifier::class)->notifyFinancialRecordModified(
            'Pengeluaran',
            'mengubah',
            (string) $record->description,
            (float) $record->total,
            $record->store?->name,
            Auth::user(),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lihat_nota')
                ->label('Lihat Nota')
                ->icon('heroicon-o-paper-clip')
                ->color('gray')
                ->visible(fn (): bool => filled($this->record->attachment_path))
                ->url(fn (): ?string => BranchScope::attachmentUrl($this->record->attachment_path))
                ->openUrlInNewTab(),
            DeleteAction::make()
                ->icon('heroicon-o-trash')
                ->label('Hapus Pengeluaran')
                ->before(function ($record): void {
                    $record->deleted_by = Auth::id();
                    $record->saveQuietly();
                })
                ->after(function ($record): void {
                    $record->loadMissing('store');
                    app(FraudNotifier::class)->notifyFinancialRecordModified(
                        'Pengeluaran',
                        'menghapus',
                        (string) $record->description,
                        (float) $record->total,
                        $record->store?->name,
                        Auth::user(),
                    );
                }),
        ];
    }
}
