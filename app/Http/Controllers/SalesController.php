<?php

namespace App\Http\Controllers;

use App\Filament\Support\QtyFormatter;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Expense;
use App\Models\PaymentMethod;
use App\Models\PaymentDescriptionLookup;
use App\Models\PendingPayment;
use App\Models\Product;
use App\Models\ProductTransfer;
use App\Models\ProductTransferItem;
use App\Models\ProductVariantSize;
use App\Models\Store;
use App\Models\Announcement;
use App\Services\DocumentNumberService;
use App\Services\FraudNotifier;
use App\Services\InventoryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Carbon\Carbon;

class SalesController extends Controller
{
    public function __construct(
        private readonly DocumentNumberService $documentNumbers,
        private readonly InventoryService $inventoryService,
        private readonly FraudNotifier $fraudNotifier,
    ) {}
    /**
     * Display the sales dashboard
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $userStore = $user->store;

        // Get filter parameters
        $status = $request->get('status');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $search = $request->get('search');
        $storeId = $request->get('store_id');

        // Build invoice query with store filtering
        $query = Invoice::with([
            'user',
            'productTransfer.fromStore',
            'fromStore',
            'items.product',
            'items.productVariant',
            'items.productVariantSize',
            'payments.paymentMethod',
            'payments' => function ($query) {
                $query->latest();
            }
        ]);

        // Filter by cancelled status: active (default), cancelled, all
        $cancelled = $request->get('cancelled', 'active');
        if ($cancelled === 'active') {
            $query->where('is_cancelled', false);
        } elseif ($cancelled === 'cancelled') {
            $query->where('is_cancelled', true);
        }
        // if 'all', no filter applied

        // Require at least the date prefix (8 chars, e.g. 20260713 in 202607130001NA)
        // before an invoice-number search runs, so it can't LIKE-match all-time.
        if ($search !== null && mb_strlen(trim($search)) < 8) {
            $search = null;
        }

        // When searching by invoice number, ignore the date range entirely so the
        // lookup spans all time. Otherwise default to today when no range is given.
        if (filled($search)) {
            $startDate = null;
            $endDate = null;
        } elseif (!$startDate && !$endDate) {
            $startDate = now()->startOfDay()->format('Y-m-d');
            $endDate = now()->endOfDay()->format('Y-m-d');
        }

        // Apply store filter based on user permissions
        if ($userStore && !$userStore->is_main) {
            // Non-main store users can only see their own store's invoices
            $query->where(function ($q) use ($userStore) {
                $q->whereHas('productTransfer', function ($q2) use ($userStore) {
                    $q2->where('from_store_id', $userStore->id);
                })->orWhere('from_store_id', $userStore->id);
            });
        } else {
            // Main store users can filter by store
            if ($storeId) {
                $query->where(function ($q) use ($storeId) {
                    $q->whereHas('productTransfer', function ($q2) use ($storeId) {
                        $q2->where('from_store_id', $storeId);
                    })->orWhere('from_store_id', $storeId);
                });
            }
        }

        // Apply other filters
        if ($status) {
            $query->where('payment_status', $status);
        }

        if ($startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        // Load all data (no pagination) for DevExtreme to handle client-side pagination
        $invoices = $query->orderBy('created_at', 'desc')->get();

        // Build stats query with the same filters
        $statsQuery = Invoice::query();

        // Apply same cancelled filter
        if ($cancelled === 'active') {
            $statsQuery->where('is_cancelled', false);
        } elseif ($cancelled === 'cancelled') {
            $statsQuery->where('is_cancelled', true);
        }

        // Apply same store filter for stats
        if ($userStore && !$userStore->is_main) {
            $statsQuery->where(function ($q) use ($userStore) {
                $q->whereHas('productTransfer', function ($q2) use ($userStore) {
                    $q2->where('from_store_id', $userStore->id);
                })->orWhere('from_store_id', $userStore->id);
            });
        } else {
            if ($storeId) {
                $statsQuery->where(function ($q) use ($storeId) {
                    $q->whereHas('productTransfer', function ($q2) use ($storeId) {
                        $q2->where('from_store_id', $storeId);
                    })->orWhere('from_store_id', $storeId);
                });
            }
        }

        if ($status) {
            $statsQuery->where('payment_status', $status);
        }

        if ($startDate) {
            $statsQuery->whereDate('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $statsQuery->whereDate('created_at', '<=', $endDate);
        }

        if ($search) {
            $statsQuery->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        // Summary statistics based on filtered data
        $stats = [
            'total_invoices' => $statsQuery->count(),
            'total_sales' => $statsQuery->sum('total_amount'),
            'total_paid' => $statsQuery->sum('paid_amount'),
            'total_unpaid' => $statsQuery->sum(DB::raw('total_amount - paid_amount')),
        ];

        // Compute total quantity sold with the same filters
        $qtyQuery = Invoice::query();
        if ($cancelled === 'active') {
            $qtyQuery->where('is_cancelled', false);
        } elseif ($cancelled === 'cancelled') {
            $qtyQuery->where('is_cancelled', true);
        }
        if ($userStore && !$userStore->is_main) {
            $qtyQuery->where(function ($q) use ($userStore) {
                $q->whereHas('productTransfer', function ($q2) use ($userStore) {
                    $q2->where('from_store_id', $userStore->id);
                })->orWhere('from_store_id', $userStore->id);
            });
        } else {
            if ($storeId) {
                $qtyQuery->where(function ($q) use ($storeId) {
                    $q->whereHas('productTransfer', function ($q2) use ($storeId) {
                        $q2->where('from_store_id', $storeId);
                    })->orWhere('from_store_id', $storeId);
                });
            }
        }
        if ($status) {
            $qtyQuery->where('payment_status', $status);
        }
        if ($startDate) {
            $qtyQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $qtyQuery->whereDate('created_at', '<=', $endDate);
        }
        if ($search) {
            $qtyQuery->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }
        $totalQty = DB::table('invoice_items')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereIn('invoices.id', $qtyQuery->select('id'))
            ->sum('invoice_items.qty');
        $stats['total_qty'] = $totalQty;

        // Get stores list for filter (only for main store users)
        $stores = [];
        if ($userStore && $userStore->is_main) {
            $stores = Store::select('id', 'name')->orderBy('name')->get();
        }

        // Expenses (Uang Keluar) aligned with Finance page
        $expensesQuery = Expense::query()
            ->leftJoin('stores', 'stores.id', '=', 'expenses.store_id')
            ->leftJoin('finance_lookups as el', 'el.id', '=', 'expenses.description_lookup_id');

        if ($userStore && !$userStore->is_main) {
            // Non-main users only see their store's expenses
            $expensesQuery->where('expenses.store_id', $userStore->id);
        } elseif ($storeId) {
            // Main store users can filter by store
            $expensesQuery->where('expenses.store_id', $storeId);
        }
        if ($startDate && $endDate) {
            $expensesQuery->whereBetween('expenses.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);
        } elseif ($startDate) {
            $expensesQuery->whereDate('expenses.created_at', '>=', $startDate);
        } elseif ($endDate) {
            $expensesQuery->whereDate('expenses.created_at', '<=', $endDate);
        }
        $expenses = $expensesQuery
            ->orderByDesc('expenses.created_at')
            ->select('expenses.*', DB::raw('stores.name as store_name'), DB::raw('COALESCE(el.name, expenses.description) as description'))
            ->get();

        // Data needed for embedded create tab
        // Stores available for creation (current user's store only)
        $createStores = collect([]);
        if ($userStore) {
            $createStores = Store::where('id', $userStore->id)->get(['id', 'name']);
        }
        // Active payment methods
        $paymentMethods = PaymentMethod::where('is_active', true)->get(['id', 'name']);
        // Payment description lookups
        $paymentDescriptions = PaymentDescriptionLookup::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        // Get announcements for display
        $announcements = [];
        $allAnnouncements = [];
        $isSuperAdmin = $userStore && $userStore->is_main && $user->role === 'super_admin';

        if ($isSuperAdmin) {
            // Superadmin gets all announcements for management
            $allAnnouncements = Announcement::with(['creator', 'updater'])
                ->orderBy('created_at', 'desc')
                ->get();
        }

        // All users get active announcements (no dismissal tracking)
        $announcements = Announcement::active()
            ->with(['creator'])
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('sales/list-sales', [
            'invoices' => $invoices,
            'stats' => $stats,
            'stores' => $stores,
            'user' => $user->load('store'), // Include user store information
            'expenses' => $expenses,
            'createStores' => $createStores,
            'paymentMethods' => $paymentMethods,
            'paymentDescriptions' => $paymentDescriptions,
            'announcements' => $announcements,
            'allAnnouncements' => $allAnnouncements,
            'isSuperAdmin' => $isSuperAdmin,
            'filters' => [
                'status' => $status,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'search' => $search,
                'store_id' => $storeId
            ]
        ]);
    }

    /**
     * Show form to create a new invoice
     */
    public function create(Request $request)
    {
        $user = $request->user();
        $userStore = $user->store;

        // Get available stores - only current user's store
        $stores = collect([]);
        if ($userStore) {
            $stores = Store::where('id', $userStore->id)->get();
        }

        // Get payment methods
        $paymentMethods = PaymentMethod::where('is_active', true)->get();
        $paymentDescriptions = PaymentDescriptionLookup::where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')->get(['id','name']);

        return Inertia::render('sales/create-sales', [
            'stores' => $stores,
            'paymentMethods' => $paymentMethods,
            'paymentDescriptions' => $paymentDescriptions,
        ]);
    }

    /**
     * Store a newly created invoice
     */
    public function store(Request $request)
    {
        Gate::forUser($request->user())->authorize('create', Invoice::class);

        $request->validate([
                'customer_name' => 'required|string|max:255',
                'customer_phone' => 'nullable|string|max:20',
                'customer_address' => 'nullable|string',
                'notes' => 'nullable|string',
                'from_store_id' => 'required|exists:stores,id',
                'transaction_date' => 'nullable|date',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.product_variant_id' => 'required|exists:product_variants,id',
                'items.*.product_variant_size_id' => 'required|exists:product_variant_sizes,id',
                'items.*.qty' => 'required|numeric|gt:0',
                'items.*.unit' => 'nullable|string|in:Pcs,Meter,Roll',
                'items.*.price' => 'required|numeric|min:0',
                'items.*.notes' => 'nullable|string',
                'payments' => 'nullable|array|max:1',
                'payments.*.payment_method_id' => 'required|exists:payment_methods,id',
                'payments.*.amount' => 'required|numeric|min:0',
                'payments.*.reference_number' => 'nullable|string|max:255',
                'payments.*.notes' => 'nullable|string',
            ]);

        $totalAmount = collect($request->items)->sum(function ($item) {
            return $item['qty'] * $item['price'];
        });

        $totalPayment = collect($request->payments ?? [])->sum('amount');

        // Determine payment status
        if ($totalPayment >= $totalAmount) {
            $paymentStatus = 'paid';
        } elseif ($totalPayment > 0) {
            $paymentStatus = 'partial';
        } else {
            $paymentStatus = 'unpaid';
        }

        // Check if DB transactions should be used (default to true if not specified)
        $useTransaction = env('DB_TRANS', true);

        if ($useTransaction) {
            DB::beginTransaction();
            Log::info('Using DB transactions for invoice creation');
        } else {
            Log::info('Not using DB transactions for invoice creation (disabled in env)');
        }

        try {
            $fromStoreId = $request->from_store_id;
            $user = $request->user();
            if ($user->role === 'admin_toko' && !$user->store?->is_main && (int) $fromStoreId !== (int) $user->store_id) {
                abort(403, 'Anda hanya dapat membuat invoice untuk cabang Anda sendiri.');
            }

            // Editable transaction date: keep created_at untouched when possible
            // for legacy parity while storing explicit transaction_date for audit.
            $transactionAt = $request->filled('transaction_date')
                ? \Carbon\Carbon::parse($request->transaction_date)->setTimeFrom(now())
                : now();

            // Deduct the sold items from the seller store's inventory.
            $this->inventoryService->deduct((int) $fromStoreId, $request->items);

            // Create invoice number: YYYYMMDD + 4DIGIT + STORE CODE
            $invoice = Invoice::create([
                'invoice_number' => $this->documentNumbers->generateInvoiceNumber((int) $fromStoreId, $transactionAt),
                'user_id' => Auth::id(),
                'from_store_id' => $fromStoreId,
                'customer_name' => $request->customer_name,
                'customer_phone' => $request->customer_phone,
                'customer_address' => $request->customer_address,
                'total_amount' => $totalAmount,
                'paid_amount' => $totalPayment,
                'payment_status' => $paymentStatus,
                'notes' => $request->notes,
                'transaction_date' => $transactionAt->toDateString(),
            ]);

            // Every sale automatically produces a transfer keluar (out → customer)
            // recording the goods leaving the store to the buyer.
            $productTransfer = ProductTransfer::create([
                'type' => 'out',
                'destination_type' => 'customer',
                'from_store_id' => $fromStoreId,
                'transnumber' => $this->documentNumbers->generateTransferNumber('out', (int) $fromStoreId),
                'user_id' => Auth::id(),
                'customer_name' => $request->customer_name,
                'customer_phone' => $request->customer_phone,
                'customer_address' => $request->customer_address,
                'transaction_date' => $transactionAt->toDateString(),
            ]);
            $productTransfer->created_at = $transactionAt;
            $productTransfer->save();

            $invoice->product_transfer_id = $productTransfer->id;
            $invoice->created_at = $transactionAt;
            $invoice->save();

            $discountedItems = [];
            $sizePrices = ProductVariantSize::with('variant.product')
                ->whereIn('id', collect($request->items)->pluck('product_variant_size_id')->unique())
                ->get()
                ->keyBy('id');

            // Process items: create the invoice item and a matching transfer item.
            foreach ($request->items as $item) {
                $normQty = QtyFormatter::normalize((float) $item['qty']);
                $subtotal = round($normQty * (float) $item['price'], 2);
                $size = $sizePrices->get((int) $item['product_variant_size_id']);
                $catalogPrice = ($size?->price !== null && (float) $size->price > 0) ? (float) $size->price : null;
                $costPrice = $size?->cost_price !== null ? (float) $size->cost_price : null;
                $unit = QtyFormatter::normalizeUnit($item['unit'] ?? $size?->unit);

                if ($catalogPrice !== null && (float) $item['price'] < $catalogPrice) {
                    $label = implode(' - ', array_filter([
                        $size?->variant?->product?->name,
                        $size?->variant?->name,
                        $size?->size,
                    ]));
                    $discountedItems[] = [
                        'name' => $label ?: ('Item #' . $item['product_variant_size_id']),
                        'catalog_price' => $catalogPrice,
                        'sold_price' => (float) $item['price'],
                    ];
                }

                $invoiceItem = InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['product_variant_id'],
                    'product_variant_size_id' => $item['product_variant_size_id'],
                    'qty' => $normQty,
                    'unit' => $unit,
                    'price' => $item['price'],
                    'catalog_price' => $catalogPrice,
                    'cost_price' => $costPrice,
                    'subtotal' => $subtotal,
                    'notes' => $item['notes'] ?? null,
                ]);

                $transferItem = ProductTransferItem::create([
                    'product_transfer_id' => $productTransfer->id,
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['product_variant_id'],
                    'product_variant_size_id' => $item['product_variant_size_id'],
                    'qty' => $normQty,
                    'unit' => $unit,
                ]);

                $invoiceItem->product_transfer_item_id = $transferItem->id;
                $invoiceItem->save();
            }

            // Process at most one payment on creation (aligns with form)
            if (!empty($request->payments)) {
                $payment = $request->payments[0];
                $invoicePayment = InvoicePayment::create([
                    'invoice_id' => $invoice->id,
                    'payment_method_id' => $payment['payment_method_id'],
                    'amount' => $payment['amount'],
                    'reference_number' => $payment['reference_number'] ?? null,
                    'notes' => $payment['notes'] ?? null, // mapped from form's payment description
                    'user_id' => Auth::id(),
                ]);
                $invoicePayment->created_at = $transactionAt;
                $invoicePayment->save();
            }

            // Commit transaction if transactions are being used
            if ($useTransaction) {
                DB::commit();
                Log::info('DB transaction committed successfully for invoice creation');
            }

            if (!empty($discountedItems)) {
                $this->fraudNotifier->notifyPriceBelowCatalog($invoice->load('fromStore'), $discountedItems, $request->user());
            }

            if ($request->filled('transaction_date') && $transactionAt->toDateString() !== now()->toDateString()) {
                $this->fraudNotifier->notifyBackdatedTransaction('Penjualan', $invoice->invoice_number, $transactionAt->toDateString(), $request->user());
            }

            return redirect()->route('sales.show', $invoice->id)
                ->with('success', 'Invoice created successfully');

        } catch (\Exception $e) {
            // Roll back transaction if transactions are being used
            if ($useTransaction) {
                DB::rollback();
                Log::info('DB transaction rolled back for invoice creation due to error');
            }
            return back()->with('error', 'Error creating invoice: ' . $e->getMessage());
        }
    }

    /**
     * Display invoice details
     */
    public function show($id)
    {
        $invoice = Invoice::with([
            'items.product',
            'items.productVariant',
            'items.productVariantSize',
            'payments.paymentMethod',
            'payments.user',
            'user',
            'productTransfer.fromStore',
            'fromStore',
            'cancelledByUser',
        ])->findOrFail($id);

        $paymentMethods = PaymentMethod::where('is_active', true)->get(['id', 'name']);
        $paymentDescriptions = PaymentDescriptionLookup::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        // Generate a temporary signed URL for sharing/printing (e.g., 365 days)
        $shareUrl = URL::temporarySignedRoute('sales.print', now()->addDays(365), ['id' => $invoice->id]);

        return Inertia::render('sales/detail-sales', [
            'invoice' => $invoice,
            'paymentMethods' => $paymentMethods,
            'paymentDescriptions' => $paymentDescriptions,
            'shareUrl' => $shareUrl,
        ]);
    }

    /**
     * Public printable invoice page (signed URL)
     */
    public function print($id)
    {
        $invoice = Invoice::with([
            'items.product',
            'items.productVariant',
            'items.productVariantSize',
            'payments.paymentMethod',
            'productTransfer.fromStore',
            'fromStore',
        ])->findOrFail($id);

        return Inertia::render('sales/printable-sales', [
            'invoice' => $invoice,
        ]);
    }

    /**
     * Public PDF download/inline preview for signed invoice link
     */
    public function downloadPdf(Request $request, $id)
    {
        $invoice = Invoice::with([
            'items.product',
            'items.productVariant',
            'items.productVariantSize',
            'payments.paymentMethod',
            'productTransfer.fromStore',
            'fromStore',
        ])->findOrFail($id);

        $safeNumber = preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $invoice->invoice_number);
        $filename = "Invoice-{$safeNumber}.pdf";

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
        ])->setPaper('a4', 'portrait');

        return $request->boolean('inline')
            ? $pdf->stream($filename)
            : $pdf->download($filename);
    }

    /**
     * Add payment to an existing invoice
     */
    public function addPayment(Request $request, $id)
    {
        $invoice = Invoice::findOrFail($id);
        Gate::forUser($request->user())->authorize('addPayment', $invoice);

        // Check if invoice is cancelled
        if ($invoice->is_cancelled) {
            return back()->with('error', 'Cannot add payment to a cancelled invoice');
        }

        // Check if invoice is already fully paid
        if ($invoice->payment_status === 'paid') {
            return back()->with('error', 'Invoice is already fully paid');
        }

        // Check if payment method exists and is active
        $paymentMethod = PaymentMethod::where('id', $request->payment_method_id)
            ->where('is_active', true)
            ->first();

        if (!$paymentMethod) {
            return back()->with('error', 'Invalid payment method');
        }

        $request->validate([
            'payment_method_id' => 'required|exists:payment_methods,id',
            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                function ($attribute, $value, $fail) use ($invoice) {
                    $balanceDue = $invoice->total_amount - $invoice->paid_amount;
                    if ($value > $balanceDue) {
                        $fail('Payment amount cannot exceed the balance due (' . number_format($balanceDue, 2) . ')');
                    }
                }
            ],
            'payment_description' => 'nullable|string|max:255',
        ]);

        // Check if DB transactions should be used (default to true if not specified)
        $useTransaction = env('DB_TRANS', true);

        if ($useTransaction) {
            DB::beginTransaction();
            Log::info('Using DB transactions for payment addition');
        } else {
            Log::info('Not using DB transactions for payment addition (disabled in env)');
        }

        try {
            // Create payment record
            InvoicePayment::create([
                'invoice_id' => $invoice->id,
                'payment_method_id' => $request->payment_method_id,
                'amount' => $request->amount,
                'reference_number' => null, // No longer using reference number
                'notes' => $request->payment_description, // Store payment description in notes field
                'user_id' => Auth::id(),
            ]);

            // Update invoice paid amount and status
            $invoice->paid_amount += $request->amount;
            $invoice->updatePaymentStatus();

            // Commit transaction if transactions are being used
            if ($useTransaction) {
                DB::commit();
                Log::info('DB transaction committed successfully for payment addition');
            }

            return redirect()->route('sales.show', $invoice->id)
                ->with('success', 'Pembayaran berhasil ditambahkan');
        } catch (\Exception $e) {
            // Roll back transaction if transactions are being used
            if ($useTransaction) {
                DB::rollback();
                Log::info('DB transaction rolled back for payment addition due to error');
            }
            return back()->with('error', 'Error menambahkan pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * List all products for invoice creation
     */
    public function getProducts(Request $request)
    {
        $user = $request->user();
        $userStore = $user->store;

        // Use current user's store ID, fallback to request parameter for backward compatibility
        $storeId = $userStore ? $userStore->id : $request->query('store_id');

        if (!$storeId) {
            return response()->json(['error' => 'Store ID is required'], 400);
        }

        // Get products with variants, sizes, and inventory for the user's store
        // Only return products that have inventory in the user's store
        $products = Product::with(['variants' => function ($variantQuery) use ($storeId) {
            $variantQuery->with(['sizes' => function ($sizeQuery) use ($storeId) {
                $sizeQuery->with(['inventory' => function ($invQuery) use ($storeId) {
                    $invQuery->where('store_id', $storeId);
                }])
                ->whereHas('inventory', function ($query) use ($storeId) {
                    $query->where('store_id', $storeId)
                          ->where('qty', '>', 0);
                });
            }])
            ->whereHas('sizes.inventory', function ($query) use ($storeId) {
                $query->where('store_id', $storeId)
                      ->where('qty', '>', 0);
            });
        }])
        ->whereHas('variants.sizes.inventory', function ($query) use ($storeId) {
            $query->where('store_id', $storeId)
                  ->where('qty', '>', 0);
        })
        ->get();

        return response()->json($products);
    }

    /**
     * Generate sales report
     */
    public function report(Request $request)
    {
        $startDate = $request->get('start_date', date('Y-m-d', strtotime('-30 days')));
        $endDate = $request->get('end_date', date('Y-m-d'));

        // Daily sales data for chart
        $dailySales = Invoice::select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('SUM(total_amount) as total_sales'),
            DB::raw('SUM(paid_amount) as total_paid'),
            DB::raw('COUNT(*) as invoice_count')
        )
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get();

        // Payment method breakdown
        $paymentMethodStats = InvoicePayment::select(
            'payment_methods.name',
            DB::raw('SUM(invoice_payments.amount) as total_amount'),
            DB::raw('COUNT(DISTINCT invoice_payments.invoice_id) as invoice_count')
        )
            ->join('payment_methods', 'payment_methods.id', '=', 'invoice_payments.payment_method_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->whereDate('invoice_payments.created_at', '>=', $startDate)
            ->whereDate('invoice_payments.created_at', '<=', $endDate)
            ->groupBy('payment_methods.name')
            ->orderByDesc('total_amount')
            ->get();

        // Total stats for the period
        $totalStats = [
            'invoice_count' => Invoice::whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate)
                ->count(),
            'total_sales' => Invoice::whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate)
                ->sum('total_amount'),
            'total_paid' => Invoice::whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate)
                ->sum('paid_amount'),
            'total_unpaid' => Invoice::whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate)
                ->sum(DB::raw('total_amount - paid_amount')),
            'payment_status' => Invoice::select('payment_status', DB::raw('COUNT(*) as count'))
                ->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate)
                ->groupBy('payment_status')
                ->pluck('count', 'payment_status')
                ->toArray()
        ];

        return Inertia::render('sales/report-sales', [
            'dailySales' => $dailySales,
            'paymentMethodStats' => $paymentMethodStats,
            'totalStats' => $totalStats,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate
            ]
        ]);
    }

    /**
     * Show form to create multiple invoices at once
     */
    public function createBulk()
    {
        // Get available stores
        $stores = Store::all();

        // Get payment methods
        $paymentMethods = PaymentMethod::where('is_active', true)->get();

        return Inertia::render('sales/bulk-create-sales', [
            'stores' => $stores,
            'paymentMethods' => $paymentMethods,
        ]);
    }

    /**
     * Store multiple invoices at once
     */
    public function storeBulk(Request $request)
    {
        Gate::forUser($request->user())->authorize('create', Invoice::class);

        $request->validate([
            'invoices' => 'required|array|min:1',
            'invoices.*.customer_name' => 'required|string|max:255',
            'invoices.*.customer_phone' => 'nullable|string|max:20',
            'invoices.*.customer_address' => 'nullable|string',
            'invoices.*.notes' => 'nullable|string',
            'invoices.*.from_store_id' => 'required|exists:stores,id',
            'invoices.*.items' => 'required|array|min:1',
            'invoices.*.items.*.product_id' => 'required|exists:products,id',
            'invoices.*.items.*.product_variant_id' => 'required|exists:product_variants,id',
            'invoices.*.items.*.product_variant_size_id' => 'required|exists:product_variant_sizes,id',
            'invoices.*.items.*.qty' => 'required|numeric|gt:0',
            'invoices.*.items.*.unit' => 'nullable|string|in:Pcs,Meter,Roll',
            'invoices.*.items.*.price' => 'required|numeric|min:0',
            'invoices.*.payments' => 'required|array|min:1',
            'invoices.*.payments.*.payment_method_id' => 'required|exists:payment_methods,id',
            'invoices.*.payments.*.amount' => 'required|numeric|min:0',
            'invoices.*.payments.*.reference_number' => 'nullable|string|max:255',
            'invoices.*.payments.*.notes' => 'nullable|string',
        ]);

        $results = [
            'success' => [],
            'errors' => []
        ];

        foreach ($request->invoices as $index => $invoiceData) {
            // Check if DB transactions should be used (default to true if not specified)
            $useTransaction = env('DB_TRANS', true);

            if ($useTransaction) {
                DB::beginTransaction();
                Log::info('Using DB transactions for bulk invoice creation');
            } else {
                Log::info('Not using DB transactions for bulk invoice creation (disabled in env)');
            }

            try {
                $user = $request->user();
                if ($user->role === 'admin_toko' && !$user->store?->is_main && (int) $invoiceData['from_store_id'] !== (int) $user->store_id) {
                    abort(403, 'Anda hanya dapat membuat invoice untuk cabang Anda sendiri.');
                }

                $totalAmount = collect($invoiceData['items'])->sum(function ($item) {
                    return $item['qty'] * $item['price'];
                });

                $totalPayment = collect($invoiceData['payments'])->sum('amount');

                // Determine payment status
                if ($totalPayment >= $totalAmount) {
                    $paymentStatus = 'paid';
                } elseif ($totalPayment > 0) {
                    $paymentStatus = 'partial';
                } else {
                    $paymentStatus = 'unpaid';
                }

                // Update inventory first
                $this->inventoryService->deduct((int) $invoiceData['from_store_id'], $invoiceData['items']);

                // Create invoice
                $invoice = Invoice::create([
                    'invoice_number' => $this->documentNumbers->generateInvoiceNumber(
                        isset($invoiceData['from_store_id']) ? (int) $invoiceData['from_store_id'] : null
                    ),
                    'user_id' => Auth::id(),
                    'from_store_id' => $invoiceData['from_store_id'],
                    'customer_name' => $invoiceData['customer_name'],
                    'customer_phone' => $invoiceData['customer_phone'] ?? null,
                    'customer_address' => $invoiceData['customer_address'] ?? null,
                    'total_amount' => $totalAmount,
                    'paid_amount' => $totalPayment,
                    'payment_status' => $paymentStatus,
                    'notes' => $invoiceData['notes'] ?? null,
                    'transaction_date' => now()->toDateString(),
                ]);

                // Create product transfer
                $productTransfer = ProductTransfer::create([
                    'type' => 'out',
                    'destination_type' => 'customer',
                    'from_store_id' => $invoiceData['from_store_id'],
                    'transnumber' => $this->documentNumbers->generateTransferNumber('out', (int) $invoiceData['from_store_id']),
                    'user_id' => Auth::id(),
                    'customer_name' => $invoiceData['customer_name'],
                    'customer_phone' => $invoiceData['customer_phone'] ?? null,
                    'customer_address' => $invoiceData['customer_address'] ?? null,
                    'transaction_date' => now()->toDateString(),
                ]);

                // Update invoice with the transfer
                $invoice->product_transfer_id = $productTransfer->id;
                $invoice->save();

                $discountedItems = [];
                $sizePrices = ProductVariantSize::with('variant.product')
                    ->whereIn('id', collect($invoiceData['items'])->pluck('product_variant_size_id')->unique())
                    ->get()
                    ->keyBy('id');

                // Process items
                foreach ($invoiceData['items'] as $item) {
                    $normQty = QtyFormatter::normalize((float) $item['qty']);
                    $subtotal = round($normQty * (float) $item['price'], 2);
                    $size = $sizePrices->get((int) $item['product_variant_size_id']);
                    $catalogPrice = ($size?->price !== null && (float) $size->price > 0) ? (float) $size->price : null;
                    $costPrice = $size?->cost_price !== null ? (float) $size->cost_price : null;
                    $unit = QtyFormatter::normalizeUnit($item['unit'] ?? $size?->unit);

                    if ($catalogPrice !== null && (float) $item['price'] < $catalogPrice) {
                        $label = implode(' - ', array_filter([
                            $size?->variant?->product?->name,
                            $size?->variant?->name,
                            $size?->size,
                        ]));
                        $discountedItems[] = [
                            'name' => $label ?: ('Item #' . $item['product_variant_size_id']),
                            'catalog_price' => $catalogPrice,
                            'sold_price' => (float) $item['price'],
                        ];
                    }

                    // Create invoice item
                    $invoiceItem = InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'product_id' => $item['product_id'],
                        'product_variant_id' => $item['product_variant_id'],
                        'product_variant_size_id' => $item['product_variant_size_id'],
                        'qty' => $normQty,
                        'unit' => $unit,
                        'price' => $item['price'],
                        'catalog_price' => $catalogPrice,
                        'cost_price' => $costPrice,
                        'subtotal' => $subtotal,
                    ]);

                    // Create transfer item
                    $transferItem = ProductTransferItem::create([
                        'product_transfer_id' => $productTransfer->id,
                        'product_id' => $item['product_id'],
                        'product_variant_id' => $item['product_variant_id'],
                        'product_variant_size_id' => $item['product_variant_size_id'],
                        'qty' => $normQty,
                        'unit' => $unit,
                    ]);

                    // Link invoice item to transfer item
                    $invoiceItem->product_transfer_item_id = $transferItem->id;
                    $invoiceItem->save();
                }

                // Process payments
                foreach ($invoiceData['payments'] as $payment) {
                    InvoicePayment::create([
                        'invoice_id' => $invoice->id,
                        'payment_method_id' => $payment['payment_method_id'],
                        'amount' => $payment['amount'],
                        'reference_number' => $payment['reference_number'] ?? null,
                        'notes' => $payment['notes'] ?? null,
                        'user_id' => Auth::id(),
                    ]);
                }

                // Commit transaction if transactions are being used
                if ($useTransaction) {
                    DB::commit();
                    Log::info('DB transaction committed successfully for bulk invoice creation');
                }

                if (!empty($discountedItems)) {
                    $this->fraudNotifier->notifyPriceBelowCatalog($invoice->load('fromStore'), $discountedItems, $request->user());
                }

                $results['success'][] = [
                    'invoice_id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'customer_name' => $invoice->customer_name,
                ];

            } catch (\Exception $e) {
                // Roll back transaction if transactions are being used
                if ($useTransaction) {
                    DB::rollback();
                    Log::info('DB transaction rolled back for bulk invoice creation due to error');
                }

                $results['errors'][] = [
                    'index' => $index,
                    'customer_name' => $invoiceData['customer_name'] ?? 'Unknown',
                    'message' => $e->getMessage()
                ];
            }
        }

        return response()->json($results);
    }

    /**
     * Cancel an invoice and restore inventory
     */
    public function cancel(Request $request, $id)
    {
        $invoice = Invoice::with([
            'items.productVariantSize',
            'productTransfer',
            'fromStore',
        ])->findOrFail($id);

        Gate::forUser($request->user())->authorize('cancel', $invoice);

        // Check if invoice is already cancelled
        if ($invoice->is_cancelled ?? false) {
            return back()->with('error', 'Invoice is already cancelled');
        }

        // Check if DB transactions should be used (default to true if not specified)
        $useTransaction = env('DB_TRANS', true);

        if ($useTransaction) {
            DB::beginTransaction();
            Log::info('Using DB transactions for invoice cancellation');
        } else {
            Log::info('Not using DB transactions for invoice cancellation (disabled in env)');
        }

        try {
            // Get store ID - prioritize from_store_id for direct sales, fallback to transfer
            $storeId = $invoice->from_store_id ?? ($invoice->productTransfer->from_store_id ?? null);

            if (!$storeId) {
                throw new \Exception('Cannot find store information for this invoice');
            }

            // Restore inventory for each item
            $this->inventoryService->restoreItems((int) $storeId, $invoice->items);

            // Mark invoice as cancelled
            $invoice->is_cancelled = true;
            $invoice->cancelled_at = now();
            $invoice->cancelled_by = Auth::id();
            $invoice->save();

            // Remove related pending payments (piutang/utang) linked to this invoice
            PendingPayment::where('invoice_id', $invoice->id)->delete();

            // Commit transaction if transactions are being used
            if ($useTransaction) {
                DB::commit();
                Log::info('DB transaction committed successfully for invoice cancellation');
            }

            $this->fraudNotifier->notifyInvoiceCancelled($invoice, $request->user());

            return redirect()->route('sales.index')
                ->with('success', 'Invoice has been cancelled successfully');

        } catch (\Exception $e) {
            // Roll back transaction if transactions are being used
            if ($useTransaction) {
                DB::rollback();
                Log::info('DB transaction rolled back for invoice cancellation due to error');
            }
            return back()->with('error', 'Error cancelling invoice: ' . $e->getMessage());
        }
    }

    /**
     * Display sales statistics with charts
     */
    public function statistics(Request $request)
    {
        $user = $request->user();
        $userStore = $user->store;

        // Get filter parameters
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $storeId = $request->get('store_id');

        // If no date filters provided, default to current month
        if (!$startDate && !$endDate) {
            $startDate = now()->startOfMonth()->format('Y-m-d');
            $endDate = now()->endOfMonth()->format('Y-m-d');
        }

        $effectiveStoreId = ($userStore && !$userStore->is_main)
            ? $userStore->id
            : ($storeId ? (int) $storeId : null);

        $applyStatsFilters = function ($q) use ($effectiveStoreId, $startDate, $endDate) {
            $q->leftJoin('product_transfers', 'invoices.product_transfer_id', '=', 'product_transfers.id')
                ->where('invoices.is_cancelled', false)
                ->when($effectiveStoreId, function ($sq) use ($effectiveStoreId) {
                    $sq->where(function ($sub) use ($effectiveStoreId) {
                        $sub->where('product_transfers.from_store_id', $effectiveStoreId)
                            ->orWhere('invoices.from_store_id', $effectiveStoreId);
                    });
                })
                ->when($startDate, fn ($sq) => $sq->whereDate('invoices.created_at', '>=', $startDate))
                ->when($endDate, fn ($sq) => $sq->whereDate('invoices.created_at', '<=', $endDate));
        };

        // Aggregate invoice amounts separately from invoice_items so multi-item
        // invoices are never multiplied by the item join.
        $amountsQuery = DB::table('invoices')
            ->select(
                DB::raw('DATE(invoices.created_at) as date'),
                DB::raw('SUM(invoices.total_amount) as total_amount'),
                DB::raw('COUNT(invoices.id) as invoice_count')
            );
        $applyStatsFilters($amountsQuery);
        $dailyAmounts = $amountsQuery
            ->groupBy(DB::raw('DATE(invoices.created_at)'))
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $qtysQuery = DB::table('invoices')
            ->join('invoice_items', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->select(
                DB::raw('DATE(invoices.created_at) as date'),
                DB::raw('SUM(invoice_items.qty) as total_qty')
            );
        $applyStatsFilters($qtysQuery);
        $dailyQtys = $qtysQuery
            ->groupBy(DB::raw('DATE(invoices.created_at)'))
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $dailyStats = $dailyAmounts->map(function ($row, $date) use ($dailyQtys) {
            return (object) [
                'date' => $date,
                'total_qty' => (int) ($dailyQtys[$date]->total_qty ?? 0),
                'total_amount' => (float) $row->total_amount,
                'invoice_count' => (int) $row->invoice_count,
            ];
        })->values();

        // Get stores list for filter (only for main store users)
        $stores = [];
        if ($userStore && $userStore->is_main) {
            $stores = Store::select('id', 'name')->orderBy('name')->get();
        }

        return Inertia::render('sales/statistics-sales', [
            'dailyStats' => $dailyStats,
            'stores' => $stores,
            'user' => $user->load('store'),
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'store_id' => $storeId
            ]
        ]);
    }
}
