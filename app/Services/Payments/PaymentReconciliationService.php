<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Rekonsiliasi (PBI-15, FR-019): menanyakan status pembayaran yang tertahan ke gateway.
 *
 * Hasil gateway masuk lewat jalur yang sama dengan webhook (PaymentEvent + PaymentStatusResolver),
 * jadi aturan nominal, status, dan kunci duplikat tetap berlaku.
 */
class PaymentReconciliationService
{
    /** Pembayaran yang lebih tua dari ini tidak dicek lagi ke gateway. */
    public const JENDELA_JAM = 24;

    /** Pembayaran yang sudah lebih tua dari ini dicek ulang ke gateway. */
    public const BATAS_TUNGGU_MENIT = 5;

    /** Pembayaran yang belum selesai lebih dari ini diberi peringatan di log (NFR-006). */
    public const PERINGATAN_MENIT = 5;

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentStatusResolver $resolver,
    ) {}

    /**
     * @return int jumlah event yang berhasil diproses
     */
    public function reconcile(int $olderThanMinutes = self::BATAS_TUNGGU_MENIT): int
    {
        $diproses = $this->ulangiEventTertahan();

        $payments = Payment::query()
            ->where('status', 'PENDING')
            ->where('updated_at', '<=', now()->subMinutes($olderThanMinutes))
            ->where('created_at', '>=', now()->subHours(self::JENDELA_JAM))
            ->get();

        foreach ($payments as $payment) {
            try {
                $payload = $this->gateway->fetchStatus($payment->provider_ref);
                $event = $this->catat($payment, $payload);

                if ($event === null) {
                    continue;
                }

                $this->resolver->process($event);
                $diproses++;
            } catch (\Throwable $e) {
                $this->catatGagal($payment->provider_ref, $e);
            }
        }

        Payment::query()
            ->where('status', 'PENDING')
            ->where('created_at', '<=', now()->subMinutes(self::PERINGATAN_MENIT))
            ->where('created_at', '>=', now()->subHours(self::JENDELA_JAM))
            ->get()
            ->each(function (Payment $payment) {
                // Dicatat sekali per pembayaran, supaya log tidak penuh tiap menit.
                $sudahDicatat = ! Cache::add(
                    'peringatan-pembayaran:'.$payment->provider_ref,
                    true,
                    now()->addHours(self::JENDELA_JAM),
                );

                if ($sudahDicatat) {
                    return;
                }

                Log::warning('Pembayaran belum selesai lebih dari batas peringatan', [
                    'provider_ref' => $payment->provider_ref,
                    'batas_menit' => self::PERINGATAN_MENIT,
                ]);
            });

        return $diproses;
    }

    /**
     * Cek satu pembayaran langsung ke gateway (dipakai halaman hasil setelah pembeli kembali dari Midtrans).
     * Status tetap diambil dari server-ke-Midtrans, bukan dari parameter URL.
     */
    public function reconcileOne(Payment $payment): bool
    {
        try {
            $payload = $this->gateway->fetchStatus($payment->provider_ref);
            $event = $this->catat($payment, $payload);

            if ($event === null) {
                return false;
            }

            $this->resolver->process($event);

            return true;
        } catch (\Throwable $e) {
            $this->catatGagal($payment->provider_ref, $e);

            return false;
        }
    }

    /** Event yang tertahan di PENDING (karena error sebelumnya) dicoba lagi. */
    private function ulangiEventTertahan(): int
    {
        $diproses = 0;

        PaymentEvent::query()
            ->where('process_status', PaymentEvent::STATUS_PENDING)
            ->where('created_at', '>=', now()->subHours(self::JENDELA_JAM))
            ->orderBy('id')
            ->each(function (PaymentEvent $event) use (&$diproses) {
                try {
                    $this->resolver->process($event);
                    $diproses++;
                } catch (\Throwable $e) {
                    $this->catatGagal($event->provider_ref, $e);
                }
            });

        return $diproses;
    }

    private function catat(Payment $payment, array $payload): ?PaymentEvent
    {
        $status = (string) ($payload['transaction_status'] ?? '');

        if ($status === '') {
            return null;
        }

        // Field yang sama dengan fingerprint webhook di PaymentService, supaya perubahan
        // fraud_status (challenge lalu accept) tidak dianggap duplikat.
        $parts = [];

        foreach (['order_id', 'transaction_id', 'transaction_status', 'status_code', 'gross_amount', 'fraud_status', 'transaction_time'] as $field) {
            $parts[] = is_scalar($payload[$field] ?? null) ? (string) $payload[$field] : '';
        }

        $fingerprint = hash('sha256', implode('|', $parts));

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

    private function catatGagal(string $providerRef, \Throwable $e): void
    {
        Log::warning('Rekonsiliasi pembayaran gagal, dicoba lagi berikutnya', [
            'provider_ref' => $providerRef,
            'error' => class_basename($e),
        ]);
    }
}
