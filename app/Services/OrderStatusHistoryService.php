<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStatusHistory;

class OrderStatusHistoryService
{
    /**
     * Mencatat perubahan status pesanan.
     */
    public function record(
        Order $order,
        ?string $fromStatus,
        string $toStatus,
        ?string $note = null
    ): ?OrderStatusHistory {
        // Tidak perlu mencatat jika status tidak berubah.
        if ($fromStatus === $toStatus) {
            return null;
        }

        return OrderStatusHistory::query()->create([
            'order_id' => $order->getKey(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
        ]);
    }
}
