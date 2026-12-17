<?php

namespace App\Policies;

use App\Filament\Support\BranchScope;
use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_toko', 'admin_gudang', 'admin_acc'], true);
    }

    public function view(User $user, Expense $expense): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if (BranchScope::canViewAllStores($user)) {
            return true;
        }

        return $user->store_id !== null && (int) $user->store_id === (int) $expense->store_id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin_toko', 'admin_gudang', 'admin_acc'], true);
    }

    public function update(User $user, Expense $expense): bool
    {
        return $user->role === 'super_admin'
            || ($user->role === 'admin_acc' && (bool) $user->store?->is_main);
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $user->role === 'super_admin';
    }
}
