<?php

namespace App\Policies;

use App\Filament\Support\BranchScope;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_toko', 'admin_gudang', 'admin_acc'], true);
    }

    public function view(User $user, Invoice $invoice): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if (BranchScope::canViewAllStores($user)) {
            return true;
        }

        $storeId = $invoice->from_store_id ?? $invoice->productTransfer?->from_store_id;

        return $user->store_id !== null && (int) $user->store_id === (int) $storeId;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_toko', 'admin_gudang'], true);
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return false;
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return false;
    }

    public function cancel(User $user, Invoice $invoice): bool
    {
        if ($user->role === 'super_admin') {
            return true;
        }

        if (! in_array($user->role, ['admin_toko', 'admin_gudang'], true)) {
            return false;
        }

        if (BranchScope::canViewAllStores($user)) {
            return true;
        }

        $storeId = $invoice->from_store_id ?? $invoice->productTransfer?->from_store_id;

        return $user->store_id !== null && (int) $user->store_id === (int) $storeId;
    }

    public function addPayment(User $user, Invoice $invoice): bool
    {
        if (in_array($user->role, ['super_admin', 'admin_acc'], true)) {
            return true;
        }

        if (! in_array($user->role, ['admin_toko', 'admin_gudang'], true)) {
            return false;
        }

        if (BranchScope::canViewAllStores($user)) {
            return true;
        }

        $storeId = $invoice->from_store_id ?? $invoice->productTransfer?->from_store_id;

        return $user->store_id !== null && (int) $user->store_id === (int) $storeId;
    }
}
