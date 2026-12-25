<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\Support\InteractsWithMidtrans;
use Tests\TestCase;

/**
 * PBI-15 / FR-019: rekonsiliasi pembayaran tertahan ke gateway.
 */
class PaymentReconciliationTest extends TestCase
{
    use InteractsWithMidtrans;
    use RefreshDatabase;

    /** Gateway palsu yang mengembalikan status tertentu untuk pemanggilan fetchStatus. */
    private function gatewayDenganStatus(string $status, ?int $gross = null): PaymentGateway
    {
        return new class($status, $gross) extends FakePaymentGateway
        {
            public function __construct(private string $status, private ?int $gross) {}

            public function fetchStatus(string $providerRef): array
            {
                return [
                    'order_id' => $providerRef,
                    'transaction_id' => 'trx-'.$providerRef,
                    'transaction_status' => $this->status,
                    'status_code' => '200',
                    'gross_amount' => number_format($this->gross ?? 0, 2, '.', ''),
                    'fraud_status' => 'accept',
                    'transaction_time' => '2026-11-15 10:00:00',
                ];
            }
        };
    }

    public function test_pembayaran_tertahan_yang_sudah_settlement_menjadikan_pesanan_lunas(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment(['total' => 112500]);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('settlement', 112500));

        $this->assertSame(1, app(PaymentReconciliationService::class)->reconcile(0));

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame('PAID', Payment::sole()->status->value);
    }

    public function test_pembayaran_yang_masih_pending_di_gateway_tidak_diubah(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment();

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('pending'));

        app(PaymentReconciliationService::class)->reconcile(0);

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame('PENDING', Payment::sole()->status->value);
    }

    public function test_dijalankan_berulang_tidak_menggandakan_hasil(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment(['total' => 112500]);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('settlement', 112500));

        $service = app(PaymentReconciliationService::class);
        $service->reconcile(0);
        $service->reconcile(0);
        $service->reconcile(0);

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame(1, PaymentEvent::query()->count());
    }

    public function test_pembayaran_yang_baru_saja_diubah_dilewati(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment(['total' => 112500]);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('settlement', 112500));

        $this->assertSame(0, app(PaymentReconciliationService::class)->reconcile(15));
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
    }

    public function test_perintah_payments_reconcile_berjalan(): void
    {
        $this->setUpMidtrans();
        $this->orderDenganPayment();

        $this->artisan('payments:reconcile')->assertSuccessful();
    }
}
