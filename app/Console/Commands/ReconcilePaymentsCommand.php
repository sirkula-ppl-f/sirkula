<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentReconciliationService;
use Illuminate\Console\Command;

class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Cek ulang pembayaran yang tertahan di status PENDING ke gateway (PBI-15)';

    public function handle(PaymentReconciliationService $reconciliation): int
    {
        $jumlah = $reconciliation->reconcile();

        $this->info("Pembayaran direkonsiliasi: {$jumlah}");

        return self::SUCCESS;
    }
}
