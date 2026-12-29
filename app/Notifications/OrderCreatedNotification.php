<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderCreatedNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $isSeller = $notifiable->id === $this->order->seller_id;

        return [
            'type' => 'order_created',
            'dedupe_key' => "order:{$this->order->id}:created:{$notifiable->id}",
            'title' => $isSeller ? 'Pesanan Baru Masuk' : 'Pesanan Berhasil Dibuat',
            'message' => $isSeller
                ? "Pesanan #{$this->order->order_number} baru saja dibuat dan menunggu pembayaran pembeli."
                : "Pesanan #{$this->order->order_number} berhasil dibuat. Selesaikan pembayaran sebelum batas waktu berakhir.",
            'url' => $isSeller
                ? route('orders.show', $this->order)
                : route('payments.show', $this->order),
        ];
    }
}
