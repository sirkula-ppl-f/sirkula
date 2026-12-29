<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\Payments\PaymentReconciliationService;
use App\Services\Payments\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function show(Request $request, int $order): View
    {
        $pesanan = $this->ownOrder($request, $order);

        // Pembayaran yang sudah selesai di Midtrans (popup ditutup, tab ini tetap terbuka)
        // dicek ulang ke gateway saat halaman ini dibuka.
        if ($pesanan->payment?->status === PaymentStatus::Pending) {
            app(PaymentReconciliationService::class)->reconcileOne($pesanan->payment);
            $pesanan->refresh()->load(['payment', 'seller']);
        }

        return view('payments.show', ['order' => $pesanan]);
    }

    public function store(Request $request, int $order): RedirectResponse
    {
        $payment = $this->payments->start($this->ownOrder($request, $order));

        return redirect()->away($payment->redirect_url);
    }

    /**
     * Halaman hasil: statusnya selalu dibaca dari database, tidak dari parameter redirect Midtrans.
     */
    public function result(Request $request, int $order): View
    {
        $pesanan = $this->ownOrder($request, $order);

        // Setelah pembeli kembali dari Midtrans, minta status ke gateway langsung.
        // Berguna di lokal, karena webhook tidak bisa masuk ke 127.0.0.1.
        if ($pesanan->payment?->status === PaymentStatus::Pending) {
            app(PaymentReconciliationService::class)->reconcileOne($pesanan->payment);
            $pesanan->refresh()->load(['payment', 'seller']);
        }

        return view('payments.result', ['order' => $pesanan]);
    }

    /**
     * Hanya pembeli pemilik pesanan; pesanan orang lain menghasilkan 404 (NFR-008).
     */
    private function ownOrder(Request $request, int $id): Order
    {
        return Order::query()
            ->with(['payment', 'seller'])
            ->where('buyer_id', $request->user()->getKey())
            ->findOrFail($id);
    }
}
