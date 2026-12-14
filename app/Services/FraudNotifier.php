<?php

namespace App\Services;

use App\Filament\Support\RupiahInput;
use App\Models\Invoice;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;

class FraudNotifier
{
    /**
     * Notify all active Super Admins when one or more invoice items are sold
     * below their catalog price.
     *
     * @param  array<int, array{name: string, catalog_price: float, sold_price: float}>  $discountedItems
     */
    public function notifyPriceBelowCatalog(Invoice $invoice, array $discountedItems, ?User $actor = null): void
    {
        if (empty($discountedItems)) {
            return;
        }

        $recipients = $this->superAdmins();
        if ($recipients->isEmpty()) {
            return;
        }

        $actorName = $actor?->name ?? 'Sistem';
        $storeName = $invoice->fromStore?->name ?? '-';
        $lines = array_map(
            fn (array $item): string => sprintf(
                '%s (%s → %s)',
                $item['name'],
                RupiahInput::format($item['catalog_price']),
                RupiahInput::format($item['sold_price']),
            ),
            $discountedItems
        );

        Notification::make()
            ->warning()
            ->title("Harga Berbeda pada Invoice #{$invoice->invoice_number}")
            ->body("{$actorName} ({$storeName}) menjual di bawah harga katalog: " . implode(', ', $lines))
            ->actions([
                Action::make('lihat_invoice')
                    ->label('Lihat Invoice')
                    ->url($this->invoiceUrl($invoice))
                    ->markAsRead(),
            ])
            ->sendToDatabase($recipients);
    }

    /**
     * Notify all active Super Admins when an invoice is cancelled.
     */
    public function notifyInvoiceCancelled(Invoice $invoice, ?User $actor = null): void
    {
        $recipients = $this->superAdmins();
        if ($recipients->isEmpty()) {
            return;
        }

        $actorName = $actor?->name ?? 'Sistem';
        $storeName = $invoice->fromStore?->name ?? '-';
        $total = RupiahInput::format($invoice->total_amount);

        Notification::make()
            ->danger()
            ->title("Invoice #{$invoice->invoice_number} Dibatalkan")
            ->body("Dibatalkan oleh {$actorName} ({$storeName}). Nilai invoice: {$total}.")
            ->actions([
                Action::make('lihat_invoice')
                    ->label('Lihat Invoice')
                    ->url($this->invoiceUrl($invoice))
                    ->markAsRead(),
            ])
            ->sendToDatabase($recipients);
    }

    /**
     * Notify all active Super Admins when a financial record is edited or deleted
     * by a non-super-admin user.
     */
    public function notifyFinancialRecordModified(
        string $category,
        string $action,
        string $description,
        float $amount,
        ?string $storeName,
        ?User $actor = null,
    ): void {
        if ($actor?->role === 'super_admin') {
            return;
        }

        $recipients = $this->superAdmins();
        if ($recipients->isEmpty()) {
            return;
        }

        $actorName = $actor?->name ?? 'Sistem';
        $branch = $storeName ?? '-';
        $formattedAmount = RupiahInput::format($amount);

        Notification::make()
            ->warning()
            ->title("{$category} {$action}")
            ->body("{$actorName} ({$branch}) melakukan {$action} pada {$category}: {$description} ({$formattedAmount}).")
            ->sendToDatabase($recipients);
    }

    /**
     * Notify all active Super Admins when a transaction is recorded with a backdated date.
     */
    public function notifyBackdatedTransaction(
        string $category,
        string $reference,
        string $transactionDate,
        ?User $actor = null,
    ): void {
        $recipients = $this->superAdmins();
        if ($recipients->isEmpty()) {
            return;
        }

        $actorName = $actor?->name ?? 'Sistem';

        Notification::make()
            ->warning()
            ->title("Tanggal Mundur ({$category})")
            ->body("{$actorName} menginput {$category} {$reference} dengan tanggal transaksi {$transactionDate}.")
            ->sendToDatabase($recipients);
    }

    /**
     * @return Collection<int, User>
     */
    private function superAdmins(): Collection
    {
        return User::where('role', 'super_admin')
            ->where('is_active', true)
            ->get();
    }

    private function invoiceUrl(Invoice $invoice): string
    {
        if (\Illuminate\Support\Facades\Route::has('filament.baru.resources.invoices.view')) {
            return route('filament.baru.resources.invoices.view', ['record' => $invoice->id]);
        }

        return route('sales.show', $invoice->id);
    }
}
