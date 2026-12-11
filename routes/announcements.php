<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AnnouncementController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('announcements')->group(function () {
        Route::get('/', [AnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('/active', [AnnouncementController::class, 'getActiveForUser'])->name('announcements.active');
        Route::post('/', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::put('/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::delete('/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
        Route::patch('/{announcement}/toggle', [AnnouncementController::class, 'toggleActive'])->name('announcements.toggle');
    });
});
