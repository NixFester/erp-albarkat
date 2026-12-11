<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PendingPayment;
use App\Models\FinanceLookup;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class FinanceController extends Controller
{
    /**
     * Build the neraca query (income + expense union ordered by time).
     */
    private function buildNeracaQuery(?string $startDate, ?string $endDate, ?int $effectiveStoreId)
    {
        // Income rows (Masuk)
        $income = InvoicePayment::select(
            DB::raw("invoice_payments.created_at as waktu"),
            DB::raw("invoices.invoice_number as no_bukti"),
            DB::raw("CONCAT('Pembayaran ', invoices.invoice_number) as deskripsi"),
            DB::raw("COALESCE(invoices.customer_name, invoice_payments.notes, payment_methods.name, '') as keterangan"),
            DB::raw('invoice_payments.amount as masuk'),
            DB::raw('0 as keluar')
        )
            ->join('payment_methods', 'payment_methods.id', '=', 'invoice_payments.payment_method_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($subQuery) use ($effectiveStoreId) {
                    $subQuery->where('product_transfers.from_store_id', $effectiveStoreId)
                        ->orWhere('invoices.from_store_id', $effectiveStoreId);
                });
            })
            ->where('invoices.is_cancelled', false)
            ->whereBetween('invoice_payments.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);

        // Expense rows (Keluar)
        $expenses = Expense::select(
            DB::raw('expenses.created_at as waktu'),
            DB::raw("'' as no_bukti"),
            DB::raw("COALESCE(el.name, expenses.description) as deskripsi"),
            DB::raw("COALESCE(expenses.notes, '') as keterangan"),
            DB::raw('0 as masuk'),
            DB::raw('expenses.total as keluar')
        )
            ->leftJoin('finance_lookups as el', 'el.id', '=', 'expenses.description_lookup_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('expenses.store_id', $effectiveStoreId);
            })
            ->whereBetween('expenses.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);

        // Union and order by time (wrap in subquery to ensure ordering applies)
        $union = $income->unionAll($expenses);
        return DB::query()->fromSub($union, 't')->orderBy('waktu', 'asc')->get();
    }

    /**
     * Calculate starting balance prior to start date.
     */
    private function getStartingBalance(string $startDate, ?int $effectiveStoreId)
    {
        $priorIncome = InvoicePayment::join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($subQuery) use ($effectiveStoreId) {
                    $subQuery->where('product_transfers.from_store_id', $effectiveStoreId)
                        ->orWhere('invoices.from_store_id', $effectiveStoreId);
                });
            })
            ->where('invoice_payments.created_at', '<', "$startDate 00:00:00")
            ->sum('invoice_payments.amount');

        $priorExpense = Expense::when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('expenses.store_id', $effectiveStoreId);
            })
            ->where('expenses.created_at', '<', "$startDate 00:00:00")
            ->sum('expenses.total');

        return (float) ($priorIncome - $priorExpense);
    }

    /**
     * Get neraca data as JSON (for in-page table display).
     */
    public function getNeraca(Request $request)
    {
        $user = $request->user();
        $store = $user->store;
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $filterStoreId = $request->query('store_id');

        if (!$startDate || !$endDate) {
            return response()->json(['message' => 'start_date and end_date are required'], 422);
        }

        $effectiveStoreId = $filterStoreId ? (int) $filterStoreId : (($store && !$store->is_main) ? $store->id : null);
        $rows = $this->buildNeracaQuery($startDate, $endDate, $effectiveStoreId);
        $startingBalance = $this->getStartingBalance($startDate, $effectiveStoreId);

        return response()->json([
            'starting_balance' => $startingBalance,
            'rows' => $rows
        ]);
    }

    /**
     * Export ledger (neraca) for income & expenses ordered by time.
     * Columns: TANGGAL | NO BUKTI | KETERANGAN | UANG MASUK | PENGELUARAN TOKO | SALDO
     */
    public function exportNeraca(Request $request)
    {
        $user = $request->user();
        $store = $user->store;
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $filterStoreId = $request->query('store_id');

        if (!$startDate || !$endDate) {
            return response()->json(['message' => 'start_date and end_date are required'], 422);
        }

        $effectiveStoreId = $filterStoreId ? (int) $filterStoreId : (($store && !$store->is_main) ? $store->id : null);
        $rows = $this->buildNeracaQuery($startDate, $endDate, $effectiveStoreId);
        $startingBalance = $this->getStartingBalance($startDate, $effectiveStoreId);

        $filename = 'neraca_' . $startDate . '_to_' . $endDate . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($rows, $startingBalance) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['TANGGAL', 'NO BUKTI', 'KETERANGAN', 'UANG MASUK', 'PENGELUARAN TOKO', 'SALDO']);

            // Starting balance row
            fputcsv($out, ['', '', 'SISA SALDO BULAN lalu', '', '', $startingBalance]);

            $currentSaldo = $startingBalance;
            foreach ($rows as $r) {
                $currentSaldo = $currentSaldo + (float) $r->masuk - (float) $r->keluar;
                $tgl = \Carbon\Carbon::parse($r->waktu)->format('d/m/Y');
                fputcsv($out, [
                    $tgl,
                    $r->no_bukti ?? '',
                    $r->deskripsi,
                    (float) $r->masuk ?: '',
                    (float) $r->keluar ?: '',
                    $currentSaldo,
                ]);
            }

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export pending (utang + piutang) ordered by time.
     * Columns: Waktu | Deskripsi | Keterangan | Utang | Piutang
     */
    public function exportPending(Request $request)
    {
        $user = $request->user();
        $store = $user->store;
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $filterStoreId = $request->query('store_id');

        if (!$startDate || !$endDate) {
            return response()->json(['message' => 'start_date and end_date are required'], 422);
        }

        $effectiveStoreId = $filterStoreId ? (int) $filterStoreId : (($store && !$store->is_main) ? $store->id : null);

        // Derived Utang rows from unpaid invoices (negative ids in UI - not required here)
        $utangInvoices = Invoice::query()
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('product_transfers.from_store_id', $effectiveStoreId);
            })
            ->whereColumn('invoices.paid_amount', '<', 'invoices.total_amount')
            ->where('invoices.is_cancelled', false)
            ->whereBetween('invoices.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"])
            ->select([
                DB::raw('invoices.created_at as waktu'),
                DB::raw("CONCAT(invoices.invoice_number, ' - ', COALESCE(invoices.customer_name, '')) as deskripsi"),
                DB::raw("'' as keterangan"),
                DB::raw('(invoices.total_amount - invoices.paid_amount) as utang'),
                DB::raw('0 as piutang'),
            ]);

        // Manual Utang from pending_payments
        $manualUtang = PendingPayment::query()
            ->where('pending_payments.type', 'utang')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('pending_payments.store_id', $effectiveStoreId);
            })
            ->whereBetween('pending_payments.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"])
            ->leftJoin('finance_lookups as pl', 'pl.id', '=', 'pending_payments.description_lookup_id')
            ->select([
                DB::raw('pending_payments.created_at as waktu'),
                DB::raw('COALESCE(pl.name, pending_payments.description) as deskripsi'),
                DB::raw('COALESCE(pending_payments.notes, \'\') as keterangan'),
                DB::raw('pending_payments.amount as utang'),
                DB::raw('0 as piutang'),
            ]);

        // Manual Piutang from pending_payments
        $manualPiutang = PendingPayment::query()
            ->where('pending_payments.type', 'piutang')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('pending_payments.store_id', $effectiveStoreId);
            })
            ->whereBetween('pending_payments.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"])
            ->leftJoin('finance_lookups as pl', 'pl.id', '=', 'pending_payments.description_lookup_id')
            ->select([
                DB::raw('pending_payments.created_at as waktu'),
                DB::raw('COALESCE(pl.name, pending_payments.description) as deskripsi'),
                DB::raw('COALESCE(pending_payments.notes, \'\') as keterangan'),
                DB::raw('0 as utang'),
                DB::raw('pending_payments.amount as piutang'),
            ]);

        // Union all pending rows
        $union = $utangInvoices->unionAll($manualUtang)->unionAll($manualPiutang);
        $rows = DB::query()->fromSub($union, 't')->orderBy('waktu', 'asc')->get();

        $filename = 'pending_' . $startDate . '_to_' . $endDate . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];
        $callback = function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM
            fputcsv($out, ['Waktu', 'Deskripsi', 'Keterangan', 'Utang', 'Piutang']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    (string) $r->waktu,
                    (string) $r->deskripsi,
                    (string) $r->keterangan,
                    (string) $r->utang,
                    (string) $r->piutang,
                ]);
            }
            fclose($out);
        };
        return response()->stream($callback, 200, $headers);
    }
    public function index(Request $request)
    {
        $user = $request->user();
        $store = $user->store;
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $filterStoreId = $request->query('store_id');

        // Determine effective store filter: explicit store_id, else user's store if not main, else null (all)
        $effectiveStoreId = $filterStoreId ? (int) $filterStoreId : (($store && !$store->is_main) ? $store->id : null);

        // Uang Masuk: payments from invoices for user's store
        $income = InvoicePayment::select(
            'invoice_payments.id',
            'invoice_payments.amount',
            'invoice_payments.notes',
            'invoice_payments.created_at',
            'invoice_payments.is_stored',
            'payment_methods.name as method',
            'invoices.invoice_number',
            DB::raw('COALESCE(invoices.from_store_id, product_transfers.from_store_id) as from_store_id'),
            DB::raw('COALESCE(direct_stores.name, transfer_stores.name) as store_name')
        )
            ->join('payment_methods', 'payment_methods.id', '=', 'invoice_payments.payment_method_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->leftJoin('stores as transfer_stores', 'transfer_stores.id', '=', 'product_transfers.from_store_id')
            ->leftJoin('stores as direct_stores', 'direct_stores.id', '=', 'invoices.from_store_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($subQuery) use ($effectiveStoreId) {
                    $subQuery->where('product_transfers.from_store_id', $effectiveStoreId)
                        ->orWhere('invoices.from_store_id', $effectiveStoreId);
                });
            })
            ->where('invoices.is_cancelled', false)
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereBetween('invoice_payments.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);
            })
            ->orderByDesc('invoice_payments.created_at')
            ->get();

        // Uang Keluar: expenses for user's store
        $expenses = Expense::query()
            ->leftJoin('stores', 'stores.id', '=', 'expenses.store_id')
            ->leftJoin('finance_lookups as el', 'el.id', '=', 'expenses.description_lookup_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('expenses.store_id', $effectiveStoreId);
            })
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereBetween('expenses.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);
            })
            ->orderByDesc('expenses.created_at')
            ->select('expenses.*', DB::raw('stores.name as store_name'), DB::raw('COALESCE(el.name, expenses.description) as description'))
            ->get();

        // Uang Pending (Utang): derive from unpaid invoices (total_amount > paid_amount)
        $utangInvoices = Invoice::query()
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->leftJoin('stores as transfer_stores', 'transfer_stores.id', '=', 'product_transfers.from_store_id')
            ->leftJoin('stores as direct_stores', 'direct_stores.id', '=', 'invoices.from_store_id')
            ->whereColumn('invoices.paid_amount', '<', 'invoices.total_amount')
            ->where('invoices.is_cancelled', false)
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($subQuery) use ($effectiveStoreId) {
                    $subQuery->where('product_transfers.from_store_id', $effectiveStoreId)
                        ->orWhere('invoices.from_store_id', $effectiveStoreId);
                });
            })
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereBetween('invoices.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);
            })
            ->orderByDesc('invoices.created_at')
            ->select([
                DB::raw('CAST(-(100000000 + invoices.id) AS SIGNED) as id'),
	        DB::raw("CONCAT(invoices.invoice_number, ' - ', COALESCE(invoices.customer_name, '')) as description"),
                DB::raw('(invoices.total_amount - invoices.paid_amount) as amount'),
                DB::raw('COALESCE(direct_stores.name, transfer_stores.name) as store_name'),
                DB::raw('invoices.created_at as created_at'),
                DB::raw('NULL as notes'),
                DB::raw('NULL as attachment_path'),
                DB::raw('invoices.id as invoice_id'), // Include the original invoice ID for frontend linking
            ])
            ->get();

        // Manual utang (from pending_payments)
        $manualUtang = PendingPayment::query()
            ->where('pending_payments.type', 'utang')
            ->leftJoin('stores', 'stores.id', '=', 'pending_payments.store_id')
            ->leftJoin('finance_lookups as pl', 'pl.id', '=', 'pending_payments.description_lookup_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('pending_payments.store_id', $effectiveStoreId);
            })
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereBetween('pending_payments.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);
            })
            ->orderByDesc('pending_payments.created_at')
            ->select([
                DB::raw('pending_payments.id as id'),
                DB::raw('COALESCE(pl.name, pending_payments.description) as description'),
                DB::raw('pending_payments.amount as amount'),
                DB::raw('stores.name as store_name'),
                DB::raw('pending_payments.created_at as created_at'),
                DB::raw('pending_payments.notes as notes'),
                DB::raw('pending_payments.attachment_path as attachment_path'),
                DB::raw('pending_payments.description_lookup_id as description_lookup_id'),
                DB::raw('pending_payments.invoice_id as invoice_id'), // Include invoice_id for consistency
            ])
            ->get();

        // Merge and sort by created_at desc
        $utang = $utangInvoices->concat($manualUtang)->sortByDesc('created_at')->values();

        $piutang = PendingPayment::query()
            ->where('pending_payments.type', 'piutang')
            ->leftJoin('stores', 'stores.id', '=', 'pending_payments.store_id')
            ->leftJoin('finance_lookups as pl', 'pl.id', '=', 'pending_payments.description_lookup_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('pending_payments.store_id', $effectiveStoreId);
            })
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereBetween('pending_payments.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);
            })
            ->orderByDesc('pending_payments.created_at')
            ->select([
                'pending_payments.id',
                'pending_payments.amount',
                'pending_payments.notes',
                'pending_payments.attachment_path',
                'pending_payments.invoice_id',
                'pending_payments.created_at',
                'pending_payments.description_lookup_id as description_lookup_id',
                DB::raw('stores.name as store_name'),
                DB::raw('COALESCE(pl.name, pending_payments.description) as description')
            ])
            ->get();

        $stores = Store::select('id', 'name')->orderBy('name')->get();

        return Inertia::render('finance/finance', [
            'income' => $income,
            'expenses' => $expenses,
            'utang' => $utang,
            'piutang' => $piutang,
            'stores' => $stores,
            'user' => $user,
        ]);
    }

    public function storeExpense(Request $request)
    {
        $request->validate([
            'description' => 'nullable|string|max:255',
            'description_lookup_id' => [
                'required',
                Rule::exists('finance_lookups', 'id')->where('type', 'expense'),
            ],
            'total' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
            'transaction_date' => 'nullable|date',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ]);

        $user = $request->user();
        $storeId = $user->store_id;
        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        $path = null;
        $cidUrl = null;
        try {
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $safeName = Str::slug($originalName);
                $ext = $file->getClientOriginalExtension();
                $filename = time() . '_' . ($safeName ?: 'attachment') . ($ext ? ('.' . $ext) : '');
                // Decide storage based on default filesystem disk
                $defaultDisk = config('filesystems.default');
                $useLocal = in_array($defaultDisk, ['local', 'public']);

                if ($useLocal) {
                    // Store on public disk for accessible URL
                    $path = $file->storeAs('expenses', $filename, 'public');
                        $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                        $cidUrl = $publicBase . '/' . ltrim($path, '/');
                } else {
                    // Store on Filebase (S3-compatible)
                    $path = $file->storeAs('expenses', $filename, 'filebase');
                    // Build CID URL from Filebase metadata (fallback to S3 URL)
                    try {
                        $s3Client = new \Aws\S3\S3Client([
                            'version' => 'latest',
                            'region'  => config('filesystems.disks.filebase.region'),
                            'endpoint' => config('filesystems.disks.filebase.endpoint'),
                            'use_path_style_endpoint' => config('filesystems.disks.filebase.use_path_style_endpoint'),
                            'credentials' => [
                                'key' => config('filesystems.disks.filebase.key'),
                                'secret' => config('filesystems.disks.filebase.secret'),
                            ],
                        ]);
                        $result = $s3Client->headObject([
                            'Bucket' => config('filesystems.disks.filebase.bucket'),
                            'Key'    => $path,
                        ]);
                        $cid = $result['Metadata']['cid'] ?? null;
                        if ($cid) {
                            $gateway = rtrim(config('filesystems.disks.filebase.gateway_url', config('filesystems.disks.filebase.url')), '/');
                            // ensure we don't end up with /ipfs/ipfs/{cid}
                            if (str_ends_with($gateway, '/ipfs')) {
                                $gateway = substr($gateway, 0, -5);
                            }
                            $cidUrl = $gateway . '/ipfs/' . $cid; // only ever use /ipfs/{cid}
                        } else {
                            // Fallback to S3 object URL (avoid /ipfs/{path})
                            $endpoint = rtrim(config('filesystems.disks.filebase.endpoint'), '/');
                            $bucket = trim(config('filesystems.disks.filebase.bucket'));
                            $cidUrl = $endpoint . '/' . $bucket . '/' . ltrim($path, '/');
                        }
                    } catch (\Throwable $e) {
                        // Fallback to S3 object URL (avoid /ipfs/{path})
                        $endpoint = rtrim(config('filesystems.disks.filebase.endpoint'), '/');
                        $bucket = trim(config('filesystems.disks.filebase.bucket'));
                        $cidUrl = $endpoint . '/' . $bucket . '/' . ltrim($path, '/');
                    }
                }
            }

            $expense = Expense::create([
                'store_id' => $storeId,
                'user_id' => $user->id,
                'description' => $request->description ?? '',
                'description_lookup_id' => $request->description_lookup_id,
                // Save CID URL into existing column
                'attachment_path' => $cidUrl,
                'total' => $request->total,
                'notes' => $request->notes,
            ]);

            // Editable transaction date (reports read off created_at). Keep the
            // current time of day for intra-day ordering; default to now.
            if ($request->filled('transaction_date')) {
                $expense->created_at = \Carbon\Carbon::parse($request->transaction_date)->setTimeFrom(now());
                $expense->save();
            }

            if ($useTransaction) {
                DB::commit();
            }

            return back()->with('success', 'Pengeluaran disimpan');
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($path) {
                // Clean up uploaded file on failure
                try {
                    $defaultDisk = config('filesystems.default');
                    $useLocal = in_array($defaultDisk, ['local', 'public']);
                    if ($useLocal) {
                        Storage::disk('public')->delete($path);
                    } else {
                        Storage::disk('filebase')->delete($path);
                    }
                } catch (\Throwable $te) { /* ignore */
                }
            }
            return back()->withErrors(['attachment' => 'Gagal menyimpan pengeluaran: ' . $e->getMessage()])->withInput();
        }
    }

    public function deleteExpense($id)
    {
        $expense = Expense::findOrFail($id);
        // Attempt to remove stored attachment, supports both Filebase keys and local public URLs
        if (!empty($expense->attachment_path)) {
            try {
                if (!str_starts_with($expense->attachment_path, 'http')) {
                    // Raw key on Filebase
                    Storage::disk('filebase')->delete($expense->attachment_path);
                } else {
                    // Try delete local public file if URL matches public disk URL
                        $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                    if (str_starts_with($expense->attachment_path, $publicBase)) {
                        $relative = ltrim(str_replace($publicBase, '', $expense->attachment_path), '/');
                        if ($relative !== '') {
                            Storage::disk('public')->delete($relative);
                        }
                    }
                }
            } catch (\Throwable $e) { /* ignore */ }
        }
        $expense->delete();
        return back()->with('success', 'Pengeluaran dihapus');
    }

    public function updateExpense(Request $request, $id)
    {
        $request->validate([
            'description' => 'nullable|string|max:255',
            'description_lookup_id' => [
                Rule::exists('finance_lookups', 'id')->where('type', 'expense'),
            ],
            'total' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ]);

        $expense = Expense::findOrFail($id);
        $user = $request->user();

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        $path = null;
        $cidUrl = null;
        try {
            // Handle new attachment upload if provided
            if ($request->hasFile('attachment')) {
                // Delete old attachment if exists
                if (!empty($expense->attachment_path)) {
                    try {
                        if (!str_starts_with($expense->attachment_path, 'http')) {
                            Storage::disk('filebase')->delete($expense->attachment_path);
                        } else {
                            $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                            if (str_starts_with($expense->attachment_path, $publicBase)) {
                                $relative = ltrim(str_replace($publicBase, '', $expense->attachment_path), '/');
                                if ($relative !== '') {
                                    Storage::disk('public')->delete($relative);
                                }
                            }
                        }
                    } catch (\Throwable $e) { /* ignore */ }
                }

                $file = $request->file('attachment');
                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $safeName = Str::slug($originalName);
                $ext = $file->getClientOriginalExtension();
                $filename = time() . '_' . ($safeName ?: 'attachment') . ($ext ? ('.' . $ext) : '');
                // Decide storage based on default filesystem disk
                $defaultDisk = config('filesystems.default');
                $useLocal = in_array($defaultDisk, ['local', 'public']);
                if ($useLocal) {
                    $path = $file->storeAs('expenses', $filename, 'public');
                    $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                    $cidUrl = $publicBase . '/' . ltrim($path, '/');
                } else {
                    // Store on Filebase (same pathing as create)
                    $path = $file->storeAs('expenses', $filename, 'filebase');

                    // Resolve to CID gateway URL if available; fallback to S3 URL
                    try {
                        $s3Client = new \Aws\S3\S3Client([
                            'version' => 'latest',
                            'region'  => config('filesystems.disks.filebase.region'),
                            'endpoint' => config('filesystems.disks.filebase.endpoint'),
                            'use_path_style_endpoint' => config('filesystems.disks.filebase.use_path_style_endpoint'),
                            'credentials' => [
                                'key' => config('filesystems.disks.filebase.key'),
                                'secret' => config('filesystems.disks.filebase.secret'),
                            ],
                        ]);
                        $result = $s3Client->headObject([
                            'Bucket' => config('filesystems.disks.filebase.bucket'),
                            'Key'    => $path,
                        ]);
                        $cid = $result['Metadata']['cid'] ?? null;
                        if ($cid) {
                            $gateway = rtrim(config('filesystems.disks.filebase.gateway_url', config('filesystems.disks.filebase.url')), '/');
                            if (str_ends_with($gateway, '/ipfs')) {
                                $gateway = substr($gateway, 0, -5);
                            }
                            $cidUrl = $gateway . '/ipfs/' . $cid;
                        } else {
                            $endpoint = rtrim(config('filesystems.disks.filebase.endpoint'), '/');
                            $bucket = trim(config('filesystems.disks.filebase.bucket'));
                            $cidUrl = $endpoint . '/' . $bucket . '/' . ltrim($path, '/');
                        }
                    } catch (\Throwable $e) {
                        $endpoint = rtrim(config('filesystems.disks.filebase.endpoint'), '/');
                        $bucket = trim(config('filesystems.disks.filebase.bucket'));
                        $cidUrl = $endpoint . '/' . $bucket . '/' . ltrim($path, '/');
                    }
                }
            }

            $expense->update([
                'description_lookup_id' => $request->description_lookup_id,
                'total' => $request->total,
                'notes' => $request->notes,
                'attachment_path' => $cidUrl ?? $expense->attachment_path, // Keep existing if no new upload
            ]);

            if ($useTransaction) {
                DB::commit();
            }

            return back()->with('success', 'Pengeluaran berhasil diperbarui');
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($path) {
                try {
                    $defaultDisk = config('filesystems.default');
                    $useLocal = in_array($defaultDisk, ['local', 'public']);
                    if ($useLocal) {
                        Storage::disk('public')->delete($path);
                    } else {
                        Storage::disk('filebase')->delete($path);
                    }
                } catch (\Throwable $e2) { /* ignore */
                }
            }
            return back()->withErrors(['attachment' => 'Gagal memperbarui pengeluaran: ' . $e->getMessage()])->withInput();
        }
    }

    public function storePending(Request $request)
    {
        $request->validate([
            'type' => 'required|in:utang,piutang',
            'description' => 'nullable|string|max:255',
            'description_lookup_id' => [
                'required',
                Rule::exists('finance_lookups', 'id')->where(function ($q) use ($request) {
                    return $q->where('type', $request->type);
                }),
            ],
            'amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
            'invoice_id' => 'nullable|exists:invoices,id',
            'transaction_date' => 'nullable|date',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ]);

        $user = $request->user();
        $storeId = $user->store_id;

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        $pKey = null;
        $attachmentUrl = null;
        try {
            // Optional attachment upload (store CID URL into dedicated column)
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $safeName = Str::slug($originalName);
                $ext = $file->getClientOriginalExtension();
                $filename = time() . '_' . ($safeName ?: 'attachment') . ($ext ? ('.' . $ext) : '');
                $defaultDisk = config('filesystems.default');
                $useLocal = in_array($defaultDisk, ['local', 'public']);
                if ($useLocal) {
                    $pKey = $file->storeAs('pending', $filename, 'public');
                    $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                    $attachmentUrl = $publicBase . '/' . ltrim($pKey, '/');
                } else {
                    $pKey = $file->storeAs('pending', $filename, 'filebase');
                    try {
                        $s3Client = new \Aws\S3\S3Client([
                            'version' => 'latest',
                            'region'  => config('filesystems.disks.filebase.region'),
                            'endpoint' => config('filesystems.disks.filebase.endpoint'),
                            'use_path_style_endpoint' => config('filesystems.disks.filebase.use_path_style_endpoint'),
                            'credentials' => [
                                'key' => config('filesystems.disks.filebase.key'),
                                'secret' => config('filesystems.disks.filebase.secret'),
                            ],
                        ]);
                        $result = $s3Client->headObject([
                            'Bucket' => config('filesystems.disks.filebase.bucket'),
                            'Key'    => $pKey,
                        ]);
                        $cid = $result['Metadata']['cid'] ?? null;
                        if ($cid) {
                            $gateway = rtrim(config('filesystems.disks.filebase.gateway_url', config('filesystems.disks.filebase.url')), '/');
                            // ensure we don't end up with /ipfs/ipfs/{cid}
                            if (str_ends_with($gateway, '/ipfs')) {
                                $gateway = substr($gateway, 0, -5);
                            }
                            $attachmentUrl = $gateway . '/ipfs/' . $cid; // only ever use /ipfs/{cid}
                        } else {
                            // Fallback to S3 object URL (avoid /ipfs/{path})
                            $endpoint = rtrim(config('filesystems.disks.filebase.endpoint'), '/');
                            $bucket = trim(config('filesystems.disks.filebase.bucket'));
                            $attachmentUrl = $endpoint . '/' . $bucket . '/' . ltrim($pKey, '/');
                        }
                    } catch (\Throwable $e) {
                        // Fallback to S3 object URL (avoid /ipfs/{path})
                        $endpoint = rtrim(config('filesystems.disks.filebase.endpoint'), '/');
                        $bucket = trim(config('filesystems.disks.filebase.bucket'));
                        $attachmentUrl = $endpoint . '/' . $bucket . '/' . ltrim($pKey, '/');
                    }
                }
            }

            $pendingPayment = PendingPayment::create([
                'store_id' => $storeId,
                'user_id' => $user->id,
                'type' => $request->type,
                'invoice_id' => $request->invoice_id,
                'description' => $request->description ?? '',
                'description_lookup_id' => $request->description_lookup_id,
                'attachment_path' => $attachmentUrl,
                'amount' => $request->amount,
                'notes' => $request->notes,
            ]);

            // Editable transaction date (reports read off created_at). Keep the
            // current time of day for intra-day ordering; default to now.
            if ($request->filled('transaction_date')) {
                $pendingPayment->created_at = \Carbon\Carbon::parse($request->transaction_date)->setTimeFrom(now());
                $pendingPayment->save();
            }

            if ($useTransaction) {
                DB::commit();
            }
            return back()->with('success', 'Data pending disimpan');
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($pKey) {
                try {
                    $defaultDisk = config('filesystems.default');
                    $useLocal = in_array($defaultDisk, ['local', 'public']);
                    if ($useLocal) {
                        Storage::disk('public')->delete($pKey);
                    } else {
                        Storage::disk('filebase')->delete($pKey);
                    }
                } catch (\Throwable $te) { /* ignore */
                }
            }
            return back()->withErrors(['attachment' => 'Gagal menyimpan data pending: ' . $e->getMessage()])->withInput();
        }
    }

    public function deletePending($id)
    {
        $pp = PendingPayment::findOrFail($id);
        $pp->delete();
        return back()->with('success', 'Data pending dihapus');
    }

    public function updatePending(Request $request, $id)
    {
        $request->validate([
            'type' => 'sometimes|in:utang,piutang',
            'description' => 'nullable|string|max:255',
            'description_lookup_id' => [
                Rule::when($request->type, function ($type) {
                    return Rule::exists('finance_lookups', 'id')->where('type', $type);
                }),
            ],
            'amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
            'invoice_id' => 'nullable|exists:invoices,id',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ]);

        $pendingPayment = PendingPayment::findOrFail($id);
        $user = $request->user();

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        $pKey = null;
        $attachmentUrl = null;
        try {
            // Handle new attachment upload if provided
            if ($request->hasFile('attachment')) {
                // Delete old attachment if exists
                if (!empty($pendingPayment->attachment_path)) {
                    try {
                        if (!str_starts_with($pendingPayment->attachment_path, 'http')) {
                            Storage::disk('filebase')->delete($pendingPayment->attachment_path);
                        } else {
                            $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                            if (str_starts_with($pendingPayment->attachment_path, $publicBase)) {
                                $relative = ltrim(str_replace($publicBase, '', $pendingPayment->attachment_path), '/');
                                if ($relative !== '') {
                                    Storage::disk('public')->delete($relative);
                                }
                            }
                        }
                    } catch (\Throwable $e) { /* ignore */ }
                }

                $file = $request->file('attachment');
                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $safeName = Str::slug($originalName);
                $ext = $file->getClientOriginalExtension();
                $filename = time() . '_' . ($safeName ?: 'attachment') . ($ext ? ('.' . $ext) : '');
                // Decide storage based on default filesystem disk
                $defaultDisk = config('filesystems.default');
                $useLocal = in_array($defaultDisk, ['local', 'public']);
                if ($useLocal) {
                    $pKey = $file->storeAs('pending', $filename, 'public');
                    $publicBase = rtrim(config('filesystems.disks.public.url'), '/');
                    $attachmentUrl = $publicBase . '/' . ltrim($pKey, '/');
                } else {
                    // Store on Filebase (same as create)
                    $pKey = $file->storeAs('pending', $filename, 'filebase');

                    // Resolve to CID gateway URL if available; fallback to S3 URL
                    try {
                        $s3Client = new \Aws\S3\S3Client([
                            'version' => 'latest',
                            'region'  => config('filesystems.disks.filebase.region'),
                            'endpoint' => config('filesystems.disks.filebase.endpoint'),
                            'use_path_style_endpoint' => config('filesystems.disks.filebase.use_path_style_endpoint'),
                            'credentials' => [
                                'key' => config('filesystems.disks.filebase.key'),
                                'secret' => config('filesystems.disks.filebase.secret'),
                            ],
                        ]);
                        $result = $s3Client->headObject([
                            'Bucket' => config('filesystems.disks.filebase.bucket'),
                            'Key'    => $pKey,
                        ]);
                        $cid = $result['Metadata']['cid'] ?? null;
                        if ($cid) {
                            $gateway = rtrim(config('filesystems.disks.filebase.gateway_url', config('filesystems.disks.filebase.url')), '/');
                            if (str_ends_with($gateway, '/ipfs')) {
                                $gateway = substr($gateway, 0, -5);
                            }
                            $attachmentUrl = $gateway . '/ipfs/' . $cid;
                        } else {
                            $endpoint = rtrim(config('filesystems.disks.filebase.endpoint'), '/');
                            $bucket = trim(config('filesystems.disks.filebase.bucket'));
                            $attachmentUrl = $endpoint . '/' . $bucket . '/' . ltrim($pKey, '/');
                        }
                    } catch (\Throwable $e) {
                        $endpoint = rtrim(config('filesystems.disks.filebase.endpoint'), '/');
                        $bucket = trim(config('filesystems.disks.filebase.bucket'));
                        $attachmentUrl = $endpoint . '/' . $bucket . '/' . ltrim($pKey, '/');
                    }
                }
            }

            $pendingPayment->update([
                'type' => $request->type ?? $pendingPayment->type, // Keep existing type if not provided
                'description_lookup_id' => $request->description_lookup_id,
                'amount' => $request->amount,
                'notes' => $request->notes,
                'invoice_id' => $request->invoice_id,
                'attachment_path' => $attachmentUrl ?? $pendingPayment->attachment_path, // Keep existing if no new upload
            ]);

            if ($useTransaction) {
                DB::commit();
            }

            return back()->with('success', 'Data pending berhasil diperbarui');
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($pKey) {
                try {
                    $defaultDisk = config('filesystems.default');
                    $useLocal = in_array($defaultDisk, ['local', 'public']);
                    if ($useLocal) {
                        Storage::disk('public')->delete($pKey);
                    } else {
                        Storage::disk('filebase')->delete($pKey);
                    }
                } catch (\Throwable $e2) { /* ignore */
                }
            }
            return back()->withErrors(['attachment' => 'Gagal memperbarui data pending: ' . $e->getMessage()])->withInput();
        }
    }

    public function unpaidInvoices(Request $request)
    {
        $user = $request->user();
        $storeId = $user->store_id;

        $invoices = Invoice::whereHas('productTransfer', function ($q) use ($storeId) {
            $q->where('from_store_id', $storeId);
        })
            ->whereColumn('paid_amount', '<', 'total_amount')
            ->select('id', 'invoice_number', 'customer_name', DB::raw('(total_amount - paid_amount) as balance'))
            ->orderByDesc('created_at')
            ->get();

        return response()->json($invoices);
    }

    public function listLookups(Request $request)
    {
        $request->validate([
            'type' => 'required|in:expense,utang,piutang',
        ]);
        $items = FinanceLookup::where('type', $request->query('type'))
            ->orderBy('name')
            ->get(['id', 'name']);
        return response()->json($items);
    }

    public function createLookup(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:expense,utang,piutang',
            'name' => 'required|string|max:255',
        ]);
        $lookup = FinanceLookup::firstOrCreate($data, $data);
        return response()->json($lookup, 201);
    }

    public function toggleStored(Request $request, $id)
    {
        $payment = InvoicePayment::findOrFail($id);
        
        $paymentMethodName = strtolower(optional($payment->paymentMethod)->name ?? '');
        if ($paymentMethodName !== 'cash' && !str_contains($paymentMethodName, 'tunai')) {
            return response()->json([
                'message' => 'Hanya pembayaran tunai yang dapat diubah status penyimpanannya.'
            ], 422);
        }

        $payment->is_stored = !$payment->is_stored;
        $payment->save();

        return response()->json([
            'message' => 'Status penyimpanan berhasil diubah',
            'is_stored' => $payment->is_stored
        ]);
    }
}
