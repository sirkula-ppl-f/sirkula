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
            'type' => 'payment_pending',
            'dedupe_key' => "payment_review:{$this->order->id}",
            'title' => 'Pembayaran sedang diperiksa',
            'message' => "Pesanan {$this->order->order_number} sedang dicek ke payment gateway.",
            'url' => route('notifications.index'),
        ];
    }
}
