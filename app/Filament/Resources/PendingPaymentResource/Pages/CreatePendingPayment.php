<?php

namespace App\Filament\Resources\PendingPaymentResource\Pages;

use App\Filament\Resources\PendingPaymentResource;
use App\Filament\Support\BranchScope;
use App\Models\FinanceLookup;
use App\Services\FraudNotifier;
use Carbon\Carbon;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreatePendingPayment extends CreateRecord
{
    protected static string $resource = PendingPaymentResource::class;

    protected static ?string $title = 'Catat Utang Baru';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = Auth::user();
        $data['type'] = 'utang';
        $data['user_id'] = $user?->id;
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
                'Utang',
                (string) $record->description,
                Carbon::parse($record->transaction_date)->translatedFormat('d M Y'),
                Auth::user(),
            );
        }
    }
}
