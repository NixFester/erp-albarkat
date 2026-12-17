<?php

namespace App\Policies;

use App\Filament\Support\BranchScope;
use App\Models\CashTransfer;
use App\Models\User;

class CashTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_acc', 'admin_toko', 'admin_gudang'], true);
    }

    public function view(User $user, CashTransfer $cashTransfer): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if (BranchScope::canViewAllStores($user)) {
            return true;
        }

        return $user->store_id !== null
            && in_array((int) $user->store_id, [(int) $cashTransfer->from_store_id, (int) $cashTransfer->to_store_id], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_acc', 'admin_toko', 'admin_gudang'], true);
    }

    public function confirm(User $user, CashTransfer $cashTransfer): bool
    {
        if ($cashTransfer->status !== 'pending') {
            return false;
        }

        if ($user->role === 'super_admin') {
            return true;
        }

        if (! in_array($user->role, ['admin_toko', 'admin_gudang', 'admin_acc'], true)) {
            return false;
        }

        if ($user->store_id !== null && (int) $user->store_id === (int) $cashTransfer->to_store_id) {
            return true;
        }

        return $user->role === 'admin_acc'
            && (bool) $user->store?->is_main
            && (bool) $cashTransfer->toStore?->is_main;
    }

    public function cancel(User $user, CashTransfer $cashTransfer): bool
    {
        if ($cashTransfer->status !== 'pending') {
            return false;
        }

        if ($user->role === 'super_admin') {
            return true;
        }

        return $user->store_id !== null && (int) $user->store_id === (int) $cashTransfer->from_store_id;
    }

    public function delete(User $user, CashTransfer $cashTransfer): bool
    {
        return $user->role === 'super_admin';
    }
}
