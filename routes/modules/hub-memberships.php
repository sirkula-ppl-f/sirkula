<?php

use App\Http\Controllers\HubMembershipController;
use App\Http\Controllers\Manager\HubMembershipReviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'role:WARGA'])->group(function () {
    Route::get('keanggotaan-hub', [HubMembershipController::class, 'index'])
        ->name('hub-memberships.index');
    Route::post('keanggotaan-hub/{hub}', [HubMembershipController::class, 'store'])
        ->name('hub-memberships.store');

    Route::prefix('pengelola')
        ->name('manager.')
        ->group(function () {
            Route::get('keanggotaan-hub', [HubMembershipReviewController::class, 'index'])
                ->name('hub-memberships.index');
            Route::patch('keanggotaan-hub/{membership}', [HubMembershipReviewController::class, 'update'])
                ->name('hub-memberships.update');
        });
});
