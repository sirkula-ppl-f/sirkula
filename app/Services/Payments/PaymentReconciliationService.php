<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Support\Facades\Log;

/**
 * Rekonsiliasi (PBI-15, FR-019): menanyakan status pembayaran yang tertahan ke gateway.
 *
 * Hasil gateway masuk lewat jalur yang sama dengan webhook (PaymentEvent + PaymentStatusResolver),
 * jadi aturan nominal, status, dan kunci duplikat tetap berlaku.
 */
class PaymentReconciliationService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentStatusResolver $resolver,
    ) {}

    /**
     * @return int jumlah pembayaran yang hasilnya diproses ulang
     */
    public function reconcile(int $olderThanMinutes = 15): int
    {
        $batas = now()->subMinutes($olderThanMinutes);

        $payments = Payment::query()
            ->where('status', 'PENDING')
            ->where('updated_at', '<=', $batas)
            ->get();

        $diproses = 0;

        foreach ($payments as $payment) {
            try {
                $payload = $this->gateway->fetchStatus($payment->provider_ref);
            } catch (\Throwable $e) {
                Log::warning('Rekonsiliasi gagal diambil dari gateway', [
                    'provider_ref' => $payment->provider_ref,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            $event = $this->catat($payment, $payload);

            if ($event === null) {
                continue;
            }

            $this->resolver->process($event);
            $diproses++;
        }

        return $diproses;
    }

    private function catat(Payment $payment, array $payload): ?PaymentEvent
    {
        $status = (string) ($payload['transaction_status'] ?? '');

        if ($status === '') {
            return null;
        }

        $fingerprint = hash('sha256', implode('|', [
            'reconcile',
            $payment->provider_ref,
            $status,
            (string) ($payload['transaction_time'] ?? ''),
        ]));

        if (PaymentEvent::query()->where('fingerprint', $fingerprint)->exists()) {
            return null;
        }

        return PaymentEvent::query()->create([
            'payment_id' => $payment->id,
            'fingerprint' => $fingerprint,
            'provider_ref' => $payment->provider_ref,
            'transaction_status' => $status,
            'payload' => $payload,
            'process_status' => PaymentEvent::STATUS_PENDING,
            'received_at' => now(),
        ]);
    }
}
