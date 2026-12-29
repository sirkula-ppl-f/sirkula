<?php

use App\Http\Controllers\OrderCancellationController;
use App\Http\Controllers\OrderHistoryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active'])
    ->prefix('pesanan')
    ->name('orders.')
    ->group(function () {
        Route::get('/pembelian', [OrderHistoryController::class, 'buyerIndex'])
            ->name('buyer.index');

        Route::get('/penjualan', [OrderHistoryController::class, 'sellerIndex'])
            ->name('seller.index');

        Route::get('/{order}/bukti', [OrderHistoryController::class, 'receipt'])
            ->whereNumber('order')
            ->name('receipt');

        Route::post('/{order}/batal', [OrderCancellationController::class, 'cancel'])
            ->whereNumber('order')
            ->name('cancel');

        Route::get('/{order}', [OrderHistoryController::class, 'show'])
            ->whereNumber('order')
            ->name('show');
    });
