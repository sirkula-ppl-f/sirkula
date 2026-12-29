<?php

namespace App\Services\Orders;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\OrderStatusHistoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pembatalan pesanan oleh pembeli (PBI-15, FR-019).
 *
 * Hanya bisa dibatalkan selama pesanan menunggu bayar dan pembayaran belum dikirim ke gateway.
 * Stok dikembalikan dalam transaksi yang sama dengan perubahan status.
 */
class OrderCancellationService
{
    public function __construct(
        private readonly OrderStockService $stock,
        private readonly OrderStatusHistoryService $history,
    ) {}

    public function cancelByBuyer(Order $order, User $buyer): void
    {
        DB::transaction(function () use ($order, $buyer) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            if ($locked->buyer_id !== $buyer->id) {
                abort(404);
            }

            if ($locked->status !== Order::STATUS_PENDING_PAYMENT) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan ini tidak bisa dibatalkan.',
                ]);
            }

            $sudahDikirim = Payment::query()
                ->where('order_id', $locked->id)
                ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Unknown])
                ->exists();

            if ($sudahDikirim) {
                throw ValidationException::withMessages([
                    'order' => 'Status pembayaran belum dapat dipastikan atau pembayaran sudah dimulai. Pesanan tidak bisa dibatalkan.',
                ]);
            }

            $previous = $locked->status;
            $locked->update(['status' => Order::STATUS_CANCELLED]);
            $this->history->record($locked, $previous, Order::STATUS_CANCELLED, 'Dibatalkan oleh pembeli');
            $this->stock->release($locked);
        });
    }
}
