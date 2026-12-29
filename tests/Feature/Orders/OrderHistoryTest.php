<?php

namespace Tests\Feature\Orders;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_hanya_melihat_riwayat_pembeliannya_sendiri(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $otherBuyer = User::factory()->create();

        $ownOrder = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $otherOrder = Order::factory()->create([
            'buyer_id' => $otherBuyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($buyer)
            ->get(route('orders.buyer.index'))
            ->assertOk()
            ->assertSee($ownOrder->order_number)
            ->assertDontSee($otherOrder->order_number);
    }

    public function test_seller_hanya_melihat_riwayat_penjualannya_sendiri(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $otherSeller = User::factory()->create();

        $ownOrder = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $otherOrder = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $otherSeller->id,
        ]);

        $this->actingAs($seller)
            ->get(route('orders.seller.index'))
            ->assertOk()
            ->assertSee($ownOrder->order_number)
            ->assertDontSee($otherOrder->order_number);
    }

    public function test_buyer_dapat_membuka_detail_pesanannya(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $order = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($buyer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee($order->order_number);
    }

    public function test_pengguna_lain_tidak_dapat_membuka_detail_pesanan(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $otherUser = User::factory()->create();

        $order = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($otherUser)
            ->get(route('orders.show', $order))
            ->assertNotFound();
    }

    public function test_buyer_dapat_membuka_bukti_transaksi_pesanan_lunas(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $order = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($buyer)
            ->get(route('orders.receipt', $order))
            ->assertOk()
            ->assertSee($order->order_number);
    }

    public function test_bukti_transaksi_pesanan_belum_lunas_ditolak(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $order = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($buyer)
            ->get(route('orders.receipt', $order))
            ->assertNotFound();
    }

    public function test_seller_tidak_dapat_membuka_bukti_transaksi_pesanan(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $order = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($seller)
            ->get(route('orders.receipt', $order))
            ->assertNotFound();
    }

    public function test_tamu_diarahkan_login_saat_membuka_riwayat_pembelian(): void
    {
        $this->get(route('orders.buyer.index'))
            ->assertRedirect(route('login'));
    }

    public function test_tamu_diarahkan_login_saat_membuka_riwayat_penjualan(): void
    {
        $this->get(route('orders.seller.index'))
            ->assertRedirect(route('login'));
    }

    public function test_buyer_dapat_memfilter_riwayat_pembelian_berdasarkan_status(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $paidOrder = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $pendingOrder = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($buyer)
            ->get(route('orders.buyer.index', [
                'status' => Order::STATUS_PAID,
            ]))
            ->assertOk()
            ->assertSee($paidOrder->order_number)
            ->assertDontSee($pendingOrder->order_number);
    }

    public function test_seller_dapat_memfilter_riwayat_penjualan_berdasarkan_status(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();

        $paidOrder = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $pendingOrder = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($seller)
            ->get(route('orders.seller.index', [
                'status' => Order::STATUS_PAID,
            ]))
            ->assertOk()
            ->assertSee($paidOrder->order_number)
            ->assertDontSee($pendingOrder->order_number);
    }

    public function test_buyer_dapat_membuka_halaman_kedua_riwayat_pembelian(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $orders = Order::factory()
            ->count(11)
            ->create([
                'buyer_id' => $buyer->id,
                'seller_id' => $seller->id,
            ]);

        $this->actingAs($buyer)
            ->get(route('orders.buyer.index'))
            ->assertOk()
            ->assertSee($orders[0]->order_number)
            ->assertDontSee($orders[10]->order_number);

        $this->get(route('orders.buyer.index', ['page' => 2]))
            ->assertOk()
            ->assertSee($orders[10]->order_number);
    }

    public function test_seller_dapat_membuka_halaman_kedua_riwayat_penjualan(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();

        $orders = Order::factory()
            ->count(11)
            ->create([
                'buyer_id' => $buyer->id,
                'seller_id' => $seller->id,
            ]);

        $this->actingAs($seller)
            ->get(route('orders.seller.index'))
            ->assertOk()
            ->assertSee($orders[0]->order_number)
            ->assertDontSee($orders[10]->order_number);

        $this->get(route('orders.seller.index', ['page' => 2]))
            ->assertOk()
            ->assertSee($orders[10]->order_number);
    }

    public function test_detail_pesanan_menampilkan_riwayat_perubahan_status(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $order = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PENDING_PAYMENT,
            'to_status' => Order::STATUS_PAID,
            'note' => 'Pembayaran berhasil dikonfirmasi.',
        ]);

        $this->actingAs($buyer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Pembayaran berhasil dikonfirmasi.');
    }

    public function test_seller_dapat_membuka_detail_pesanannya_sendiri(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $order = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($seller)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee($order->order_number);
    }

    public function test_pengguna_lain_tidak_dapat_membuka_bukti_transaksi(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $otherUser = User::factory()->create();

        $order = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($otherUser)
            ->get(route('orders.receipt', $order))
            ->assertNotFound();
    }

    public function test_dashboard_warga_menampilkan_pintasan_riwayat_pesanan_tanpa_teks_placeholder(): void
    {
        $warga = User::factory()->create();

        $this->actingAs($warga)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Halaman ini masih placeholder')
            ->assertSee(route('orders.buyer.index'), false)
            ->assertSee(route('orders.seller.index'), false)
            ->assertSee('Riwayat Pembelian')
            ->assertSee('Riwayat Penjualan');
    }

    public function test_riwayat_pembelian_menampilkan_tombol_lanjutkan_pembayaran_hanya_saat_bisa_dibayar(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $payableOrder = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'status' => Order::STATUS_PENDING_PAYMENT,
            'expires_at' => now()->addHours(12),
        ]);

        $paidOrder = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $this->actingAs($buyer)
            ->get(route('orders.buyer.index'))
            ->assertOk()
            ->assertSee(route('payments.show', $payableOrder->id), false)
            ->assertSee('Lanjutkan Pembayaran')
            ->assertDontSee(route('payments.show', $paidOrder->id), false);
    }
}
