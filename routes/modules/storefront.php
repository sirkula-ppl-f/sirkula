<?php

use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'role:WARGA'])->group(function () {
    Route::get('/etalase-saya', [StorefrontController::class, 'edit'])->name('storefront.edit');
    Route::post('/etalase-saya', [StorefrontController::class, 'store'])->name('storefront.store');
    Route::put('/etalase-saya', [StorefrontController::class, 'update'])->name('storefront.update');
});

// Halaman etalase publik.
Route::get('/etalase/{slug}', [StorefrontController::class, 'show'])->name('storefront.show');
