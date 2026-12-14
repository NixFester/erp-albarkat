<?php

use App\Http\Controllers\SalesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('sales')->group(function () {
    // Canonical sales index path and name
    Route::get('/', [SalesController::class, 'index'])->name('sales.index');
    // Aliases to support old links and avoid trailing-slash redirect loops
    Route::get('/invoices', [SalesController::class, 'index'])->name('sales.invoices');
    Route::get('/invoices/', [SalesController::class, 'index']);
    Route::get('/statistics', [SalesController::class, 'statistics'])->name('sales.statistics');
    Route::get('/create', [SalesController::class, 'create'])->name('sales.create');
    Route::get('/create-bulk', [SalesController::class, 'createBulk'])->name('sales.create.bulk');
    Route::post('/', [SalesController::class, 'store'])->name('sales.store');
    Route::post('/bulk', [SalesController::class, 'storeBulk'])->name('sales.store.bulk');
    Route::get('/report', [SalesController::class, 'report'])->name('sales.report');
    Route::get('/products', [SalesController::class, 'getProducts'])->name('sales.products');
    Route::get('/{id}', [SalesController::class, 'show'])->name('sales.show');
    Route::post('/{id}/payment', [SalesController::class, 'addPayment'])->name('sales.payment.add');
    Route::post('/{id}/cancel', [SalesController::class, 'cancel'])->name('sales.cancel');
});

// Public, signed route for printable invoice link
Route::get('/sales/{id}/print', [SalesController::class, 'print'])
    ->name('sales.print')
    ->middleware('signed');

Route::get('/sales/{id}/pdf', [SalesController::class, 'downloadPdf'])
    ->name('sales.pdf')
    ->middleware('signed');
