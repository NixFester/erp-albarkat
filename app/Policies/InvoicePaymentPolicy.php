<?php

namespace App\Policies;

use App\Models\InvoicePayment;
use App\Models\User;

class InvoicePaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_acc', 'admin_toko'], true);
    }

    public function view(User $user, InvoicePayment $invoicePayment): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->role === 'super_admin' || $user->store?->is_main) {
            return true;
        }

        $invoice = $invoicePayment->invoice;
        $storeId = $invoice?->from_store_id ?? $invoice?->productTransfer?->from_store_id;

        return $user->store_id !== null && (int) $user->store_id === (int) $storeId;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, InvoicePayment $invoicePayment): bool
    {
        return false;
    }

    public function delete(User $user, InvoicePayment $invoicePayment): bool
    {
        return false;
    }
}
