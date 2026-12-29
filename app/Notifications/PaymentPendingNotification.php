<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PaymentPendingNotification extends Notification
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
            'type' => 'payment_review',
            'dedupe_key' => "order:{$this->order->id}:payment_review:{$notifiable->id}",
            'title' => 'Pembayaran Perlu Ditinjau',
            'message' => "Pembayaran untuk pesanan #{$this->order->order_number} memerlukan peninjauan admin karena pembayaran diterima setelah pesanan dibatalkan atau kedaluwarsa.",
            'url' => route('orders.show', $this->order),
        ];
    }
}
