<?php

use App\Http\Controllers\Admin\AuditLogController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Modul Log Audit Aktivitas (FR-021 / PBI-19, PBI-06, PBI-01)
|--------------------------------------------------------------------------
|
| Read-only untuk Admin aktif: log audit tidak dapat diubah atau dihapus.
|
*/

Route::middleware(['auth', 'active', 'role:ADMIN'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/log-audit', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });
