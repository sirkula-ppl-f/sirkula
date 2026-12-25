<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// PBI-15 (FR-019): cek pesanan kedaluwarsa setiap menit.
Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();

// PBI-15 (FR-019): rekonsiliasi pembayaran yang tertahan, setiap 5 menit.
Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
