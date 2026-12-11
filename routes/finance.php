<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FinanceController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('finance')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('finance.index');
        Route::post('expenses', [FinanceController::class, 'storeExpense'])->name('finance.expenses.store');
        Route::put('expenses/{id}', [FinanceController::class, 'updateExpense'])->name('finance.expenses.update');
        Route::delete('expenses/{id}', [FinanceController::class, 'deleteExpense'])->name('finance.expenses.delete');
        Route::post('pending', [FinanceController::class, 'storePending'])->name('finance.pending.store');
        Route::put('pending/{id}', [FinanceController::class, 'updatePending'])->name('finance.pending.update');
        Route::delete('pending/{id}', [FinanceController::class, 'deletePending'])->name('finance.pending.delete');
        Route::get('unpaid-invoices', [FinanceController::class, 'unpaidInvoices'])->name('finance.unpaid-invoices');
        Route::get('lookups', [FinanceController::class, 'listLookups'])->name('finance.lookups.index');
        Route::post('lookups', [FinanceController::class, 'createLookup'])->name('finance.lookups.store');
        // Neraca (income & expense timeline)
        Route::get('neraca', [FinanceController::class, 'getNeraca'])->name('finance.neraca');
        Route::get('export/neraca', [FinanceController::class, 'exportNeraca'])->name('finance.export.neraca');
        // Export Pending (utang & piutang timeline)
        Route::get('export/pending', [FinanceController::class, 'exportPending'])->name('finance.export.pending');
        Route::put('payments/{id}/toggle-stored', [FinanceController::class, 'toggleStored'])->name('finance.payments.toggle-stored');
    });
});
