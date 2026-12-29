<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Orders\OrderCancellationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderCancellationController extends Controller
{
    public function cancel(Request $request, Order $order, OrderCancellationService $service): RedirectResponse
    {
        $service->cancelByBuyer($order, $request->user());

        return redirect()
            ->route('orders.show', $order)
            ->with('status', 'Pesanan dibatalkan dan stok dikembalikan.');
    }
}
