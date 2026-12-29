<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentReconciliationService;
use App\Services\Payments\PaymentStatusResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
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

    public function test_error_saat_proses_tidak_menghentikan_pembayaran_lain_dan_dicoba_ulang(): void
    {
        $this->setUpMidtrans();
        $orderA = $this->orderDenganPayment(['total' => 112500]);
        $orderB = $this->orderDenganPayment(['total' => 112500]);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('settlement', 112500));

        $asli = app(PaymentStatusResolver::class);
        $mock = \Mockery::mock(PaymentStatusResolver::class);
        $mock->shouldReceive('process')->once()->andThrow(new \RuntimeException('gagal sementara'));
        $mock->shouldReceive('process')->andReturnUsing(fn (PaymentEvent $e) => $asli->process($e));
        app()->instance(PaymentStatusResolver::class, $mock);

        $this->assertSame(1, app(PaymentReconciliationService::class)->reconcile(0));

        $this->assertSame(1, Order::query()->where('status', Order::STATUS_PAID)->count());
        $this->assertSame(1, PaymentEvent::query()->where('process_status', PaymentEvent::STATUS_PENDING)->count());

        $this->assertSame(1, app(PaymentReconciliationService::class)->reconcile(0));
        $this->assertSame(2, Order::query()->where('status', Order::STATUS_PAID)->count());
    }

    public function test_perubahan_fraud_status_tidak_dianggap_duplikat(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment(['total' => 112500]);

        app()->instance(PaymentGateway::class, new class(112500) extends FakePaymentGateway
        {
            private array $urutan = [
                ['capture', 'challenge'],
                ['capture', 'accept'],
            ];

            public function __construct(private int $gross) {}

            public function fetchStatus(string $providerRef): array
            {
                [$status, $fraud] = count($this->urutan) > 1 ? array_shift($this->urutan) : $this->urutan[0];

                return [
                    'order_id' => $providerRef,
                    'transaction_id' => 'trx-'.$providerRef,
                    'transaction_status' => $status,
                    'status_code' => '200',
                    'gross_amount' => number_format($this->gross, 2, '.', ''),
                    'fraud_status' => $fraud,
                    'transaction_time' => '2026-11-15 10:00:00',
                ];
            }
        });

        $service = app(PaymentReconciliationService::class);
        $service->reconcile(0);
        $this->assertNotSame(Order::STATUS_PAID, $order->fresh()->status);

        $service->reconcile(0);
        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame(2, PaymentEvent::query()->count());
    }

    public function test_pembayaran_lebih_dari_24_jam_tidak_dicek_lagi(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment(['total' => 112500]);
        Payment::sole()->update(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('settlement', 112500));

        $this->assertSame(0, app(PaymentReconciliationService::class)->reconcile(0));
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
    }

    public function test_peringatan_pembayaran_tertahan_hanya_dicatat_sekali(): void
    {
        $this->setUpMidtrans();
        $this->orderDenganPayment(['total' => 112500]);
        Payment::sole()->update(['created_at' => now()->subMinutes(10), 'updated_at' => now()->subMinutes(10)]);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('pending'));
        Log::spy();

        $service = app(PaymentReconciliationService::class);
        $service->reconcile(0);
        $service->reconcile(0);
        $service->reconcile(0);

        Log::shouldHaveReceived('warning')
            ->with('Pembayaran belum selesai lebih dari batas peringatan', \Mockery::type('array'))
            ->once();
    }

    public function test_peringatan_tidak_dicatat_untuk_pembayaran_lebih_dari_24_jam(): void
    {
        $this->setUpMidtrans();
        $this->orderDenganPayment(['total' => 112500]);
        Payment::sole()->update(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('pending'));
        Log::spy();

        app(PaymentReconciliationService::class)->reconcile(0);

        Log::shouldNotHaveReceived('warning', [
            'Pembayaran belum selesai lebih dari batas peringatan',
            \Mockery::type('array'),
        ]);
    }

    public function test_halaman_hasil_langsung_memperbarui_status_dari_gateway(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment(['total' => 112500]);
        $pembeli = User::query()->findOrFail($order->buyer_id);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('settlement', 112500));

        $this->actingAs($pembeli)->get(route('payments.result', $order->id))->assertOk();

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
    }

    public function test_halaman_bayar_langsung_memperbarui_status_dari_gateway(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment(['total' => 112500]);
        $pembeli = User::query()->findOrFail($order->buyer_id);

        app()->instance(PaymentGateway::class, $this->gatewayDenganStatus('settlement', 112500));

        $this->actingAs($pembeli)->get(route('payments.show', $order->id))->assertOk();

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
    }

    public function test_halaman_hasil_menampilkan_pesanan_kedaluwarsa(): void
    {
        $this->setUpMidtrans();
        $order = $this->orderDenganPayment(['total' => 112500, 'status' => Order::STATUS_EXPIRED]);
        $pembeli = User::query()->findOrFail($order->buyer_id);

        $this->actingAs($pembeli)->get(route('payments.result', $order->id))
            ->assertOk()
            ->assertSee('Pesanan kedaluwarsa')
            ->assertSee('data-state="kedaluwarsa"', false);
    }
}
