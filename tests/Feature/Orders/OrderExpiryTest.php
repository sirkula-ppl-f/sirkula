<?php

namespace Tests\Feature\Orders;

use App\Enums\ListingType;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Orders\OrderExpiryService;
use App\Services\Orders\OrderStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-15 / FR-019: kedaluwarsa otomatis dan pengembalian stok.
 */
class OrderExpiryTest extends TestCase
{
    use RefreshDatabase;

    /** Pesanan menunggu bayar dengan satu item; stok listing sudah dikurangi checkout. */
    private function pesanan(int $stokTersisa, int $jumlahDibeli, \DateTimeInterface|string $expiresAt, string $status = Order::STATUS_PENDING_PAYMENT): array
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::factory()->create([
            'user_id' => $seller->id,
            'stock' => $stokTersisa,
        ]);

        $order = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 10000 * $jumlahDibeli,
            'status' => $status,
            'expires_at' => $expiresAt,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'listing_id' => $listing->id,
            'title_snapshot' => 'Barang uji',
            'type_snapshot' => ListingType::Preloved,
            'unit_price' => 10000,
            'quantity' => $jumlahDibeli,
            'subtotal' => 10000 * $jumlahDibeli,
        ]);

        return [$order, $listing];
    }

    public function test_pesanan_lewat_batas_ditandai_kedaluwarsa_dan_stok_kembali(): void
    {
        [$order, $listing] = $this->pesanan(stokTersisa: 3, jumlahDibeli: 2, expiresAt: now()->subMinute());

        $jumlah = app(OrderExpiryService::class)->expireDue();

        $this->assertSame(1, $jumlah);
        $this->assertSame(Order::STATUS_EXPIRED, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->stock_released_at);
        $this->assertSame(5, $listing->fresh()->stock);
    }

    public function test_pesanan_belum_lewat_batas_tidak_disentuh(): void
    {
        [$order, $listing] = $this->pesanan(stokTersisa: 3, jumlahDibeli: 2, expiresAt: now()->addHour());

        $jumlah = app(OrderExpiryService::class)->expireDue();

        $this->assertSame(0, $jumlah);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(3, $listing->fresh()->stock);
    }

    public function test_pesanan_lunas_tidak_pernah_kedaluwarsa(): void
    {
        [$order, $listing] = $this->pesanan(
            stokTersisa: 3,
            jumlahDibeli: 2,
            expiresAt: now()->subHour(),
            status: Order::STATUS_PAID,
        );

        app(OrderExpiryService::class)->expireDue();

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertNull($order->fresh()->stock_released_at);
        $this->assertSame(3, $listing->fresh()->stock);
    }

    public function test_stok_tidak_bertambah_dua_kali_saat_dijalankan_ulang(): void
    {
        [, $listing] = $this->pesanan(stokTersisa: 3, jumlahDibeli: 2, expiresAt: now()->subMinute());

        $service = app(OrderExpiryService::class);
        $service->expireDue();
        $service->expireDue();
        $service->expireDue();

        $this->assertSame(5, $listing->fresh()->stock);
    }

    public function test_perintah_orders_expire_berjalan_dan_melapor_jumlah(): void
    {
        $this->pesanan(stokTersisa: 3, jumlahDibeli: 2, expiresAt: now()->subMinute());

        $this->artisan('orders:expire')
            ->expectsOutput('Pesanan kedaluwarsa: 1')
            ->assertSuccessful();
    }

    public function test_gagal_melepas_stok_membatalkan_perubahan_status(): void
    {
        [$order] = $this->pesanan(stokTersisa: 3, jumlahDibeli: 2, expiresAt: now()->subMinute());

        $this->app->instance(OrderStockService::class, new class extends OrderStockService
        {
            public function release(Order $order): bool
            {
                throw new \RuntimeException('gagal');
            }
        });

        try {
            app(OrderExpiryService::class)->expireDue();
        } catch (\RuntimeException) {
        }

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
    }

    public function test_pembeli_mendapat_notifikasi_saat_pesanan_kedaluwarsa(): void
    {
        [$order] = $this->pesanan(stokTersisa: 3, jumlahDibeli: 2, expiresAt: now()->subMinute());
        $pembeli = User::query()->findOrFail($order->buyer_id);

        app(OrderExpiryService::class)->expireDue();

        $notifikasi = $pembeli->notifications()->first();
        $this->assertNotNull($notifikasi);
        $this->assertSame('order_expired', $notifikasi->data['type']);
        $this->assertStringContainsString($order->order_number, $notifikasi->data['message']);
    }
}
