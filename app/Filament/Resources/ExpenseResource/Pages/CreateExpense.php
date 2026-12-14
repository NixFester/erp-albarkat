<?php

namespace App\Filament\Resources\ExpenseResource\Pages;

use App\Filament\Resources\ExpenseResource;
use App\Filament\Support\BranchScope;
use App\Models\FinanceLookup;
use App\Services\FraudNotifier;
use Carbon\Carbon;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateExpense extends CreateRecord
{
    protected static string $resource = ExpenseResource::class;

    protected static ?string $title = 'Catat Pengeluaran Baru';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = Auth::user();
        $data['user_id'] = $user?->id;
        $data['is_personal'] = (bool) ($data['is_personal'] ?? false);
        $data['store_id'] = BranchScope::canViewAllStores($user)
            ? (int) ($data['store_id'] ?? BranchScope::defaultStoreId($user))
            : (int) BranchScope::defaultStoreId($user);

        if (! empty($data['description_lookup_id'])) {
            $lookup = FinanceLookup::find($data['description_lookup_id']);
            $data['description'] = $lookup?->name ?? '';
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $record = $this->record;
        if ($record->transaction_date && Carbon::parse($record->transaction_date)->lt(Carbon::today())) {
            app(FraudNotifier::class)->notifyBackdatedTransaction(
                'Pengeluaran',
                (string) $record->description,
                Carbon::parse($record->transaction_date)->translatedFormat('d M Y'),
                Auth::user(),
            );
        }
    }
}
