<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PaymentPaidNotification extends Notification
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
            'type' => 'payment_paid',
            'title' => 'Pembayaran Berhasil',
            'message' => $isSeller
                ? "Pesanan #{$this->order->order_number} telah dibayar oleh pembeli. Silakan segera diproses."
                : "Pembayaran untuk pesanan #{$this->order->order_number} telah dikonfirmasi.",
            'url' => route('orders.show', $this->order),
            'dedupe_key' => "order:{$this->order->id}:paid:{$notifiable->id}",
        ];
    }
}
