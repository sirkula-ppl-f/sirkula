<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Services\Payments\PaymentReconciliationService;
use App\Support\RequestId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        $search = $this->stringQuery($request->query('q'), 100);
        $orderStatus = $this->allowedQuery($request->query('order_status'), [
            Order::STATUS_PENDING_PAYMENT,
            Order::STATUS_PAYMENT_REVIEW,
            Order::STATUS_PAID,
            Order::STATUS_CANCELLED,
            Order::STATUS_EXPIRED,
        ]);
        $paymentStatus = $this->allowedQuery($request->query('payment_status'), array_map(fn (PaymentStatus $status) => $status->value, PaymentStatus::cases()));
        $problemOnly = $request->boolean('problem_only');

        $orders = Order::query()
            ->with(['buyer:id,name,email', 'seller:id,name,email', 'payment'])
            ->when($search !== null, function ($query) use ($search) {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                $query->where(function ($nested) use ($escaped) {
                    $nested->whereRaw("orders.order_number LIKE ? ESCAPE '!'", ["%{$escaped}%"])
                        ->orWhereHas('buyer', fn ($buyer) => $buyer->whereRaw("name LIKE ? ESCAPE '!'", ["%{$escaped}%"])->orWhereRaw("email LIKE ? ESCAPE '!'", ["%{$escaped}%"]))
                        ->orWhereHas('seller', fn ($seller) => $seller->whereRaw("name LIKE ? ESCAPE '!'", ["%{$escaped}%"])->orWhereRaw("email LIKE ? ESCAPE '!'", ["%{$escaped}%"]))
                        ->orWhereHas('payment', fn ($payment) => $payment->whereRaw("provider_ref LIKE ? ESCAPE '!'", ["%{$escaped}%"]));
                });
            })
            ->when($orderStatus !== null, fn ($query) => $query->where('orders.status', $orderStatus))
            ->when($paymentStatus !== null, fn ($query) => $query->whereHas('payment', fn ($payment) => $payment->where('status', $paymentStatus)))
            ->when($problemOnly, fn ($query) => $query->where(function ($nested) {
                $nested->where('orders.status', Order::STATUS_PAYMENT_REVIEW)
                    ->orWhereHas('payment', fn ($payment) => $payment
                        ->where('status', PaymentStatus::Pending->value)
                        ->where('payments.updated_at', '<=', now()->subMinutes(PaymentReconciliationService::BATAS_TUNGGU_MENIT))); 
            }))
            ->latest('orders.created_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.transactions.index', compact('orders', 'search', 'orderStatus', 'paymentStatus', 'problemOnly'));
    }

    public function reconcile(Request $request, Order $order, PaymentReconciliationService $reconciliation): RedirectResponse
    {
        $order->load('payment');
        $payment = $order->payment;

        // UNKNOWN, status final, dan pesanan tanpa payment tidak boleh diproses dari panel admin.
        if ($payment === null || $payment->status !== PaymentStatus::Pending) {
            return back()->with('error', 'Cek ulang hanya tersedia untuk pembayaran berstatus PENDING.');
        }

        $requestId = RequestId::for($request);
        $success = $reconciliation->reconcileOne($payment);

        AuditLog::query()->create([
            'user_id' => $request->user()->getKey(),
            'action' => 'PAYMENT_RECONCILED',
            'entity_type' => Order::class,
            'entity_id' => $order->getKey(),
            'result' => $success ? AuditLog::RESULT_SUCCESS : AuditLog::RESULT_REJECTED,
            'request_id' => $requestId,
            'reason' => $success
                ? 'Admin menjalankan cek ulang status pembayaran ke payment gateway.'
                : 'Admin menjalankan cek ulang, tetapi gateway tidak memberikan event status baru atau terjadi kegagalan.',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        return back()->with(
            $success ? 'success' : 'error',
            $success
                ? 'Cek ulang pembayaran selesai. Status terbaru sudah diproses.'
                : 'Cek ulang tidak menghasilkan perubahan status. Periksa kembali nanti atau lihat log aplikasi.'
        );
    }

    private function stringQuery(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }

    /** @param list<string> $allowed */
    private function allowedQuery(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
