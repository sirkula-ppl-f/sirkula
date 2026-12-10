<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderHistoryController extends Controller
{
    /**
     * Riwayat pembelian milik user yang sedang login.
     */
    public function buyerIndex(Request $request): View
    {
        $query = $request->user()
            ->buyerOrders()
            ->with(['seller', 'items', 'payment'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return view('orders.buyer-index', [
            'orders' => $query->paginate(10)->withQueryString(),
            'statuses' => $this->statuses(),
            'selectedStatus' => $request->input('status'),
        ]);
    }

    /**
     * Riwayat penjualan milik user yang sedang login.
     */
    public function sellerIndex(Request $request): View
    {
        $query = $request->user()
            ->sellerOrders()
            ->with(['buyer', 'items', 'payment'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return view('orders.seller-index', [
            'orders' => $query->paginate(10)->withQueryString(),
            'statuses' => $this->statuses(),
            'selectedStatus' => $request->input('status'),
        ]);
    }

    /**
     * Detail pesanan untuk pembeli atau penjual yang terlibat.
     */
    public function show(Request $request, int $order): View
    {
        $user = $request->user();

        $orderData = Order::query()
            ->where(function ($query) use ($user) {
                $query->where('buyer_id', $user->getKey())
                    ->orWhere('seller_id', $user->getKey());
            })
            ->with([
                'buyer',
                'seller',
                'items',
                'payment',
                'statusHistories',
            ])
            ->findOrFail($order);

        return view('orders.show', [
            'order' => $orderData,
            'isBuyer' => $orderData->buyer_id === $user->getKey(),
        ]);
    }

    /**
     * Bukti transaksi hanya tersedia untuk pesanan yang sudah dibayar.
     */
    public function receipt(Request $request, int $order): View
    {
        $orderData = $request->user()
            ->buyerOrders()
            ->with(['buyer', 'seller', 'items', 'payment'])
            ->where('status', Order::STATUS_PAID)
            ->findOrFail($order);

        return view('orders.receipt', [
            'order' => $orderData,
        ]);
    }

    /**
     * Daftar status pesanan yang dapat digunakan sebagai filter.
     */
    private function statuses(): array
    {
        return [
            Order::STATUS_PENDING_PAYMENT,
            Order::STATUS_PAYMENT_REVIEW,
            Order::STATUS_PAID,
            Order::STATUS_CANCELLED,
            Order::STATUS_EXPIRED,
        ];
    }
}
