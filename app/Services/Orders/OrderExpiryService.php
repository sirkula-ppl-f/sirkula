<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderExpiredNotification;
use App\Services\OrderStatusHistoryService;
use App\Support\NotificationSender;
use Illuminate\Support\Facades\DB;

/**
 * Menandai pesanan yang lewat batas bayar sebagai EXPIRED dan melepas stoknya (FR-019).
 */
class OrderExpiryService
{
    public function __construct(
        private readonly OrderStockService $stock,
        private readonly OrderStatusHistoryService $history,
    ) {}

    /**
     * @return int jumlah pesanan yang baru ditandai kedaluwarsa
     */
    public function expireDue(): int
    {
        $ids = Order::query()
            ->where('status', Order::STATUS_PENDING_PAYMENT)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->pluck('id');

        $count = 0;

        foreach ($ids as $id) {
            $expired = DB::transaction(function () use ($id) {
                $order = Order::query()->lockForUpdate()->find($id);

                // Pesanan bisa sudah dibayar atau dibatalkan setelah daftar id diambil.
                if ($order === null || $order->status !== Order::STATUS_PENDING_PAYMENT) {
                    return false;
                }

                $previousStatus = $order->status;

                $order->update([
                    'status' => Order::STATUS_EXPIRED,
                ]);

                $this->history->record(
                    $order,
                    $previousStatus,
                    Order::STATUS_EXPIRED,
                    'Pesanan kedaluwarsa karena melewati batas waktu pembayaran.'
                );

                $this->stock->release($order);
                NotificationSender::send(User::query()->find($order->buyer_id), new OrderExpiredNotification($order));

                return true;
            });

            if ($expired) {
                $count++;
            }
        }

        return $count;
    }
}
