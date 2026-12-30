<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\Support\InteractsWithMidtrans;
use Tests\TestCase;

class TransactionManagementTest extends TestCase
{
    use InteractsWithMidtrans;
    use RefreshDatabase;

    public function test_hanya_admin_aktif_yang_dapat_membuka_manajemen_transaksi(): void
    {
        $this->get(route('admin.transactions.index'))->assertRedirect(route('login'));

        $warga = User::factory()->create();
        $this->actingAs($warga)->get(route('admin.transactions.index'))->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.transactions.index'))->assertOk();
    }

    public function test_admin_dapat_mencari_dan_memfilter_transaksi_dengan_status_pembayaran(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->create(['order_number' => 'SRK-SEARCH-001']);
        Payment::query()->create([
            'order_id' => $order->id,
            'provider_ref' => 'SRK-SEARCH-001',
            'gross_amount' => $order->total,
            'status' => PaymentStatus::Pending,
        ]);
        $lain = Order::factory()->create(['order_number' => 'SRK-OTHER-002']);
        Payment::query()->create([
            'order_id' => $lain->id,
            'provider_ref' => 'SRK-OTHER-002',
            'gross_amount' => $lain->total,
            'status' => PaymentStatus::Paid,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', ['q' => 'SRK-SEARCH', 'payment_status' => 'PENDING']))
            ->assertOk()
            ->assertSee('SRK-SEARCH-001')
            ->assertDontSee('SRK-OTHER-002');
    }

    public function test_admin_dapat_cek_ulang_pembayaran_pending_dan_aksi_dicatat_dengan_request_id(): void
    {
        $this->setUpMidtrans();
        $admin = User::factory()->admin()->create();
        $order = $this->orderDenganPayment(['total' => 112500]);

        app()->instance(PaymentGateway::class, new class extends FakePaymentGateway
        {
            public function fetchStatus(string $providerRef): array
            {
                return [
                    'order_id' => $providerRef,
                    'transaction_id' => 'trx-admin-reconcile',
                    'transaction_status' => 'settlement',
                    'status_code' => '200',
                    'gross_amount' => '112500.00',
                    'fraud_status' => 'accept',
                    'transaction_time' => '2026-12-29 10:00:00',
                ];
            }
        });

        $this->actingAs($admin)
            ->withHeader('X-Request-Id', 'req-admin-reconcile-01')
            ->post(route('admin.transactions.reconcile', $order))
            ->assertRedirect();

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'PAYMENT_RECONCILED',
            'entity_type' => Order::class,
            'entity_id' => $order->id,
            'request_id' => 'req-admin-reconcile-01',
            'result' => AuditLog::RESULT_SUCCESS,
        ]);
    }

    public function test_pembayaran_unknown_tidak_dapat_dicek_ulang_dan_tidak_membuat_audit_aksi(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->create();
        Payment::query()->create([
            'order_id' => $order->id,
            'provider_ref' => $order->order_number,
            'gross_amount' => $order->total,
            'status' => PaymentStatus::Unknown,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.transactions.reconcile', $order))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('audit_logs', ['action' => 'PAYMENT_RECONCILED', 'entity_id' => $order->id]);
    }
}
