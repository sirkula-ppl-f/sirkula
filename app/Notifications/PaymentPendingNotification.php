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
            'type' => 'payment_paid',
            'dedupe_key' => "payment_paid:{$this->order->id}:{$notifiable->id}",
            'title' => 'Pembayaran lunas',
            'message' => "Pesanan {$this->order->order_number} telah dibayar.",
            'url' => route('orders.show', $this->order),
        ];
    }
}
