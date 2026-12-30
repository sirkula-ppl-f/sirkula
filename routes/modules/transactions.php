<?php

use App\Http\Controllers\Admin\TransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'role:ADMIN'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/transaksi', [TransactionController::class, 'index'])->name('transactions.index');
        Route::post('/transaksi/{order}/cek-ulang', [TransactionController::class, 'reconcile'])
            ->whereNumber('order')
            ->middleware('throttle:10,1')
            ->name('transactions.reconcile');
    });
