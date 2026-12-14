<?php

namespace App\Filament\Resources\CashTransferResource\Pages;

use App\Filament\Resources\CashTransferResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\RupiahInput;
use App\Models\CashTransfer;
use App\Models\Store;
use App\Models\User;
use App\Services\DocumentNumberService;
use App\Services\FraudNotifier;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreateCashTransfer extends CreateRecord
{
    protected static string $resource = CashTransferResource::class;

    protected static ?string $title = 'Kirim Cash ke Cabang / Pusat';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $user = Auth::user();
        $fromStoreId = BranchScope::canViewAllStores($user)
            ? (int) ($data['from_store_id'] ?? BranchScope::defaultStoreId($user))
            : (int) BranchScope::defaultStoreId($user);
        $toStoreId = (int) ($data['to_store_id'] ?? 0);
        $amount = (float) ($data['amount'] ?? 0);

        if ($fromStoreId === $toStoreId || $toStoreId <= 0) {
            Notification::make()
                ->danger()
                ->title('Cabang asal dan tujuan tidak valid')
                ->send();

            $this->halt();
        }

        if ($amount <= 0) {
            Notification::make()
                ->danger()
                ->title('Nominal cash harus lebih dari Rp 0')
                ->send();

            $this->halt();
        }

        $numberService = app(DocumentNumberService::class);
        $fraudNotifier = app(FraudNotifier::class);

        try {
            $cashTransfer = DB::transaction(function () use ($data, $fromStoreId, $toStoreId, $amount, $user, $numberService, $fraudNotifier): CashTransfer {
                $transactionDate = Carbon::parse($data['transaction_date'] ?? now()->toDateString());
                $transferNumber = $numberService->generateCashTransferNumber($fromStoreId, $transactionDate);

                $record = CashTransfer::create([
                    'transfer_number' => $transferNumber,
                    'from_store_id' => $fromStoreId,
                    'to_store_id' => $toStoreId,
                    'amount' => $amount,
                    'transaction_date' => $transactionDate->toDateString(),
                    'notes' => $data['notes'] ?? null,
                    'attachment_path' => $data['attachment_path'] ?? null,
                    'status' => 'pending',
                    'created_by' => $user?->id,
                ]);

                if ($transactionDate->lt(Carbon::today())) {
                    $fraudNotifier->notifyBackdatedTransaction(
                        'Kirim Cash Cabang',
                        "#{$record->transfer_number}",
                        $transactionDate->translatedFormat('d M Y'),
                        $user
                    );
                }

                return $record;
            });

            $this->notifyReceiverUsers($cashTransfer, $user);

            return $cashTransfer;
        } catch (RuntimeException $e) {
            Notification::make()
                ->danger()
                ->title('Gagal mencatat kirim cash')
                ->body($e->getMessage())
                ->send();

            $this->halt();
        }
    }

    private function notifyReceiverUsers(CashTransfer $cashTransfer, ?User $actor): void
    {
        $fromStore = Store::find($cashTransfer->from_store_id);
        $toStore = Store::find($cashTransfer->to_store_id);

        $recipients = User::where('is_active', true)
            ->where(function ($q) use ($cashTransfer, $toStore) {
                $q->where('store_id', $cashTransfer->to_store_id)
                    ->orWhere('role', 'super_admin');
                if ($toStore?->is_main) {
                    $q->orWhere('role', 'admin_acc');
                }
            })
            ->when($actor?->id, fn ($q) => $q->where('id', '!=', $actor->id))
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::make()
            ->info()
            ->title("Kirim Cash #{$cashTransfer->transfer_number}")
            ->body(sprintf(
                '%s mengirim cash %s dari %s ke %s. Menunggu konfirmasi penerimaan.',
                $actor?->name ?? 'Sistem',
                RupiahInput::format($cashTransfer->amount),
                $fromStore?->name ?? '-',
                $toStore?->name ?? '-',
            ))
            ->actions([
                Action::make('lihat_kirim_cash')
                    ->label('Lihat & Konfirmasi')
                    ->url(CashTransferResource::getUrl('view', ['record' => $cashTransfer->id]))
                    ->markAsRead(),
            ])
            ->sendToDatabase($recipients);
    }
}
