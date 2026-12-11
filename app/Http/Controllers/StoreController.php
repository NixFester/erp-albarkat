<?php

namespace App\Http\Controllers;

use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class StoreController extends Controller
{
    public function index()
    {
        if (auth()->user()?->role !== 'super_admin') {
            abort(403);
        }

        $stores = Store::all();

        $totalStores = $stores->count();
        $totalMainStores = $stores->where('is_main', true)->count();
        $totalBranchStores = $stores->where('is_main', false)->count();

        return Inertia::render('cabang/cabang', [
            'stores' => $stores,
            'totalStores' => $totalStores,
            'totalMainStores' => $totalMainStores,
            'totalBranchStores' => $totalBranchStores,
        ]);
    }

    public function store(Request $request)
    {
        if (auth()->user()?->role !== 'super_admin') {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:stores,code',
            'phone_number' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'email' => 'nullable|email|max:255',
            'fax' => 'nullable|string|max:20',
            'website' => 'nullable|string|max:255',
            'is_main' => 'boolean',
        ]);

        $store = Store::create($validated);

        return redirect()->back()->with('message', 'Cabang berhasil ditambahkan');
    }

    public function update(Request $request, Store $store)
    {
        if (auth()->user()?->role !== 'super_admin') {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', 'max:50', Rule::unique('stores')->ignore($store->id)],
            'phone_number' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'email' => 'nullable|email|max:255',
            'fax' => 'nullable|string|max:20',
            'website' => 'nullable|string|max:255',
            'is_main' => 'boolean',
        ]);

        $store->update($validated);

        return redirect()->back()->with('message', 'Cabang berhasil diperbarui');
    }

    public function destroy(Store $store)
    {
        if (auth()->user()?->role !== 'super_admin') {
            abort(403);
        }

        if ($store->is_main) {
            return redirect()->back()->with('error', 'Cabang utama tidak dapat dihapus');
        }

        if ($store->products()->exists()) {
            return redirect()->back()->with('error', 'Cabang masih memiliki produk, tidak dapat dihapus');
        }

        $store->delete();

        return redirect()->back()->with('message', 'Cabang berhasil dihapus');
    }

    public function list(Request $request)
    {
        $userStoreId = $request->user()->store_id;
        $stores = Store::select('id', 'name')
            ->when($userStoreId, function ($q) use ($userStoreId) {
                $q->where('id', '!=', $userStoreId);
            })
            ->get();
        return response()->json($stores);
    }
}
