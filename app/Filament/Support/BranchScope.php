<?php

namespace App\Filament\Support;

use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class BranchScope
{
    public static function user(?User $user = null): ?User
    {
        return $user ?? Auth::user();
    }

    public static function canViewAllStores(?User $user = null): bool
    {
        $user = static::user($user);
        if (! $user || $user->role === 'admin_gudang') {
            return false;
        }

        return $user->role === 'super_admin' || (bool) $user->store?->is_main;
    }

    public static function effectiveStoreId(?User $user = null): ?int
    {
        $user = static::user($user);
        if (! $user || static::canViewAllStores($user)) {
            return null;
        }

        return $user->store_id ? (int) $user->store_id : null;
    }

    public static function defaultStoreId(?User $user = null): ?int
    {
        $user = static::user($user);
        if ($user?->store_id) {
            return (int) $user->store_id;
        }

        $mainId = Store::where('is_main', true)->value('id');
        if ($mainId) {
            return (int) $mainId;
        }

        $firstId = Store::value('id');

        return $firstId ? (int) $firstId : null;
    }

    public static function roleLabel(?string $role): string
    {
        return match ($role) {
            'super_admin' => 'Super Admin',
            'admin_toko' => 'Admin Toko',
            'admin_gudang' => 'Admin Gudang',
            'admin_acc' => 'Admin Keuangan',
            default => $role ? ucwords(str_replace('_', ' ', $role)) : '-',
        };
    }

    public static function attachmentUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        return asset('storage/'.ltrim($path, '/'));
    }
}
