<?php

namespace App\Policies;

use App\Models\PendingPayment;
use App\Models\User;

class PendingPaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_toko', 'admin_acc'], true);
    }

    public function view(User $user, PendingPayment $pendingPayment): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->role === 'super_admin' || $user->store?->is_main) {
            return true;
        }

        return $user->store_id !== null && (int) $user->store_id === (int) $pendingPayment->store_id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_toko', 'admin_acc'], true);
    }

    public function update(User $user, PendingPayment $pendingPayment): bool
    {
        return $user->role === 'super_admin'
            || ($user->role === 'admin_acc' && (bool) $user->store?->is_main);
    }

    public function delete(User $user, PendingPayment $pendingPayment): bool
    {
        return $user->role === 'super_admin';
    }
}
