<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $mainStore = \App\Models\Store::where('is_main', true)->first();
        User::create([
            'email' => 'superadmin@gmail.com',
            'name' => 'Super Admin',
            'initials' => 'SAD',
            'username' => 'superadmin',
            'password' => Hash::make('superadmin'),
            'store_id' => $mainStore ? $mainStore->id : null,
            'role' => 'super_admin',
        ]);
    }
}
