<?php

namespace App\Policies;

use App\Models\ProductTransfer;
use App\Models\User;

class ProductTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_gudang', 'admin_toko'], true);
    }

    public function view(User $user, ProductTransfer $transfer): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_gudang', 'admin_toko'], true);
    }

    public function update(User $user, ProductTransfer $transfer): bool
    {
        if ($user->role === 'super_admin') {
            return true;
        }

        if ($user->role === 'admin_toko') {
            return $transfer->type === 'in'
                && $user->store_id !== null
                && (int) $user->store_id === (int) $transfer->to_store_id;
        }

        if ($user->role !== 'admin_gudang') {
            return false;
        }

        return (bool) $user->store?->is_main
            || ($user->store_id !== null && (int) $user->store_id === (int) $transfer->to_store_id);
    }

    public function confirm(User $user, ProductTransfer $transfer): bool
    {
        if ($transfer->type !== 'out' || $transfer->destination_type !== 'store' || $transfer->status !== 'pending') {
            return false;
        }

        if ($user->role === 'super_admin') {
            return true;
        }

        if (! in_array($user->role, ['admin_toko', 'admin_gudang'], true)) {
            return false;
        }

        if ($user->store_id !== null && (int) $user->store_id === (int) $transfer->to_store_id) {
            return true;
        }

        return $user->role === 'admin_gudang'
            && (bool) $user->store?->is_main
            && (bool) $transfer->toStore?->is_main;
    }

    public function cancelTransfer(User $user, ProductTransfer $transfer): bool
    {
        if ($transfer->type !== 'out' || $transfer->destination_type !== 'store' || $transfer->status !== 'pending') {
            return false;
        }

        if ($user->role === 'super_admin') {
            return true;
        }

        if (! in_array($user->role, ['admin_toko', 'admin_gudang'], true)) {
            return false;
        }

        return $user->store_id !== null && (int) $user->store_id === (int) $transfer->from_store_id;
    }

    public function delete(User $user, ProductTransfer $transfer): bool
    {
        if ($user->role === 'super_admin') {
            return true;
        }

        if ($user->role !== 'admin_gudang') {
            return false;
        }

        return (bool) $user->store?->is_main
            || ($user->store_id !== null && in_array((int) $user->store_id, [(int) $transfer->from_store_id, (int) $transfer->to_store_id], true));
    }
}
