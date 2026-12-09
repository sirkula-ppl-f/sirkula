<?php

namespace App\Services\Orders;

use App\Models\Listing;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Mengembalikan stok barang pesanan saat pesanan dibatalkan atau kedaluwarsa (PBI-15).
 *
 * Checkout (PBI-12) langsung mengurangi stok listing, tanpa tabel reservasi terpisah.
 * Karena itu pengembalian stok cukup menambah kembali jumlah tiap item pesanan.
 * Pengembalian hanya terjadi sekali, dijaga oleh kolom orders.stock_released_at.
 */
class OrderStockService
{
    public function release(Order $order): bool
    {
        return DB::transaction(function () use ($order) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            if ($locked->stock_released_at !== null) {
                return false;
            }

            foreach ($locked->items()->get() as $item) {
                Listing::query()
                    ->whereKey($item->listing_id)
                    ->increment('stock', $item->quantity);
            }

            $locked->update(['stock_released_at' => now()]);

            return true;
        });
    }
}
