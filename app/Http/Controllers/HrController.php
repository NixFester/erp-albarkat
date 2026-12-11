<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HrController extends Controller
{
    public function index()
    {
        // Only allow super_admin to access this
        if (auth()->user()?->role !== 'super_admin') {
            abort(403);
        }

        $users = User::all();
        $totalUsers = $users->count();
        $totalAdmins = $users->where('role', 'admin')->count();
        $totalSuperAdmins = $users->where('role', 'super_admin')->count();
        $stores = \App\Models\Store::all(['id', 'name']);

        return Inertia::render('hr/users', [
            'totalUsers' => $totalUsers,
            'totalAdmins' => $totalAdmins,
            'totalSuperAdmins' => $totalSuperAdmins,
            'users' => $users,
            'stores' => $stores
        ]);
    }

    public function store(Request $request)
    {
        // Only allow super_admin to access this
        if (auth()->user()?->role !== 'super_admin') {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'username' => 'required|string|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'password_confirmation' => 'required',
            'role' => 'required|string|in:super_admin,admin_gudang,admin_acc,admin_toko',
            'store_id' => 'nullable|exists:stores,id',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'store_id' => $validated['store_id'],
        ]);

        return redirect()->back()->with('message', 'User created successfully');
    }

    public function update(Request $request, User $user)
    {
        // Only allow super_admin to access this
        if (auth()->user()?->role !== 'super_admin') {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'username' => ['required', 'string', Rule::unique('users')->ignore($user->id)],
            'role' => 'required|string|in:super_admin,admin_gudang,admin_acc,admin_toko',
            'store_id' => 'nullable|exists:stores,id',
        ]);

        if ($request->filled('password')) {
            // Validate password and confirmation match
            $request->validate([
                'password' => 'required|string|min:8|confirmed',
                'password_confirmation' => 'required',
            ]);

            $validated['password'] = Hash::make($request->password);
        }

        $user->update($validated);

        return redirect()->back()->with('message', 'User updated successfully');
    }

    public function destroy(User $user)
    {
        // Only allow super_admin to access this
        if (auth()->user()?->role !== 'super_admin') {
            abort(403);
        }

        // Don't allow deleting yourself
        if ($user->id === auth()->id()) {
            return redirect()->back()->with('error', 'You cannot delete your own account');
        }

        $user->delete();

        return redirect()->back()->with('message', 'User deleted successfully');
    }
}
