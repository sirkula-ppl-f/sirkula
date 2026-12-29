<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Peringatan admin ketika pembayaran terlambat dan pesanan masuk PAYMENT_REVIEW. */
class AdminPaymentReviewNotification extends Notification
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
            'type' => 'admin_payment_review',
            'dedupe_key' => "order:{$this->order->id}:payment-review:admin:{$notifiable->id}",
            'title' => 'Pembayaran Perlu Ditinjau',
            'message' => "Pembayaran pesanan #{$this->order->order_number} terlambat atau tidak sesuai kondisi pesanan. Silakan cek ulang melalui halaman Transaksi & Pembayaran.",
            'url' => route('admin.transactions.index', ['q' => $this->order->order_number, 'problem_only' => 1]),
        ];
    }
}
