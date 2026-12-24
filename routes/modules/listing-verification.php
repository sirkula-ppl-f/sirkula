<?php

use App\Http\Controllers\Manager\ListingVerificationController;
use Illuminate\Support\Facades\Route;

// FR-011: Pengelola Hub (peran WARGA yang ditugaskan) dan Admin sebagai peninjau cadangan.
// Cakupan hub dan larangan meninjau listing sendiri ditegakkan di ListingVerificationService.
Route::middleware(['auth', 'active', 'role:WARGA,ADMIN'])
    ->prefix('pengelola/verifikasi-listing')
    ->name('manager.listing-verification.')
    ->group(function () {
        Route::get('/', [ListingVerificationController::class, 'index'])->name('index');
        Route::get('{listing}', [ListingVerificationController::class, 'show'])->whereNumber('listing')->name('show');
        Route::patch('{listing}', [ListingVerificationController::class, 'update'])
            ->whereNumber('listing')
            ->middleware('throttle:listing-review')
            ->name('update');
    });
