<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\PendingPayment;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Product;
use App\Models\ProductTransfer;
use App\Models\ProductTransferPayment;
use App\Models\ProductTransferItem;
use App\Models\ProductVariant;
use App\Models\ProductVariantSize;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class GudangController extends Controller
{
    public function index(Request $request)
    {
        $store = $request->user()->store;
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();

        if ($store && $store->is_main) {
            // Main store: count all product sizes (carpet units) from all stores
            $totalProduct = ProductVariantSize::withSum('inventory', 'qty')->get()->sum('inventory_sum_qty');

            // Count outgoing from transfers (exclude transfers whose linked invoice
            // was cancelled — that stock has been returned).
            $transferOutgoing = ProductTransferItem::whereHas('productTransfer', function ($q) use ($todayStart, $todayEnd) {
                $q->where('type', 'out')
                    ->whereBetween('created_at', [$todayStart, $todayEnd])
                    ->where(function ($sub) {
                        $sub->whereDoesntHave('invoice')
                            ->orWhereHas('invoice', fn ($iq) => $iq->where('is_cancelled', false));
                    });
            })->sum(DB::raw('qty - COALESCE(returned_qty, 0)'));

            // Count outgoing from direct sales (invoices without transfers)
            $salesOutgoing = DB::table('invoice_items')
                ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->whereNull('invoices.product_transfer_id')
                ->where('invoices.is_cancelled', false)
                ->whereBetween('invoices.created_at', [$todayStart, $todayEnd])
                ->sum('invoice_items.qty');

            $totalOutgoing = $transferOutgoing + $salesOutgoing;

            $totalIncoming = ProductTransferItem::whereHas('productTransfer', function ($q) use ($store, $todayStart, $todayEnd) {
                $q->where('type', 'in')->whereBetween('created_at', [$todayStart, $todayEnd]);
            })->sum('qty');
        } else {
            // Other stores: count only for this store
            $totalProduct = ProductVariantSize::whereHas('inventory', function ($q) use ($store) {
                $q->where('store_id', $store->id);
            })->with(['inventory' => function ($q) use ($store) {
                $q->where('store_id', $store->id);
            }])->get()->sum(function ($size) use ($store) {
                return $size->inventory->sum('qty');
            });

            // Count outgoing from transfers (exclude transfers whose linked invoice
            // was cancelled — that stock has been returned).
            $transferOutgoing = ProductTransferItem::whereHas('productTransfer', function ($q) use ($store, $todayStart, $todayEnd) {
                $q->where('type', 'out')
                    ->where('from_store_id', $store->id)
                    ->whereBetween('created_at', [$todayStart, $todayEnd])
                    ->where(function ($sub) {
                        $sub->whereDoesntHave('invoice')
                            ->orWhereHas('invoice', fn ($iq) => $iq->where('is_cancelled', false));
                    });
            })->sum(DB::raw('qty - COALESCE(returned_qty, 0)'));

            // Count outgoing from direct sales (invoices without transfers)
            $salesOutgoing = DB::table('invoice_items')
                ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->whereNull('invoices.product_transfer_id')
                ->where('invoices.is_cancelled', false)
                ->where('invoices.from_store_id', $store->id)
                ->whereBetween('invoices.created_at', [$todayStart, $todayEnd])
                ->sum('invoice_items.qty');

            $totalOutgoing = $transferOutgoing + $salesOutgoing;

            $totalIncoming = ProductTransferItem::whereHas('productTransfer', function ($q) use ($store, $todayStart, $todayEnd) {
                $q->where('type', 'in')
                    ->where('to_store_id', $store->id)
                    ->whereBetween('created_at', [$todayStart, $todayEnd]);
            })->sum('qty');
        }

        // Fetch all stores for main users (for filter options)
        $stores = [];
        if ($store && $store->is_main) {
            $stores = \App\Models\Store::select('id', 'name')->orderBy('name')->get();
        }

        return Inertia::render('gudang/gudang', [
            'totalProduct' => $totalProduct,
            'totalOutgoing' => $totalOutgoing,
            'totalIncoming' => $totalIncoming,
            'stores' => $stores,
            'user' => $request->user()->only(['id', 'name', 'store_id']) + ['store' => $store ? ['id' => $store->id, 'is_main' => (bool) $store->is_main] : null],
        ]);
    }

    // Example: show all products for the current user's store
    public function products(Request $request)
    {
        $store = $request->user()->store;
        $products = Product::select('id', 'name')
            ->with(['variants.sizes.inventory' => function ($q) use ($store) {
                if ($this->canViewAllStores()) {
                    // Super admin / admin gudang: get all inventory from all stores
                    // No filter
                } else if ($store) {
                    // Other roles: filter by current store
                    $q->where('store_id', $store->id);
                }
            }])
            ->get()
            ->map(function ($product) use ($store) {
                $qty = 0;
                foreach ($product->variants as $variant) {
                    foreach ($variant->sizes as $size) {
                        $qty += $size->inventory->sum('qty');
                    }
                }
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'qty' => $qty > 0 ? $qty : 0, // Show 0 if no inventory
                ];
            });
        return response()->json($products);
    }

    /**
     * Only super admins and warehouse admins may view stock across all stores.
     * Branch admins (admin_toko) and other roles only see their own store.
     */
    private function canViewAllStores(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin_gudang'], true);
    }

    /**
     * Export master product stock detail per store.
     * Returns rows: product | variant | ketebalan | size | store | qty.
     * Only super admins and warehouse admins see all stores; others are
     * limited to their own store.
     */
    public function exportProducts(Request $request)
    {
        $store = $request->user()->store;
        $viewAllStores = $this->canViewAllStores();

        $products = Product::select('id', 'name')
            ->with([
                'variants.sizes.inventory' => function ($q) use ($store, $viewAllStores) {
                    if (!$viewAllStores && $store) {
                        $q->where('store_id', $store->id);
                    }
                },
                'variants.sizes.inventory.store',
            ])
            ->orderBy('name')
            ->get();

        $rows = [];
        foreach ($products as $product) {
            foreach ($product->variants as $variant) {
                foreach ($variant->sizes as $size) {
                    $inventories = $size->inventory;
                    if ($inventories->isEmpty()) {
                        $rows[] = [
                            'product' => $product->name,
                            'variant' => $variant->name,
                            'ketebalan' => $variant->ketebalan ?? '',
                            'size' => $size->size,
                            'store' => '',
                            'qty' => 0,
                        ];
                        continue;
                    }
                    foreach ($inventories as $inv) {
                        $rows[] = [
                            'product' => $product->name,
                            'variant' => $variant->name,
                            'ketebalan' => $variant->ketebalan ?? '',
                            'size' => $size->size,
                            'store' => $inv->store?->name ?? '',
                            'qty' => (int) $inv->qty,
                        ];
                    }
                }
            }
        }

        return response()->json(['rows' => $rows]);
    }

    public function show($id, Request $request)
    {
        $store = $request->user()->store;
        $product = Product::with(['variants.sizes' => function ($q) use ($store) {
            $q->with(['inventory' => function ($q2) use ($store) {
                if ($store && $store->is_main) {
                    // All stores
                } else {
                    $q2->where('store_id', $store->id);
                }
            }]);
        }])->findOrFail($id);

        $productData = [
            'id' => $product->id,
            'name' => $product->name,
            'variants' => $product->variants->map(function ($variant) {
                return [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'ketebalan' => $variant->ketebalan,
                    'image' => $variant->image,
                    'sizes' => $variant->sizes->map(function ($size) {
                        $qty = $size->inventory->sum('qty');
                        return [
                            'id' => $size->id,
                            'size' => $size->size,
                            'price' => $size->price,
                            'qty' => $qty,
                        ];
                    }),
                ];
            }),
        ];
        return inertia('gudang/gudang-detail', [
            'product' => $productData,
        ]);
    }

    public function showDetail($id, Request $request)
    {
        $store = $request->user()->store;
        $product = Product::with(['variants.sizes' => function ($q) use ($store) {
            $q->with(['inventory' => function ($q2) use ($store) {
                if ($store && $store->is_main) {
                    // All stores
                } else {
                    $q2->where('store_id', $store->id);
                }
            }]);
        }])->findOrFail($id);

        $productData = [
            'id' => $product->id,
            'name' => $product->name,
            'variants' => $product->variants->map(function ($variant) {
                return [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'ketebalan' => $variant->ketebalan,
                    'image' => $variant->image,
                    'sizes' => $variant->sizes->map(function ($size) {
                        $qty = $size->inventory->sum('qty');
                        return [
                            'id' => $size->id,
                            'size' => $size->size,
                            'price' => $size->price,
                            'qty' => $qty,
                        ];
                    }),
                ];
            }),
        ];
        return response()->json($productData);
    }

    public function stockAvailability($variantId, Request $request)
    {
        $store = $request->user()->store;
        $variant = ProductVariant::with(['sizes.inventory.store'])->findOrFail($variantId);
        $data = $variant->sizes->map(function ($size) use ($store) {
            $inventories = $size->inventory;

            return [
                'id' => $size->id,
                'size' => $size->size,
                'inventories' => $inventories->map(function ($inv) {
                    return [
                        'store' => $inv->store->name,
                        'qty' => $inv->qty,
                    ];
                })->values(),
            ];
        });
        return response()->json([
            'variant' => [
                'id' => $variant->id,
                'name' => $variant->name,
                'ketebalan' => $variant->ketebalan,
                'sizes' => $data,
            ]
        ]);
    }

    /**
     * Only warehouse admins and super admins may edit stock & price (catalog
     * mutations). Branch admins (admin_toko) and other roles are blocked.
     */
    private function authorizeStockPriceEdit(): void
    {
        $role = auth()->user()?->role;
        if (!in_array($role, ['super_admin', 'admin_gudang'], true)) {
            abort(403, 'Hanya Admin Gudang yang dapat mengubah stok & harga.');
        }
    }

    // POST /gudang/products - create product with variants and sizes
    public function store(Request $request)
    {
        $this->authorizeStockPriceEdit();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'variants' => 'nullable|array',
            'variants.*.name' => 'required_with:variants|string|max:255',
            'variants.*.ketebalan' => 'nullable|string|max:255',
            'variants.*.sizes' => 'required_with:variants|array|min:1',
            'variants.*.sizes.*.size' => 'required_with:variants.*.sizes|string|max:255',
            'variants.*.sizes.*.price' => 'nullable|numeric',
            'variants.*.sizes.*.qty' => 'nullable|numeric',
        ]);

        // Check if DB transactions should be used (default to true if not specified)
        $useTransaction = env('DB_TRANS', true);

        if ($useTransaction) {
            DB::beginTransaction();
            Log::info('Using DB transactions for product creation');
        } else {
            Log::info('Not using DB transactions for product creation (disabled in env)');
        }

        try {
            $product = Product::create([
                'name' => $validated['name'],
            ]);
            if (!empty($validated['variants'])) {
                foreach ($validated['variants'] as $variantData) {
                    $variant = $product->variants()->create([
                        'name' => $variantData['name'],
                        'ketebalan' => $variantData['ketebalan'],
                    ]);
                    foreach ($variantData['sizes'] as $sizeData) {
                        $size = $variant->sizes()->create([
                            'size' => $sizeData['size'],
                            'price' => $sizeData['price'] ?? null,
                        ]);
                        // Optionally create inventory for current store
                        if (isset($sizeData['qty']) && $request->user()->store_id) {
                            $size->inventory()->create([
                                'store_id' => $request->user()->store_id,
                                'qty' => $sizeData['qty'],
                            ]);
                        }
                    }
                }
            }

            // Commit transaction if transactions are being used
            if ($useTransaction) {
                DB::commit();
                Log::info('DB transaction committed successfully for product creation');
            }

            return response()->json(['success' => true, 'product_id' => $product->id]);
        } catch (\Exception $e) {
            // Roll back transaction if transactions are being used
            if ($useTransaction) {
                DB::rollBack();
                Log::info('DB transaction rolled back for product creation due to error');
            }
            return response()->json(['message' => 'Gagal menyimpan produk', 'error' => $e->getMessage()], 500);
        }
    }

    // GET /gudang/products/import/stores - stores selectable in the import template
    public function importStores()
    {
        $this->authorizeStockPriceEdit();

        return response()->json([
            'stores' => Store::select('id', 'name', 'code', 'is_main')->orderByDesc('is_main')->orderBy('name')->get(),
            'default_store' => auth()->user()?->store?->name,
        ]);
    }

    /**
     * POST /gudang/products/import - batch insert barang from the Excel template.
     *
     * Each row is one size: MERK / VARIAN / KETEBALAN / UKURAN / HARGA / QTY / TOKO.
     * Merk and varian are matched case-insensitively against existing data and reused;
     * a size that already exists under the same merk + varian is skipped, never overwritten.
     * With dry_run=true nothing is written and the per-row result is returned as a preview.
     * Without it the import is all-or-nothing: any row error rejects the whole file.
     */
    public function importProducts(Request $request)
    {
        $this->authorizeStockPriceEdit();

        $request->validate([
            'dry_run' => 'sometimes|boolean',
            'rows' => 'required|array|min:1|max:2000',
            'rows.*' => 'array',
        ], [
            'rows.required' => 'File tidak berisi data barang.',
            'rows.max' => 'Maksimal 2000 baris per import.',
        ]);

        $dryRun = $request->boolean('dry_run');
        $norm = fn ($v) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $v)));
        $clean = fn ($v) => preg_replace('/\s+/u', ' ', trim((string) $v));
        // Accepts numbers and text like "Rp 1.500.000", "1,500,000" or "1500,5"
        $parseNumber = function ($v) {
            if ($v === null || is_int($v) || is_float($v)) {
                return $v;
            }
            $s = preg_replace('/^rp\.?|\s/iu', '', trim((string) $v));
            if (preg_match('/^\d{1,3}([.,])\d{3}(\1\d{3})*$/', $s)) {
                return str_replace(['.', ','], '', $s);
            }
            return $s === '' ? null : str_replace(',', '.', $s);
        };

        $stores = Store::select('id', 'name', 'code')->get();
        $storeByKey = [];
        foreach ($stores as $s) {
            $storeByKey[$norm($s->name)] = $s;
            if ($s->code) {
                $storeByKey[$norm($s->code)] = $s;
                $storeByKey[str_replace(' ', '', $norm($s->code))] ??= $s; // "PST01" = "PST 01"
            }
        }
        // Common names for the main warehouse, e.g. "Gudang Utama" or "Pusat"
        $mainStore = Store::where('is_main', true)->orderBy('id')->first();
        if ($mainStore) {
            foreach (['gudang utama', 'gudang pusat', 'toko pusat', 'pusat', 'utama', 'gudang'] as $alias) {
                $storeByKey[$alias] ??= $mainStore;
            }
        }
        $defaultStoreId = $request->user()->store_id;

        // Existing catalog, keyed by normalised names
        $existingProducts = [];
        foreach (Product::with('variants.sizes:id,product_variant_id,size')->get(['id', 'name']) as $p) {
            $variants = [];
            foreach ($p->variants as $v) {
                $sizes = [];
                foreach ($v->sizes as $sz) {
                    $sizes[$norm($sz->size)] = $sz->id;
                }
                $variants[$norm($v->name)] = ['id' => $v->id, 'sizes' => $sizes];
            }
            $existingProducts[$norm($p->name)] = ['id' => $p->id, 'variants' => $variants];
        }

        $results = [];
        $plan = [];          // sizeKey => [merk, varian, ketebalan, ukuran, harga, stocks[storeId => qty]]
        $seenRowKeys = [];   // sizeKey|storeId => excel row number

        foreach ($request->input('rows') as $i => $raw) {
            $rowNo = (int) ($raw['row'] ?? $i + 2);
            $data = [
                'merk' => $clean($raw['merk'] ?? ''),
                'varian' => $clean($raw['varian'] ?? ''),
                'ketebalan' => $clean($raw['ketebalan'] ?? ''),
                'ukuran' => $clean($raw['ukuran'] ?? ''),
                'harga' => $parseNumber($raw['harga'] ?? null),
                'qty' => ($raw['qty'] ?? '') === '' || ($raw['qty'] ?? null) === null ? 0 : $raw['qty'],
                'toko' => $clean($raw['toko'] ?? ''),
            ];

            $validator = \Illuminate\Support\Facades\Validator::make($data, [
                'merk' => 'required|string|max:255',
                'varian' => 'required|string|max:255',
                'ketebalan' => 'nullable|string|max:255',
                'ukuran' => 'required|string|max:255',
                'harga' => 'required|numeric|min:0|max:9999999999',
                'qty' => 'required|integer|min:0|max:1000000',
            ], [
                'merk.required' => 'MERK wajib diisi',
                'varian.required' => 'VARIAN wajib diisi',
                'ukuran.required' => 'UKURAN wajib diisi',
                'harga.required' => 'HARGA wajib diisi',
                'harga.numeric' => 'HARGA harus berupa angka',
                'harga.min' => 'HARGA tidak boleh negatif',
                'qty.integer' => 'QTY harus bilangan bulat',
                'qty.min' => 'QTY tidak boleh negatif',
                '*.max' => ':attribute terlalu panjang/besar',
            ]);

            $errors = $validator->errors()->all();

            $storeId = $defaultStoreId;
            $storeName = $request->user()->store?->name;
            if ($data['toko'] !== '') {
                $store = $storeByKey[$norm($data['toko'])] ?? $storeByKey[str_replace(' ', '', $norm($data['toko']))] ?? null;
                if ($store) {
                    $storeId = $store->id;
                    $storeName = $store->name;
                } else {
                    $errors[] = "TOKO \"{$data['toko']}\" tidak ditemukan. Isi nama atau KODE dari sheet \"Daftar Toko\", atau kosongkan";
                }
            } elseif (!$storeId) {
                $errors[] = 'TOKO wajib diisi (akun Anda tidak terhubung ke toko)';
            }

            $base = ['row' => $rowNo] + array_merge($data, ['toko' => $storeName ?? $data['toko']]);

            if ($errors) {
                $results[] = $base + ['status' => 'error', 'message' => implode('; ', $errors)];
                continue;
            }

            $pKey = $norm($data['merk']);
            $vKey = $norm($data['varian']);
            $sKey = $norm($data['ukuran']);
            $sizeKey = "$pKey|$vKey|$sKey";

            if (isset($existingProducts[$pKey]['variants'][$vKey]['sizes'][$sKey])) {
                $results[] = $base + ['status' => 'skip', 'message' => 'Ukuran sudah ada di master barang, dilewati'];
                continue;
            }

            $dupKey = "$sizeKey|$storeId";
            if (isset($seenRowKeys[$dupKey])) {
                $results[] = $base + ['status' => 'error', 'message' => "Duplikat dengan baris {$seenRowKeys[$dupKey]}"];
                continue;
            }

            if (isset($plan[$sizeKey]) && (float) $plan[$sizeKey]['harga'] !== (float) $data['harga']) {
                $results[] = $base + ['status' => 'error', 'message' => 'HARGA berbeda dengan baris lain untuk ukuran yang sama'];
                continue;
            }

            $seenRowKeys[$dupKey] = $rowNo;
            $plan[$sizeKey] ??= [
                'merk' => $data['merk'],
                'varian' => $data['varian'],
                'ketebalan' => $data['ketebalan'],
                'ukuran' => $data['ukuran'],
                'harga' => $data['harga'],
                'stocks' => [],
            ];
            $plan[$sizeKey]['stocks'][$storeId] = (int) $data['qty'];

            $isNewProduct = !isset($existingProducts[$pKey]);
            $isNewVariant = $isNewProduct || !isset($existingProducts[$pKey]['variants'][$vKey]);
            $results[] = $base + [
                'status' => 'new',
                'message' => $isNewProduct ? 'Merk baru' : ($isNewVariant ? 'Varian baru' : 'Ukuran baru'),
            ];
        }

        $summary = [
            'total' => count($results),
            'new' => count(array_filter($results, fn ($r) => $r['status'] === 'new')),
            'skip' => count(array_filter($results, fn ($r) => $r['status'] === 'skip')),
            'error' => count(array_filter($results, fn ($r) => $r['status'] === 'error')),
        ];

        if ($dryRun) {
            return response()->json(['summary' => $summary, 'rows' => $results]);
        }

        if ($summary['error'] > 0) {
            return response()->json([
                'message' => "Import dibatalkan: {$summary['error']} baris bermasalah. Perbaiki file lalu upload ulang.",
                'summary' => $summary,
                'rows' => $results,
            ], 422);
        }

        if ($summary['new'] === 0) {
            return response()->json([
                'message' => 'Tidak ada barang baru untuk diimport.',
                'summary' => $summary,
                'rows' => $results,
            ], 422);
        }

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        try {
            $created = ['products' => 0, 'variants' => 0, 'sizes' => 0];
            $productIds = array_map(fn ($p) => $p['id'], $existingProducts);
            $variantIds = [];
            foreach ($existingProducts as $pKey => $p) {
                foreach ($p['variants'] as $vKey => $v) {
                    $variantIds["$pKey|$vKey"] = $v['id'];
                }
            }

            foreach ($plan as $item) {
                $pKey = $norm($item['merk']);
                $vKey = $norm($item['varian']);

                if (!isset($productIds[$pKey])) {
                    $productIds[$pKey] = Product::create(['name' => $item['merk']])->id;
                    $created['products']++;
                }

                if (!isset($variantIds["$pKey|$vKey"])) {
                    $variantIds["$pKey|$vKey"] = ProductVariant::create([
                        'product_id' => $productIds[$pKey],
                        'name' => $item['varian'],
                        'ketebalan' => $item['ketebalan'] !== '' ? $item['ketebalan'] : null,
                    ])->id;
                    $created['variants']++;
                }

                $size = ProductVariantSize::create([
                    'product_variant_id' => $variantIds["$pKey|$vKey"],
                    'size' => $item['ukuran'],
                    'price' => $item['harga'],
                ]);
                $created['sizes']++;

                foreach ($item['stocks'] as $storeId => $qty) {
                    $size->inventory()->create(['store_id' => $storeId, 'qty' => $qty]);
                }
            }

            if ($useTransaction) {
                DB::commit();
            }

            Log::info('Product import completed', ['user_id' => $request->user()->id] + $created);

            return response()->json([
                'success' => true,
                'message' => "{$created['sizes']} ukuran berhasil diimport ({$created['products']} merk baru, {$created['variants']} varian baru).",
                'created' => $created,
                'summary' => $summary,
                'rows' => $results,
            ]);
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            Log::error('Product import failed', ['error' => $e->getMessage()]);
            return response()->json(['message' => 'Gagal mengimport barang. Tidak ada data yang disimpan.'], 500);
        }
    }

    // PUT /gudang/products/{id} - update product with variants and sizes
    public function updateProduct(Request $request, $id)
    {
        $this->authorizeStockPriceEdit();
        $product = Product::with('variants.sizes')->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'variants' => 'nullable|array',
            'variants.*.id' => 'nullable|exists:product_variants,id',
            'variants.*.name' => 'required_with:variants|string|max:255',
            'variants.*.ketebalan' => 'nullable|string|max:255',
            'variants.*.sizes' => 'required_with:variants|array|min:1',
            'variants.*.sizes.*.id' => 'nullable|exists:product_variant_sizes,id',
            'variants.*.sizes.*.size' => 'required_with:variants.*.sizes|string|max:255',
            'variants.*.sizes.*.price' => 'nullable|numeric',
            'variants.*.sizes.*.qty' => 'nullable|numeric',
        ]);

        $useTransaction = env('DB_TRANS', true);

        if ($useTransaction) {
            DB::beginTransaction();
        }

        try {
            $product->update(['name' => $validated['name']]);

            $existingVariantIds = $product->variants->pluck('id')->toArray();
            $incomingVariantIds = [];

            if (!empty($validated['variants'])) {
                foreach ($validated['variants'] as $variantData) {
                    if (!empty($variantData['id'])) {
                        $variant = ProductVariant::findOrFail($variantData['id']);
                        $variant->update([
                            'name' => $variantData['name'],
                            'ketebalan' => $variantData['ketebalan'],
                        ]);
                        $incomingVariantIds[] = $variant->id;

                        $existingSizeIds = $variant->sizes->pluck('id')->toArray();
                        $incomingSizeIds = [];

                        foreach ($variantData['sizes'] as $sizeData) {
                            if (!empty($sizeData['id'])) {
                                $size = ProductVariantSize::findOrFail($sizeData['id']);
                                $size->update([
                                    'size' => $sizeData['size'],
                                    'price' => $sizeData['price'] ?? null,
                                ]);
                                $incomingSizeIds[] = $size->id;
                            } else {
                                $size = $variant->sizes()->create([
                                    'size' => $sizeData['size'],
                                    'price' => $sizeData['price'] ?? null,
                                ]);
                                $incomingSizeIds[] = $size->id;
                                if (isset($sizeData['qty']) && $request->user()->store_id) {
                                    $size->inventory()->create([
                                        'store_id' => $request->user()->store_id,
                                        'qty' => $sizeData['qty'],
                                    ]);
                                }
                            }
                        }

                        $sizesToDelete = array_diff($existingSizeIds, $incomingSizeIds);
                        if (!empty($sizesToDelete)) {
                            ProductVariantSize::whereIn('id', $sizesToDelete)->delete();
                        }
                    } else {
                        $variant = $product->variants()->create([
                            'name' => $variantData['name'],
                            'ketebalan' => $variantData['ketebalan'],
                        ]);
                        $incomingVariantIds[] = $variant->id;
                        foreach ($variantData['sizes'] as $sizeData) {
                            $size = $variant->sizes()->create([
                                'size' => $sizeData['size'],
                                'price' => $sizeData['price'] ?? null,
                            ]);
                            if (isset($sizeData['qty']) && $request->user()->store_id) {
                                $size->inventory()->create([
                                    'store_id' => $request->user()->store_id,
                                    'qty' => $sizeData['qty'],
                                ]);
                            }
                        }
                    }
                }
            }

            $variantsToDelete = isset($validated['variants']) ? array_diff($existingVariantIds, $incomingVariantIds) : [];
            if (!empty($variantsToDelete)) {
                ProductVariant::whereIn('id', $variantsToDelete)->delete();
            }

            if ($useTransaction) {
                DB::commit();
            }

            return response()->json(['success' => true, 'product_id' => $product->id]);
        } catch (\Exception $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            return response()->json(['message' => 'Gagal memperbarui produk', 'error' => $e->getMessage()], 500);
        }
    }

    // DELETE /gudang/products/{id} - delete a product
    public function destroyProduct($id)
    {
        $this->authorizeStockPriceEdit();
        $product = Product::findOrFail($id);

        // Check if product has any unpaid invoices referencing its variants/sizes
        $hasUnpaidInvoices = \App\Models\InvoiceItem::whereIn('product_id', [$id])
            ->whereHas('invoice', function ($q) {
                $q->where('is_cancelled', false);
            })->exists();

        if ($hasUnpaidInvoices) {
            return response()->json(['message' => 'Tidak dapat menghapus produk karena masih terkait dengan invoice aktif'], 400);
        }

        $product->delete();

        return response()->json(['success' => true]);
    }

    // POST /gudang/transfer - handle product transfer between stores
    public function transfer(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:in,out',
            // Transfer keluar is only ever store-to-store (cabang). Selling to a
            // customer is handled by creating a penjualan, which auto-generates its
            // own customer transfer.
            'to_store_id' => 'required_if:type,out|exists:stores,id',
            'transaction_date' => 'nullable|date',
            // Incoming transfers (pembelian barang) only: optional supplier and any
            // number of payment links (termin) pointing to invoices kept outside the system.
            'supplier_name' => 'nullable|string|max:255',
            'payments' => 'nullable|array',
            'payments.*' => 'nullable|string|max:2048',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.product_variant_id' => 'required|exists:product_variants,id',
            'items.*.product_variant_size_id' => 'required|exists:product_variant_sizes,id',
            'items.*.qty' => 'required|integer|min:1',
        ]);

        $fromStoreId = $request->user()->store_id; // Get from current user session

        // Check if DB transactions should be used (default to true if not specified)
        $useTransaction = env('DB_TRANS', true);

        if ($useTransaction) {
            DB::beginTransaction();
            Log::info('Using DB transactions for transfer');
        } else {
            Log::info('Not using DB transactions for transfer (disabled in env)');
        }

        try {
            // Get the store information for the store code
            $fromStore = Store::find($fromStoreId);
            $storeCode = $fromStore ? $fromStore->code : 'XX'; // Default to 'XX' if store not found

            // Generate transnumber with format: TRF-{IN/OUT}-YYYYMMDDXXXX{STORECODE}
            $datePrefix = date('Ymd');
            $typePrefix = 'TRF-' . strtoupper($validated['type']) . '-' . $datePrefix;

            // Get the last transaction number with the same date and type prefix
            $lastTransfer = ProductTransfer::where('transnumber', 'like', $typePrefix . '%')
                ->orderBy('id', 'desc')
                ->first();

            $sequence = 1;
            if ($lastTransfer) {
                // Extract the sequence number from the last transnumber (4 digits before store code)
                $pattern = '/^TRF-' . strtoupper($validated['type']) . '-' . $datePrefix . '(\d{4})/';
                if (preg_match($pattern, $lastTransfer->transnumber, $matches)) {
                    $sequence = intval($matches[1]) + 1;
                }
            }

            // Format the sequence with leading zeros (4 digits)
            $sequenceFormatted = str_pad($sequence, 4, '0', STR_PAD_LEFT);

            // Create the final transnumber: TRF-IN/OUT-YYYYMMDDXXXXSTORECODE
            $transnumber = $typePrefix . $sequenceFormatted . $storeCode;

            $transfer = ProductTransfer::create([
                'type' => $validated['type'],
                'transnumber' => $transnumber,
                'destination_type' => 'store',
                'from_store_id' => $fromStoreId, // Use session store
                'to_store_id' => $validated['type'] == 'out' ? ($validated['to_store_id'] ?? null) : $fromStoreId,
                'user_id' => $request->user()->id,
                'supplier_name' => $validated['type'] === 'in' ? ($validated['supplier_name'] ?? null) : null,
            ]);

            // Editable transaction date (grids read off created_at). Keep the current
            // time of day for intra-day ordering; default to now when not provided.
            if ($request->filled('transaction_date')) {
                $transfer->created_at = \Carbon\Carbon::parse($request->transaction_date)->setTimeFrom(now());
                $transfer->save();
            }

            // Payment links (termin) — incoming transfers only. Skip blank rows.
            if ($validated['type'] === 'in' && !empty($validated['payments'])) {
                foreach ($validated['payments'] as $link) {
                    $link = trim((string) $link);
                    if ($link === '') {
                        continue;
                    }
                    ProductTransferPayment::create([
                        'product_transfer_id' => $transfer->id,
                        'link' => $link,
                    ]);
                }
            }

            foreach ($validated['items'] as $item) {
                ProductTransferItem::create([
                    'product_transfer_id' => $transfer->id,
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['product_variant_id'],
                    'product_variant_size_id' => $item['product_variant_size_id'],
                    'qty' => $item['qty'],
                ]);

                // Inventory logic
                // OUT: move stock from the current store to the destination cabang.
                if ($validated['type'] === 'out' && $fromStoreId) {
                    $inv = Inventory::where('store_id', $fromStoreId)
                        ->where('product_variant_size_id', $item['product_variant_size_id'])
                        ->first();
                    if ($inv) {
                        $inv->qty = max(0, $inv->qty - $item['qty']);
                        $inv->save();
                    }

                    if (!empty($validated['to_store_id'])) {
                        $toStoreId = $validated['to_store_id'];
                        $invTarget = Inventory::firstOrCreate([
                            'store_id' => $toStoreId,
                            'product_variant_size_id' => $item['product_variant_size_id'],
                        ], [ 'qty' => 0 ]);
                        $invTarget->qty += $item['qty'];
                        $invTarget->save();
                    }
                }

                // For incoming transfers, always add to the current store
                if ($validated['type'] === 'in') {
                    $toStoreId = $fromStoreId;
                    $inv = Inventory::firstOrCreate([
                        'store_id' => $toStoreId,
                        'product_variant_size_id' => $item['product_variant_size_id'],
                    ], [ 'qty' => 0 ]);
                    $inv->qty += $item['qty'];
                    $inv->save();
                }
            }

            // Commit transaction if transactions are being used
            if ($useTransaction) {
                DB::commit();
                Log::info('DB transaction committed successfully for transfer');
            }

            return response()->json([
                'success' => true,
                'transfer_id' => $transfer->id,
                'transnumber' => $transfer->transnumber
            ]);
        } catch (\Exception $e) {
            // Roll back transaction if transactions are being used
            if ($useTransaction) {
                DB::rollBack();
                Log::info('DB transaction rolled back for transfer due to error');
            }
            return response()->json(['message' => 'Gagal transfer produk', 'error' => $e->getMessage()], 500);
        }
    }

    // Add variant to product
    public function addVariant(Request $request, $id)
    {
        $this->authorizeStockPriceEdit();
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'ketebalan' => 'nullable|string|max:255',
            'sizes' => 'required|string', // Changed from array to string for FormData compatibility
            'image' => 'nullable|image|max:2048', // Max 2MB image
        ]);

        $product = Product::findOrFail($id);

        // Decode JSON string of sizes back to array
        $sizes = json_decode($validated['sizes'], true);

        if (!is_array($sizes)) {
            return response()->json(['message' => 'Format ukuran tidak valid'], 422);
        }

        // Handle image upload if present
        $imageUrl = null;
        $imageCid = null;
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $filename = time() . '_' . $file->getClientOriginalName();
            $defaultDisk = config('filesystems.default');
            $useLocal = in_array($defaultDisk, ['local', 'public']);

            if ($useLocal) {
                $path = $file->storeAs('product-variants', $filename, 'public');
                $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                $imageUrl = $publicBase . '/' . ltrim($path, '/');
            } else {
                $path = $file->storeAs('product-variants', $filename, 'filebase');
                $imageUrl = config('filesystems.disks.filebase.url');

                // Get the CID from Filebase
                $s3Client = new \Aws\S3\S3Client([
                    'version' => 'latest',
                    'region'  => config('filesystems.disks.filebase.region'),
                    'endpoint' => config('filesystems.disks.filebase.endpoint'),
                    'use_path_style_endpoint' => config('filesystems.disks.filebase.use_path_style_endpoint'),
                    'credentials' => [
                        'key'    => config('filesystems.disks.filebase.key'),
                        'secret' => config('filesystems.disks.filebase.secret'),
                    ],
                ]);

                try {
                    $result = $s3Client->headObject([
                        'Bucket' => config('filesystems.disks.filebase.bucket'),
                        'Key'    => $path,
                    ]);

                    // The CID is stored in the metadata
                    $metadata = $result['Metadata'] ?? [];
                    $imageCid = $metadata['cid'] ?? null;

                    // For Filebase, we can also construct a gateway URL using the CID
                    if ($imageCid) {
                        // Create a gateway URL that can be used as an alternative to the S3 URL
                        $imageUrl = $imageUrl . '/' . $imageCid;
                    }
                } catch (\Exception $e) {
                    // Log the error but continue with the regular S3 URL
                    \Illuminate\Support\Facades\Log::error('Failed to retrieve CID for uploaded file: ' . $e->getMessage());
                }
            }
        }

        $variant = $product->variants()->create([
            'name' => $validated['name'],
            'ketebalan' => $validated['ketebalan'],
            'image' => $imageUrl,
        ]);

        foreach ($sizes as $size) {
            if (isset($size['size']) && isset($size['price'])) {
                $variant->sizes()->create([
                    'size' => $size['size'],
                    'price' => $size['price'],
                ]);
            }
        }

        return response()->json(['message' => 'Varian berhasil dibuat!', 'variant' => $variant], 201);
    }

    // Delete variant
    public function deleteVariant($id)
    {
        $this->authorizeStockPriceEdit();
        $variant = ProductVariant::findOrFail($id);
        $variant->delete();
        return response()->json(['success' => true]);
    }

    // Add size to variant
    public function addVariantSize(Request $request)
    {
        $this->authorizeStockPriceEdit();
        $validated = $request->validate([
            'variant_id' => 'required|exists:product_variants,id',
            'size' => 'required|string|max:255',
            'price' => 'required|numeric',
        ]);
        $size = ProductVariantSize::create([
            'product_variant_id' => $validated['variant_id'],
            'size' => $validated['size'],
            'price' => $validated['price'],
        ]);
        return response()->json(['success' => true, 'size' => $size]);
    }

    // Delete size
    public function deleteVariantSize($id)
    {
        $this->authorizeStockPriceEdit();
        $size = ProductVariantSize::findOrFail($id);
        $size->delete();
        return response()->json(['success' => true]);
    }

    // Update variant name and ketebalan
    public function updateVariant(Request $request, $id)
    {
        $this->authorizeStockPriceEdit();
        $variant = ProductVariant::findOrFail($id);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'ketebalan' => 'nullable|string|max:255',
            'image' => 'nullable|image|max:2048',
        ]);

        $data = [
            'name' => $validated['name'],
            'ketebalan' => $validated['ketebalan'],
        ];

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $filename = time() . '_' . $file->getClientOriginalName();
            $defaultDisk = config('filesystems.default');
            $useLocal = in_array($defaultDisk, ['local', 'public']);

            if ($useLocal) {
                $path = $file->storeAs('product-variants', $filename, 'public');
                $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                $data['image'] = $publicBase . '/' . ltrim($path, '/');
            } else {
                $path = $file->storeAs('product-variants', $filename, 'filebase');
                $data['image'] = config('filesystems.disks.filebase.url');
            }
        }

        $variant->update($data);
        return response()->json(['success' => true]);
    }

    // Update variant size and price
    public function updateVariantSize(Request $request, $id)
    {
        $this->authorizeStockPriceEdit();
        $size = ProductVariantSize::findOrFail($id);
        $validated = $request->validate([
            'size' => 'required|string|max:255',
            'price' => 'required|numeric',
        ]);
        $size->update($validated);
        return response()->json(['success' => true]);
    }

    // Add more methods for stock in, stock out, etc. as needed

    // GET /gudang/products/{productId}/variant/{variantId}/sizes?store_id={storeId}
    public function variantSizesStock($productId, $variantId, Request $request)
    {
        $storeId = $request->query('store_id') ?? $request->user()->store_id;
        $variant = ProductVariant::where('id', $variantId)
            ->where('product_id', $productId)
            ->with(['sizes' => function ($q) use ($storeId) {
                $q->with(['inventory' => function ($q2) use ($storeId) {
                    $q2->where('store_id', $storeId);
                }]);
            }])
            ->firstOrFail();

        $sizes = $variant->sizes->map(function ($size) {
            $qty = $size->inventory->sum('qty');
            return [
                'id' => $size->id,
                'size' => $size->size,
                'price' => $size->price,
                'qty' => $qty,
            ];
        });

        return response()->json([
            'variant' => [
                'id' => $variant->id,
                'name' => $variant->name,
                'ketebalan' => $variant->ketebalan,
                'sizes' => $sizes,
            ]
        ]);
    }

    // GET /gudang/products/full - return all products with variants and sizes
    public function productsFull(Request $request)
    {
        $products = Product::with(['variants.sizes'])->get()->map(function ($product) {
            return [
                'id' => $product->id,
                'name' => $product->name
            ];
        });
        return response()->json($products);
    }

    public function stockTransfers(Request $request, $type)
    {
        $startDate = $request->query('startDate');
        $endDate = $request->query('endDate');
        $storeId = $request->query('storeId');
        $search = $request->query('search');
        $supplierSearch = $request->query('supplier_search');

        // Require enough characters before a text search runs — a shorter term would
        // LIKE-match almost everything. The transnumber needs at least its prefix +
        // date (TRF-OUT-YYYYMMDD = 16, TRF-IN-YYYYMMDD = 15); supplier is free text so
        // a small floor is enough. Too-short terms fall back to the date range.
        $minTransnumber = $type === 'out' ? 16 : 15;
        if ($search !== null && mb_strlen(trim($search)) < $minTransnumber) {
            $search = null;
        }
        if ($supplierSearch !== null && mb_strlen(trim($supplierSearch)) < 3) {
            $supplierSearch = null;
        }

        // Searching by transaction/invoice number or by supplier name ignores the
        // date range so the lookup spans all time.
        $ignoreDates = filled($search) || filled($supplierSearch);

        // If endDate is provided, make sure it includes the full day (23:59:59)
        if ($endDate) {
            $endDate = date('Y-m-d 23:59:59', strtotime($endDate));
        }

        $store = $request->user()->store;

        if ($type === 'out') {
            // For 'out' type, combine transfers and direct sales

            // Get transfers query
            $transfersQuery = ProductTransfer::query()
                ->select(
                    'product_transfers.id',
                    'product_transfers.transnumber',
                    'product_transfers.created_at as timestamp',
                    DB::raw("'transfer' as source_type"),
                    'product_transfers.destination_type',
                    'product_transfers.customer_name',
                    'product_transfers.customer_phone',
                    'product_transfers.customer_address',
                    'from_store.name as from_store',
                    DB::raw('CASE WHEN `product_transfers`.`destination_type` = \'customer\' THEN NULL ELSE `to_store`.`name` END as to_store'),
                    'users.initials as pic',
                    DB::raw('CASE WHEN invoices.id IS NOT NULL THEN true ELSE false END as has_invoice'),
                    'invoices.id as invoice_id'
                )
                ->join('users', 'product_transfers.user_id', '=', 'users.id')
                ->join('stores as from_store', 'product_transfers.from_store_id', '=', 'from_store.id')
                ->leftJoin('stores as to_store', 'product_transfers.to_store_id', '=', 'to_store.id')
                ->leftJoin('invoices', 'product_transfers.id', '=', 'invoices.product_transfer_id')
                ->where('product_transfers.type', 'out')
                // Hide transfers whose linked invoice was cancelled (stock has been returned).
                ->where(function ($q) {
                    $q->whereNull('invoices.id')->orWhere('invoices.is_cancelled', false);
                });

            // Get direct sales query (invoices without transfers)
            $salesQuery = \App\Models\Invoice::query()
                ->select(
                    'invoices.id',
                    'invoices.invoice_number as transnumber',
                    'invoices.created_at as timestamp',
                    DB::raw("'sale' as source_type"),
                    DB::raw("'customer' as destination_type"),
                    'invoices.customer_name',
                    'invoices.customer_phone',
                    'invoices.customer_address',
                    'from_store.name as from_store',
                    DB::raw('NULL as to_store'),
                    'users.initials as pic',
                    DB::raw('true as has_invoice'),
                    'invoices.id as invoice_id',
                    DB::raw('(SELECT COALESCE(SUM(qty), 0) FROM invoice_items WHERE invoice_items.invoice_id = invoices.id) as total_qty')
                )
                ->join('users', 'invoices.user_id', '=', 'users.id')
                ->join('stores as from_store', 'invoices.from_store_id', '=', 'from_store.id')
                ->whereNull('invoices.product_transfer_id')
                ->where('invoices.is_cancelled', false);

            // Apply store filters
            if ($store && !$store->is_main) {
                $transfersQuery->where('product_transfers.from_store_id', $store->id);
                $salesQuery->where('invoices.from_store_id', $store->id);
            } elseif ($store && $store->is_main && $storeId) {
                $transfersQuery->where('product_transfers.from_store_id', $storeId);
                $salesQuery->where('invoices.from_store_id', $storeId);
            }

            // Apply number search (transnumber for transfers, invoice_number for direct
            // sales) — this bypasses the date range below.
            if (filled($search)) {
                $transfersQuery->where('product_transfers.transnumber', 'like', "%{$search}%");
                $salesQuery->where('invoices.invoice_number', 'like', "%{$search}%");
            }

            // Apply date filters (skipped when searching by number)
            if ($startDate && $endDate && !$ignoreDates) {
                $transfersQuery->whereBetween('product_transfers.created_at', [$startDate, $endDate]);
                $salesQuery->whereBetween('invoices.created_at', [$startDate, $endDate]);
            }

            // Get results from both queries
            $transfers = $transfersQuery->get();
            $sales = $salesQuery->get();

            // Calculate total quantities for transfers only (sales already have total_qty from query)
            foreach ($transfers as $transfer) {
                $transfer->total_qty = \App\Models\ProductTransferItem::where('product_transfer_id', $transfer->id)->sum('qty');
            }

            // Combine and sort by timestamp
            $combined = $transfers->concat($sales)->sortByDesc('timestamp')->values();

            return response()->json($combined);
        } else {
            // For 'in' type, only show transfers (no direct sales)
            $query = ProductTransfer::query()
                ->select(
                    'product_transfers.id',
                    'product_transfers.transnumber',
                    'product_transfers.created_at as timestamp',
                    DB::raw("'transfer' as source_type"),
                    'product_transfers.destination_type',
                    'product_transfers.customer_name',
                    'product_transfers.customer_phone',
                    'product_transfers.customer_address',
                    'product_transfers.supplier_name',
                    'from_store.name as from_store',
                    DB::raw('CASE WHEN `product_transfers`.`destination_type` = \'customer\' THEN NULL ELSE `to_store`.`name` END as to_store'),
                    'users.initials as pic',
                    DB::raw('CASE WHEN invoices.id IS NOT NULL THEN true ELSE false END as has_invoice')
                )
                ->join('users', 'product_transfers.user_id', '=', 'users.id')
                ->join('stores as from_store', 'product_transfers.from_store_id', '=', 'from_store.id')
                ->leftJoin('stores as to_store', 'product_transfers.to_store_id', '=', 'to_store.id')
                ->leftJoin('invoices', 'product_transfers.id', '=', 'invoices.product_transfer_id')
                ->where('product_transfers.type', $type);

            if ($store && !$store->is_main) {
                $query->where('product_transfers.to_store_id', $store->id);
            } elseif ($store && $store->is_main && $storeId) {
                $query->where('product_transfers.to_store_id', $storeId);
            }

            // Number search bypasses the date range below.
            if (filled($search)) {
                $query->where('product_transfers.transnumber', 'like', "%{$search}%");
            }

            // Supplier search — also bypasses the date range.
            if (filled($supplierSearch)) {
                $query->where('product_transfers.supplier_name', 'like', "%{$supplierSearch}%");
            }

            if ($startDate && $endDate && !$ignoreDates) {
                $query->whereBetween('product_transfers.created_at', [$startDate, $endDate]);
            }

            $transfers = $query->orderBy('product_transfers.created_at', 'desc')->get();

            foreach ($transfers as $transfer) {
                $transfer->total_qty = \App\Models\ProductTransferItem::where('product_transfer_id', $transfer->id)->sum('qty');
                $transfer->payments = ProductTransferPayment::where('product_transfer_id', $transfer->id)
                    ->orderBy('id')
                    ->pluck('link')
                    ->toArray();
            }

            return response()->json($transfers);
        }
    }

    public function transferItems(Request $request, $transferId)
    {
        $sourceType = $request->query('source_type', 'transfer'); // default to transfer for backward compatibility

        if ($sourceType === 'sale') {
            // Handle as invoice/sale
            $items = \App\Models\InvoiceItem::where('invoice_id', $transferId)
                ->join('product_variant_sizes', 'invoice_items.product_variant_size_id', '=', 'product_variant_sizes.id')
                ->join('product_variants', 'product_variant_sizes.product_variant_id', '=', 'product_variants.id')
                ->join('products', 'product_variants.product_id', '=', 'products.id')
                ->select(
                    'invoice_items.id',
                    'products.name as item',
                    'product_variants.name as variant',
                    'product_variant_sizes.size as size',
                    'invoice_items.qty',
                    DB::raw('0 as returned_qty') // Sales can't be returned through this interface
                )
                ->get();
        } else {
            // Handle as transfer (default)
            $items = \App\Models\ProductTransferItem::where('product_transfer_id', $transferId)
                ->join('product_variant_sizes', 'product_transfer_items.product_variant_size_id', '=', 'product_variant_sizes.id')
                ->join('product_variants', 'product_variant_sizes.product_variant_id', '=', 'product_variants.id')
                ->join('products', 'product_variants.product_id', '=', 'products.id')
                ->select(
                    'product_transfer_items.id',
                    'products.name as item',
                    'product_variants.name as variant',
                    'product_variant_sizes.size as size',
                    'product_transfer_items.qty',
                    'product_transfer_items.returned_qty'
                )
                ->get();
        }

        return response()->json($items);
    }

    /**
     * Update an incoming transfer (pembelian barang): supplier name and its payment
     * links (termin). Items/quantities are intentionally not editable here to avoid
     * inventory reconciliation. Payments are replaced with the provided set.
     */
    public function updateTransferIn(Request $request, $id)
    {
        $transfer = ProductTransfer::where('type', 'in')->findOrFail($id);

        // Non-main stores may only edit transfers received by their own store.
        $store = $request->user()->store;
        if ($store && !$store->is_main && $transfer->to_store_id != $store->id) {
            abort(403);
        }

        $validated = $request->validate([
            'supplier_name' => 'nullable|string|max:255',
            'payments' => 'nullable|array',
            'payments.*' => 'nullable|string|max:2048',
        ]);

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        try {
            $transfer->supplier_name = $validated['supplier_name'] ?? null;
            $transfer->save();

            // Replace the payment set with the provided non-empty links.
            $transfer->payments()->delete();
            foreach (($validated['payments'] ?? []) as $link) {
                $link = trim((string) $link);
                if ($link === '') {
                    continue;
                }
                ProductTransferPayment::create([
                    'product_transfer_id' => $transfer->id,
                    'link' => $link,
                ]);
            }

            if ($useTransaction) {
                DB::commit();
            }

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            return response()->json(['message' => 'Gagal memperbarui data', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Detail "Surat Jalan" (delivery note) page for a Barang Keluar row.
     * Handles both sale-generated transfers / manual transfers (source_type=transfer)
     * and legacy direct-sale invoices (source_type=sale).
     */
    public function suratJalan(Request $request, $id)
    {
        $sourceType = $request->query('source_type', 'transfer');
        $data = $this->buildSuratJalanData($sourceType, $id);

        $store = $request->user()->store;
        if ($store && !$store->is_main) {
            $fromStoreId = (int) $data['detail']['from_store_id'];
            $toStoreId = (int) ($data['detail']['to_store']['id'] ?? 0);

            if ($sourceType === 'sale' && $fromStoreId !== (int) $store->id) {
                abort(403);
            }
            if ($sourceType !== 'sale' && $fromStoreId !== (int) $store->id && $toStoreId !== (int) $store->id) {
                abort(403);
            }
        }

        $isAuthorizedToDelete = $store === null || $store->is_main || (int) $data['detail']['from_store_id'] === (int) $store->id;
        $data['detail']['can_delete'] = $isAuthorizedToDelete && !$data['detail']['is_cancelled'];

        $shareUrl = URL::temporarySignedRoute('gudang.surat-jalan.print', now()->addDays(365), [
            'id' => $id,
            'source_type' => $sourceType,
        ]);

        return Inertia::render('gudang/detail-surat-jalan', [
            'suratJalan' => $data['suratJalan'],
            'detail' => $data['detail'],
            'shareUrl' => $shareUrl,
        ]);
    }

    /**
     * Public printable Surat Jalan page (signed URL).
     */
    public function printSuratJalan(Request $request, $id)
    {
        $sourceType = $request->query('source_type', 'transfer');
        $data = $this->buildSuratJalanData($sourceType, $id);

        return Inertia::render('gudang/surat-jalan', [
            'suratJalan' => $data['suratJalan'],
        ]);
    }

    /**
     * Delete an outgoing Surat Jalan (manual transfer or invoice-linked) and reverse stock.
     * When linked to an Invoice, the Invoice is marked cancelled and its pending payments are removed.
     */
    public function destroySuratJalan(Request $request, $id)
    {
        $sourceType = $request->query('source_type', 'transfer');
        $store = $request->user()->store;

        if ($sourceType === 'sale') {
            $invoice = Invoice::with(['items'])->findOrFail($id);

            if ($store && !$store->is_main && (int) $invoice->from_store_id !== (int) $store->id) {
                abort(403, 'Anda tidak memiliki izin untuk menghapus surat jalan ini.');
            }

            if ($invoice->is_cancelled) {
                $alreadyCancelledMsg = 'Invoice terkait surat jalan ini sudah dibatalkan.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $alreadyCancelledMsg], 422);
                }
                return back()->withErrors(['delete' => $alreadyCancelledMsg]);
            }

            $useTransaction = env('DB_TRANS', true);
            if ($useTransaction) {
                DB::beginTransaction();
            }

            try {
                if ($invoice->from_store_id) {
                    foreach ($invoice->items as $item) {
                        $this->incrementInventory($invoice->from_store_id, $item->product_variant_size_id, (int) $item->qty);
                    }
                }

                $invoice->is_cancelled = true;
                $invoice->cancelled_at = now();
                $invoice->cancelled_by = $request->user()->id;
                $invoice->save();

                PendingPayment::where('invoice_id', $invoice->id)->delete();

                if ($useTransaction) {
                    DB::commit();
                }

                if ($request->expectsJson()) {
                    return response()->json(['success' => true]);
                }

                return redirect()->route('gudang', ['tab' => 'stock-out'])
                    ->with('success', 'Surat jalan berhasil dihapus, invoice terkait dibatalkan, dan stok telah dikembalikan.');
            } catch (\Exception $e) {
                if ($useTransaction) {
                    DB::rollBack();
                }
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Gagal menghapus surat jalan', 'error' => $e->getMessage()], 500);
                }
                return back()->withErrors(['delete' => 'Gagal menghapus surat jalan: ' . $e->getMessage()]);
            }
        }

        $transfer = ProductTransfer::with(['items', 'invoice.items'])
            ->where('type', 'out')
            ->findOrFail($id);

        if ($store && !$store->is_main && (int) $transfer->from_store_id !== (int) $store->id) {
            abort(403, 'Anda tidak memiliki izin untuk menghapus surat jalan ini.');
        }

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        try {
            if ($transfer->invoice !== null) {
                $invoice = $transfer->invoice;

                if (!$invoice->is_cancelled) {
                    $originStoreId = $invoice->from_store_id ?? $transfer->from_store_id;
                    if ($originStoreId) {
                        foreach ($invoice->items as $item) {
                            $this->incrementInventory($originStoreId, $item->product_variant_size_id, (int) $item->qty);
                        }
                    }

                    $invoice->is_cancelled = true;
                    $invoice->cancelled_at = now();
                    $invoice->cancelled_by = $request->user()->id;
                    $invoice->save();

                    PendingPayment::where('invoice_id', $invoice->id)->delete();
                }
            } else {
                foreach ($transfer->items as $item) {
                    $qtyToReverse = max(0, (int) $item->qty - (int) ($item->returned_qty ?? 0));
                    if ($qtyToReverse <= 0) {
                        continue;
                    }

                    if ($transfer->from_store_id) {
                        $this->incrementInventory($transfer->from_store_id, $item->product_variant_size_id, $qtyToReverse);
                    }

                    if ($transfer->destination_type === 'store' && $transfer->to_store_id) {
                        $invTo = Inventory::where('store_id', $transfer->to_store_id)
                            ->where('product_variant_size_id', $item->product_variant_size_id)
                            ->first();
                        if ($invTo) {
                            $invTo->qty = max(0, $invTo->qty - $qtyToReverse);
                            $invTo->save();
                        }
                    }
                }
            }

            $transfer->delete();

            if ($useTransaction) {
                DB::commit();
            }

            if ($request->expectsJson()) {
                return response()->json(['success' => true]);
            }

            return redirect()->route('gudang', ['tab' => 'stock-out'])
                ->with('success', 'Surat jalan berhasil dihapus dan stok telah dikembalikan.');
        } catch (\Exception $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Gagal menghapus surat jalan', 'error' => $e->getMessage()], 500);
            }
            return back()->withErrors(['delete' => 'Gagal menghapus surat jalan: ' . $e->getMessage()]);
        }
    }

    private function incrementInventory(int $storeId, int $sizeId, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }
        $inv = Inventory::firstOrCreate([
            'store_id' => $storeId,
            'product_variant_size_id' => $sizeId,
        ], ['qty' => 0]);
        $inv->qty += $qty;
        $inv->save();
    }

    private function buildSuratJalanData(string $sourceType, $id): array
    {
        if ($sourceType === 'sale') {
            $invoice = \App\Models\Invoice::with([
                'items.product',
                'items.productVariant',
                'items.productVariantSize',
                'fromStore',
                'user',
            ])->findOrFail($id);

            $recipient = $invoice->customer_name;
            $address = $invoice->customer_address;
            $noSurat = $invoice->invoice_number;
            $date = $invoice->created_at;
            $fromStore = $invoice->fromStore;
            $printItems = $invoice->items->map(fn ($it) => [
                'name' => $this->composeItemName($it->productVariant?->name, $it->productVariant?->ketebalan, $it->productVariantSize?->size),
                'qty' => $it->qty,
                'notes' => $this->composeKeterangan($it->product?->name, $it->notes),
            ])->values();

            $detail = [
                'id' => $invoice->id,
                'source_type' => 'sale',
                'transnumber' => $invoice->invoice_number,
                'created_at' => $invoice->created_at,
                'pic' => $invoice->user?->name ?? 'N/A',
                'from_store_id' => $invoice->from_store_id,
                'from_store' => [
                    'id' => $fromStore?->id,
                    'name' => $fromStore?->name ?? '-',
                    'address' => $fromStore?->address,
                ],
                'destination_type' => 'customer',
                'to_store' => null,
                'customer_name' => $invoice->customer_name,
                'customer_phone' => $invoice->customer_phone,
                'customer_address' => $invoice->customer_address,
                'has_invoice' => true,
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'is_cancelled' => (bool) ($invoice->is_cancelled ?? false),
                'total_qty' => (int) $invoice->items->sum('qty'),
                'items' => $invoice->items->map(fn ($it) => [
                    'id' => $it->id,
                    'product_name' => $it->product?->name ?? '-',
                    'variant_name' => $it->productVariant?->name ?? '-',
                    'ketebalan' => $it->productVariant?->ketebalan,
                    'size' => $it->productVariantSize?->size ?? '-',
                    'qty' => (int) $it->qty,
                    'notes' => $it->notes,
                ])->values(),
            ];
        } else {
            $transfer = ProductTransfer::with([
                'items.product',
                'items.productVariant',
                'items.productVariantSize',
                'fromStore',
                'toStore',
                'user',
                'invoice',
            ])->where('type', 'out')->findOrFail($id);

            if ($transfer->destination_type === 'customer') {
                $recipient = $transfer->customer_name;
                $address = $transfer->customer_address;
            } else {
                $recipient = $transfer->toStore->name ?? '';
                $address = $transfer->toStore->address ?? '';
            }
            $noSurat = $transfer->transnumber;
            $date = $transfer->created_at;
            $fromStore = $transfer->fromStore;
            $printItems = $transfer->items->map(fn ($it) => [
                'name' => $this->composeItemName($it->productVariant?->name, $it->productVariant?->ketebalan, $it->productVariantSize?->size),
                'qty' => $it->qty,
                'notes' => $this->composeKeterangan($it->product?->name, null),
            ])->values();

            $detail = [
                'id' => $transfer->id,
                'source_type' => 'transfer',
                'transnumber' => $transfer->transnumber,
                'created_at' => $transfer->created_at,
                'pic' => $transfer->user?->name ?? 'N/A',
                'from_store_id' => $transfer->from_store_id,
                'from_store' => [
                    'id' => $fromStore?->id,
                    'name' => $fromStore?->name ?? '-',
                    'address' => $fromStore?->address,
                ],
                'destination_type' => $transfer->destination_type,
                'to_store' => $transfer->toStore ? [
                    'id' => $transfer->toStore->id,
                    'name' => $transfer->toStore->name,
                    'address' => $transfer->toStore->address,
                ] : null,
                'customer_name' => $transfer->customer_name,
                'customer_phone' => $transfer->customer_phone,
                'customer_address' => $transfer->customer_address,
                'has_invoice' => $transfer->invoice !== null,
                'invoice_id' => $transfer->invoice?->id,
                'invoice_number' => $transfer->invoice?->invoice_number,
                'is_cancelled' => (bool) ($transfer->invoice?->is_cancelled ?? false),
                'total_qty' => (int) $transfer->items->sum('qty'),
                'items' => $transfer->items->map(fn ($it) => [
                    'id' => $it->id,
                    'product_name' => $it->product?->name ?? '-',
                    'variant_name' => $it->productVariant?->name ?? '-',
                    'ketebalan' => $it->productVariant?->ketebalan,
                    'size' => $it->productVariantSize?->size ?? '-',
                    'qty' => (int) $it->qty,
                    'notes' => null,
                ])->values(),
            ];
        }

        return [
            'suratJalan' => [
                'recipient' => $recipient,
                'address' => $address,
                'no_surat' => $noSurat,
                'date' => $date,
                'items' => $printItems,
                // Sender letterhead, sourced from the origin store with the same
                // Al-Barkat fallbacks as the invoice print.
                'sender' => [
                    'name' => $fromStore?->name ?? 'AL-BARKAT ORIENTAL CARPETS',
                    'address' => $fromStore?->address ?? 'ISTANA ALBARKAT, Jl. RS. Fatmawati Raya No.28 AA 1, Cipete Sel. Kec. Cilandak, Kota Jakarta Selatan, Daerah Khusus Ibukota Jakarta 12420',
                    'email' => $fromStore?->email ?? 'al_barkat0007@yahoo.com',
                    'phone' => $fromStore?->phone_number ?? '0813-8999-6500',
                    'fax' => $fromStore?->fax ?? '(021) 7666 270',
                    'website' => $fromStore?->website ?? 'www.albarkat-carpets.com',
                ],
            ],
            'detail' => $detail,
        ];
    }

    private function composeItemName($variant, $ketebalan, $size): string
    {
        $parts = array_filter([
            $variant,
            $ketebalan ? "($ketebalan)" : null,
            $size,
        ]);

        return implode(' - ', $parts);
    }

    private function composeKeterangan(?string $product, ?string $notes): string
    {
        $lines = ['Merk: ' . ($product ?? '-')];
        if (!empty($notes)) {
            $lines[] = 'Catatan: ' . $notes;
        }

        return implode("\n", $lines);
    }
}
