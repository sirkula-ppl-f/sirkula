<?php

use App\Http\Controllers\Admin\GuideController;
use App\Http\Controllers\GuideTrackingController;
use App\Http\Controllers\PublicGuideController;
use Illuminate\Support\Facades\Route;

// Halaman panduan publik
Route::get('/panduan', [PublicGuideController::class, 'index'])
    ->name('guides.public.index');

// Halaman pengelolaan panduan khusus admin
Route::middleware(['auth', 'active', 'role:ADMIN'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/panduan', [GuideController::class, 'index'])
            ->name('guides.index');

        Route::get('/panduan/buat', [GuideController::class, 'create'])
            ->name('guides.create');

        Route::post('/panduan', [GuideController::class, 'store'])
            ->name('guides.store');

        Route::get('/panduan/{guide}/ubah', [GuideController::class, 'edit'])
            ->name('guides.edit');

        Route::put('/panduan/{guide}', [GuideController::class, 'update'])
            ->name('guides.update');
    });

// Tracking panduan
Route::middleware('throttle:60,1')
    ->prefix('panduan')
    ->name('guides.')
    ->group(function () {
        Route::post('/{guide}/tayang', [GuideTrackingController::class, 'view'])
            ->name('view');

        Route::post('/{guide}/interaksi', [GuideTrackingController::class, 'interact'])
            ->name('interact');
    });
