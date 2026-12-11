<?php

use App\Http\Controllers\HrController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/hr/users', [HrController::class, 'index'])->name('hr.users.index');
    Route::post('/hr/users', [HrController::class, 'store'])->name('hr.users.store');
    Route::put('/hr/users/{user}', [HrController::class, 'update'])->name('hr.users.update');
    Route::delete('/hr/users/{user}', [HrController::class, 'destroy'])->name('hr.users.destroy');
});
