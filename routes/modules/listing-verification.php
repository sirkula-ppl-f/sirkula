<?php

use App\Http\Controllers\Manager\ListingVerificationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'role:WARGA'])
    ->prefix('pengelola/verifikasi-listing')
    ->name('manager.listing-verification.')
    ->group(function () {
        Route::get('/', [ListingVerificationController::class, 'index'])->name('index');
        Route::get('{listing}', [ListingVerificationController::class, 'show'])->name('show');
        Route::patch('{listing}', [ListingVerificationController::class, 'update'])->name('update');
    });
