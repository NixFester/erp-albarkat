<?php

namespace App\Http\Controllers;

use App\Models\CashTransfer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PendingPayment;
use App\Models\FinanceLookup;
use App\Models\Store;
use App\Services\FraudNotifier;
use App\Services\UploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class FinanceController extends Controller
{
    public function __construct(
        private readonly UploadService $uploadService,
        private readonly FraudNotifier $fraudNotifier,
    ) {}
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
            ->where('expenses.is_personal', false)
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('expenses.store_id', $effectiveStoreId);
            })
            ->whereBetween('expenses.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);

        // Union and order by time (wrap in subquery to ensure ordering applies)
        $union = $income->unionAll($expenses);

        if ($effectiveStoreId) {
            $cashIn = CashTransfer::select(
                DB::raw('COALESCE(cash_transfers.transaction_date, cash_transfers.created_at) as waktu'),
                DB::raw('cash_transfers.transfer_number as no_bukti'),
                DB::raw("CONCAT('Terima Cash dari ', COALESCE(fs.name, '-')) as deskripsi"),
                DB::raw("COALESCE(cash_transfers.notes, 'Kirim Cash Antar Cabang') as keterangan"),
                DB::raw('cash_transfers.amount as masuk'),
                DB::raw('0 as keluar')
            )
                ->leftJoin('stores as fs', 'fs.id', '=', 'cash_transfers.from_store_id')
                ->where('cash_transfers.status', 'confirmed')
                ->where('cash_transfers.to_store_id', $effectiveStoreId)
                ->whereDate('cash_transfers.transaction_date', '>=', $startDate)
                ->whereDate('cash_transfers.transaction_date', '<=', $endDate);

            $cashOut = CashTransfer::select(
                DB::raw('COALESCE(cash_transfers.transaction_date, cash_transfers.created_at) as waktu'),
                DB::raw('cash_transfers.transfer_number as no_bukti'),
                DB::raw("CONCAT('Kirim Cash ke ', COALESCE(ts.name, '-')) as deskripsi"),
                DB::raw("COALESCE(cash_transfers.notes, 'Kirim Cash Antar Cabang') as keterangan"),
                DB::raw('0 as masuk'),
                DB::raw('cash_transfers.amount as keluar')
            )
                ->leftJoin('stores as ts', 'ts.id', '=', 'cash_transfers.to_store_id')
                ->where('cash_transfers.status', 'confirmed')
                ->where('cash_transfers.from_store_id', $effectiveStoreId)
                ->whereDate('cash_transfers.transaction_date', '>=', $startDate)
                ->whereDate('cash_transfers.transaction_date', '<=', $endDate);

            $union = $union->unionAll($cashIn)->unionAll($cashOut);
        }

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
            ->where('invoices.is_cancelled', false)
            ->where('invoice_payments.created_at', '<', "$startDate 00:00:00")
            ->sum('invoice_payments.amount');

        $priorExpense = Expense::where('expenses.is_personal', false)
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('expenses.store_id', $effectiveStoreId);
            })
            ->where('expenses.created_at', '<', "$startDate 00:00:00")
            ->sum('expenses.total');

        if ($effectiveStoreId) {
            $priorCashIn = CashTransfer::where('status', 'confirmed')
                ->where('to_store_id', $effectiveStoreId)
                ->whereDate('transaction_date', '<', $startDate)
                ->sum('amount');

            $priorCashOut = CashTransfer::where('status', 'confirmed')
                ->where('from_store_id', $effectiveStoreId)
                ->whereDate('transaction_date', '<', $startDate)
                ->sum('amount');

            $priorIncome = (float) $priorIncome + (float) $priorCashIn;
            $priorExpense = (float) $priorExpense + (float) $priorCashOut;
        }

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

        // Derived Piutang rows from unpaid customer invoices
        $piutangInvoices = Invoice::query()
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($subQuery) use ($effectiveStoreId) {
                    $subQuery->where('product_transfers.from_store_id', $effectiveStoreId)
                        ->orWhere('invoices.from_store_id', $effectiveStoreId);
                });
            })
            ->whereColumn('invoices.paid_amount', '<', 'invoices.total_amount')
            ->where('invoices.is_cancelled', false)
            ->whereBetween('invoices.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"])
            ->select([
                DB::raw('invoices.created_at as waktu'),
                DB::raw("CONCAT(invoices.invoice_number, ' - ', COALESCE(invoices.customer_name, '')) as deskripsi"),
                DB::raw("'' as keterangan"),
                DB::raw('0 as utang'),
                DB::raw('(invoices.total_amount - invoices.paid_amount) as piutang'),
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
        $union = $piutangInvoices->unionAll($manualUtang)->unionAll($manualPiutang);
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
            ->where('expenses.is_personal', false)
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where('expenses.store_id', $effectiveStoreId);
            })
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereBetween('expenses.created_at', ["$startDate 00:00:00", "$endDate 23:59:59"]);
            })
            ->orderByDesc('expenses.created_at')
            ->select('expenses.*', DB::raw('stores.name as store_name'), DB::raw('COALESCE(el.name, expenses.description) as description'))
            ->get();

        // Manual utang (from pending_payments)
        $utang = PendingPayment::query()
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
                DB::raw('pending_payments.invoice_id as invoice_id'),
            ])
            ->get();

        // Uang Pending (Piutang): unpaid customer invoices + manual piutang
        $piutangInvoices = Invoice::query()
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
                DB::raw('-(100000000 + invoices.id) as id'),
                DB::raw("CONCAT(invoices.invoice_number, ' - ', COALESCE(invoices.customer_name, '')) as description"),
                DB::raw('(invoices.total_amount - invoices.paid_amount) as amount'),
                DB::raw('COALESCE(direct_stores.name, transfer_stores.name) as store_name'),
                DB::raw('invoices.created_at as created_at'),
                DB::raw('NULL as notes'),
                DB::raw('NULL as attachment_path'),
                DB::raw('invoices.id as invoice_id'),
            ])
            ->get();

        $manualPiutang = PendingPayment::query()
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

        $piutang = $piutangInvoices->concat($manualPiutang)->sortByDesc('created_at')->values();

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
        $user = $request->user();
        Gate::forUser($user)->authorize('create', Expense::class);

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

        $storeId = $user->store_id;
        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        $uploaded = null;
        try {
            if ($request->hasFile('attachment')) {
                $uploaded = $this->uploadService->store($request->file('attachment'), 'expenses');
            }

            $transactionAt = $request->filled('transaction_date')
                ? \Carbon\Carbon::parse($request->transaction_date)->setTimeFrom(now())
                : now();

            $expense = Expense::create([
                'store_id' => $storeId,
                'user_id' => $user->id,
                'description' => $request->description ?? '',
                'description_lookup_id' => $request->description_lookup_id,
                'attachment_path' => $uploaded['url'] ?? null,
                'total' => $request->total,
                'notes' => $request->notes,
                'transaction_date' => $transactionAt->toDateString(),
            ]);

            if ($request->filled('transaction_date')) {
                $expense->created_at = $transactionAt;
                $expense->save();
            }

            if ($useTransaction) {
                DB::commit();
            }

            if ($request->filled('transaction_date') && $transactionAt->toDateString() !== now()->toDateString()) {
                $this->fraudNotifier->notifyBackdatedTransaction(
                    'Pengeluaran',
                    $expense->description ?: ('#' . $expense->id),
                    $transactionAt->toDateString(),
                    $user
                );
            }

            return back()->with('success', 'Pengeluaran disimpan');
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($uploaded) {
                $this->uploadService->deleteByPath($uploaded['path'], $uploaded['disk']);
            }
            return back()->withErrors(['attachment' => 'Gagal menyimpan pengeluaran: ' . $e->getMessage()])->withInput();
        }
    }

    public function deleteExpense(Request $request, $id)
    {
        $expense = Expense::with('store')->findOrFail($id);
        Gate::forUser($request->user())->authorize('delete', $expense);

        $this->uploadService->deleteByUrl($expense->attachment_path);
        $expense->deleted_by = $request->user()->id;
        $expense->save();
        $expense->delete();

        $this->fraudNotifier->notifyFinancialRecordModified(
            'Pengeluaran',
            'dihapus',
            $expense->description ?: ('ID #' . $expense->id),
            (float) $expense->total,
            $expense->store?->name,
            $request->user()
        );

        return back()->with('success', 'Pengeluaran dihapus');
    }

    public function updateExpense(Request $request, $id)
    {
        $expense = Expense::with('store')->findOrFail($id);
        Gate::forUser($request->user())->authorize('update', $expense);

        $request->validate([
            'description' => 'nullable|string|max:255',
            'description_lookup_id' => [
                Rule::exists('finance_lookups', 'id')->where('type', 'expense'),
            ],
            'total' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ]);

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        $uploaded = null;
        try {
            if ($request->hasFile('attachment')) {
                $this->uploadService->deleteByUrl($expense->attachment_path);
                $uploaded = $this->uploadService->store($request->file('attachment'), 'expenses');
            }

            $expense->update([
                'description_lookup_id' => $request->description_lookup_id,
                'total' => $request->total,
                'notes' => $request->notes,
                'attachment_path' => $uploaded['url'] ?? $expense->attachment_path, // Keep existing if no new upload
            ]);

            if ($useTransaction) {
                DB::commit();
            }

            $this->fraudNotifier->notifyFinancialRecordModified(
                'Pengeluaran',
                'diubah',
                $expense->description ?: ('ID #' . $expense->id),
                (float) $expense->total,
                $expense->store?->name,
                $request->user()
            );

            return back()->with('success', 'Pengeluaran berhasil diperbarui');
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($uploaded) {
                $this->uploadService->deleteByPath($uploaded['path'], $uploaded['disk']);
            }
            return back()->withErrors(['attachment' => 'Gagal memperbarui pengeluaran: ' . $e->getMessage()])->withInput();
        }
    }

    public function storePending(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('create', PendingPayment::class);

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

        $storeId = $user->store_id;

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        $uploaded = null;
        try {
            if ($request->hasFile('attachment')) {
                $uploaded = $this->uploadService->store($request->file('attachment'), 'pending');
            }

            $transactionAt = $request->filled('transaction_date')
                ? \Carbon\Carbon::parse($request->transaction_date)->setTimeFrom(now())
                : now();

            $pendingPayment = PendingPayment::create([
                'store_id' => $storeId,
                'user_id' => $user->id,
                'type' => $request->type,
                'invoice_id' => $request->invoice_id,
                'description' => $request->description ?? '',
                'description_lookup_id' => $request->description_lookup_id,
                'attachment_path' => $uploaded['url'] ?? null,
                'amount' => $request->amount,
                'notes' => $request->notes,
                'transaction_date' => $transactionAt->toDateString(),
            ]);

            if ($request->filled('transaction_date')) {
                $pendingPayment->created_at = $transactionAt;
                $pendingPayment->save();
            }

            if ($useTransaction) {
                DB::commit();
            }

            if ($request->filled('transaction_date') && $transactionAt->toDateString() !== now()->toDateString()) {
                $this->fraudNotifier->notifyBackdatedTransaction(
                    ucfirst($pendingPayment->type),
                    $pendingPayment->description ?: ('#' . $pendingPayment->id),
                    $transactionAt->toDateString(),
                    $user
                );
            }

            return back()->with('success', 'Data pending disimpan');
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($uploaded) {
                $this->uploadService->deleteByPath($uploaded['path'], $uploaded['disk']);
            }
            return back()->withErrors(['attachment' => 'Gagal menyimpan data pending: ' . $e->getMessage()])->withInput();
        }
    }

    public function deletePending(Request $request, $id)
    {
        $pp = PendingPayment::with('store')->findOrFail($id);
        Gate::forUser($request->user())->authorize('delete', $pp);

        $this->uploadService->deleteByUrl($pp->attachment_path);
        $pp->deleted_by = $request->user()->id;
        $pp->save();
        $pp->delete();

        $this->fraudNotifier->notifyFinancialRecordModified(
            ucfirst($pp->type),
            'dihapus',
            $pp->description ?: ('ID #' . $pp->id),
            (float) $pp->amount,
            $pp->store?->name,
            $request->user()
        );

        return back()->with('success', 'Data pending dihapus');
    }

    public function updatePending(Request $request, $id)
    {
        $pendingPayment = PendingPayment::with('store')->findOrFail($id);
        Gate::forUser($request->user())->authorize('update', $pendingPayment);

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

        $useTransaction = env('DB_TRANS', true);
        if ($useTransaction) {
            DB::beginTransaction();
        }

        $uploaded = null;
        try {
            if ($request->hasFile('attachment')) {
                $this->uploadService->deleteByUrl($pendingPayment->attachment_path);
                $uploaded = $this->uploadService->store($request->file('attachment'), 'pending');
            }

            $pendingPayment->update([
                'type' => $request->type ?? $pendingPayment->type, // Keep existing type if not provided
                'description_lookup_id' => $request->description_lookup_id,
                'amount' => $request->amount,
                'notes' => $request->notes,
                'invoice_id' => $request->invoice_id,
                'attachment_path' => $uploaded['url'] ?? $pendingPayment->attachment_path, // Keep existing if no new upload
            ]);

            if ($useTransaction) {
                DB::commit();
            }

            $this->fraudNotifier->notifyFinancialRecordModified(
                ucfirst($pendingPayment->type),
                'diubah',
                $pendingPayment->description ?: ('ID #' . $pendingPayment->id),
                (float) $pendingPayment->amount,
                $pendingPayment->store?->name,
                $request->user()
            );

            return back()->with('success', 'Data pending berhasil diperbarui');
        } catch (\Throwable $e) {
            if ($useTransaction) {
                DB::rollBack();
            }
            if ($uploaded) {
                $this->uploadService->deleteByPath($uploaded['path'], $uploaded['disk']);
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
        if (!in_array($request->user()?->role, ['super_admin', 'admin_acc'], true)) {
            abort(403, 'Hanya Admin Keuangan atau Super Admin yang dapat mengubah status setoran.');
        }

        $payment = InvoicePayment::findOrFail($id);
        
        $paymentMethodName = strtolower(optional($payment->paymentMethod)->name ?? '');
        if ($paymentMethodName !== 'cash' && !str_contains($paymentMethodName, 'tunai')) {
            return response()->json([
                'message' => 'Hanya pembayaran tunai yang dapat diubah status penyimpanannya.'
            ], 422);
        }

        $payment->is_stored = !$payment->is_stored;
        $payment->stored_by = $request->user()->id;
        $payment->stored_at = $payment->is_stored ? now() : null;
        $payment->save();

        return response()->json([
            'message' => 'Status penyimpanan berhasil diubah',
            'is_stored' => $payment->is_stored
        ]);
    }
}
