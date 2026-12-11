<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return redirect()->route('beranda');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('beranda', function () {
        return redirect()->route('sales.index');
    })->name('beranda');
});


require __DIR__.'/settings.php';
require __DIR__.'/hr.php';
require __DIR__.'/sales.php';
require __DIR__.'/auth.php';
require __DIR__.'/gudang.php';
require __DIR__.'/finance.php';
require __DIR__.'/announcements.php';
require __DIR__.'/stores.php';
