<?php

namespace App\Policies;

use App\Models\Store;
use App\Models\User;

class StorePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'super_admin';
    }

    public function view(User $user, Store $store): bool
    {
        return $user->role === 'super_admin';
    }

    public function create(User $user): bool
    {
        return $user->role === 'super_admin';
    }

    public function update(User $user, Store $store): bool
    {
        return $user->role === 'super_admin';
    }

    public function delete(User $user, Store $store): bool
    {
        return $user->role === 'super_admin';
    }
}
