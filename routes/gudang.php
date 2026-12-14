<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GudangController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('gudang')->group(function () {
        Route::get('/', [GudangController::class, 'index'])->name('gudang');

        Route::get('products', [GudangController::class, 'products'])->name('gudang.products');
        Route::get('products/export', [GudangController::class, 'exportProducts'])->name('gudang.products.export');
        Route::get('products/full', [GudangController::class, 'productsFull']);
        Route::get('products/import/stores', [GudangController::class, 'importStores'])->name('gudang.products.import.stores');
        Route::post('products/import', [GudangController::class, 'importProducts'])->name('gudang.products.import');
        Route::get('products/{id}', [GudangController::class, 'show'])->name('gudang.show');
        Route::get('products/{id}/detail', [GudangController::class, 'showDetail'])->name('gudang.show.detail');
        Route::get('products/{productId}/variant/{variantId}/sizes', [GudangController::class, 'variantSizesStock']);
        Route::post('products', [GudangController::class, 'store']);
        Route::put('products/{id}', [GudangController::class, 'updateProduct']);
        Route::delete('products/{id}', [GudangController::class, 'destroyProduct']);

        Route::post('transfer', [GudangController::class, 'transfer']);

        Route::post('products/{id}/variant', [GudangController::class, 'addVariant']);
        Route::put('variant/{id}', [GudangController::class, 'updateVariant']);
        Route::delete('variant/{id}', [GudangController::class, 'deleteVariant']);
        Route::get('variant/{id}/stock', [GudangController::class, 'stockAvailability']);
        Route::get('variant/{variantId}/availability', [GudangController::class, 'stockAvailability']);

        Route::post('variant-size', [GudangController::class, 'addVariantSize']);
        Route::put('variant-size/{id}', [GudangController::class, 'updateVariantSize']);
        Route::delete('variant-size/{id}', [GudangController::class, 'deleteVariantSize']);

        Route::get('stock-transfers/{type}', [GudangController::class, 'stockTransfers'])->name('gudang.stock-transfers');
        Route::get('transfers/{transferId}/items', [GudangController::class, 'transferItems'])->name('gudang.transfer-items');
        Route::patch('transfers/{id}', [GudangController::class, 'updateTransferIn'])->name('gudang.transfer.update');
        Route::get('surat-jalan/{id}', [GudangController::class, 'suratJalan'])->name('gudang.surat-jalan');
        Route::delete('surat-jalan/{id}', [GudangController::class, 'destroySuratJalan'])->name('gudang.surat-jalan.destroy');
    });
});

// Public, signed route for printable surat jalan link
Route::get('/gudang/surat-jalan/{id}/print', [GudangController::class, 'printSuratJalan'])
    ->name('gudang.surat-jalan.print')
    ->middleware('signed');

Route::get('/gudang/surat-jalan/{id}/pdf', [GudangController::class, 'downloadSuratJalanPdf'])
    ->name('gudang.surat-jalan.pdf')
    ->middleware('signed');
