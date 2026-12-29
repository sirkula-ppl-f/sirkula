<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan ke pembeli bahwa pesanan kedaluwarsa karena belum dibayar (PBI-15, FR-019).
 */
class OrderExpiredNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_expired',
            'dedupe_key' => "order:{$this->order->id}:expired:{$notifiable->id}",
            'title' => 'Pesanan Kedaluwarsa',
            'message' => "Pesanan #{$this->order->order_number} kedaluwarsa karena belum dibayar sampai batas waktu. Stok barang sudah dikembalikan.",
            'url' => route('orders.show', $this->order),
        ];
    }
}
