<?php

namespace App\Console\Commands;

use App\Services\Orders\OrderExpiryService;
use Illuminate\Console\Command;

class ExpireOrdersCommand extends Command
{
    protected $signature = 'orders:expire';

    protected $description = 'Tandai pesanan yang lewat batas bayar sebagai kedaluwarsa dan lepas stoknya';

    public function handle(OrderExpiryService $expiry): int
    {
        $count = $expiry->expireDue();

        $this->info("Pesanan kedaluwarsa: {$count}");

        return self::SUCCESS;
    }
}
