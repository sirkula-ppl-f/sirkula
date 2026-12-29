<?php

namespace Tests\Feature\Orders;

use App\Enums\ListingType;
use App\Enums\PaymentStatus;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-15 / FR-019: pembatalan oleh pembeli dan pengembalian stok.
 */
class OrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    /** Pesanan dengan satu item; stok listing sudah dikurangi checkout. */
    private function pesanan(User $buyer, string $status = Order::STATUS_PENDING_PAYMENT, int $stokTersisa = 3, int $jumlah = 2): array
    {
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['user_id' => $seller->id, 'stock' => $stokTersisa]);

        $order = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 10000 * $jumlah,
            'status' => $status,
            'expires_at' => now()->addHour(),
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'listing_id' => $listing->id,
            'title_snapshot' => 'Barang uji',
            'type_snapshot' => ListingType::Preloved,
            'unit_price' => 10000,
            'quantity' => $jumlah,
            'subtotal' => 10000 * $jumlah,
        ]);

        return [$order, $listing];
    }

    public function test_pembeli_membatalkan_pesanan_menunggu_bayar_dan_stok_kembali(): void
    {
        $buyer = User::factory()->create();
        [$order, $listing] = $this->pesanan($buyer);

        $this->actingAs($buyer)->post(route('orders.cancel', $order))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('status', 'Pesanan dibatalkan dan stok dikembalikan.');

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->stock_released_at);
        $this->assertSame(5, $listing->fresh()->stock);
    }

    public function test_tombol_batal_hanya_muncul_di_detail_pesanan_pembeli(): void
    {
        $buyer = User::factory()->create();
        [$order] = $this->pesanan($buyer);

        $this->actingAs($buyer)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Batalkan Pesanan')
            ->assertSee('Yakin ingin membatalkan pesanan ini?');

        $seller = User::query()->findOrFail($order->seller_id);
        $this->actingAs($seller)->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee('Batalkan Pesanan');
    }

    public function test_pembeli_lain_tidak_bisa_membatalkan(): void
    {
        $buyer = User::factory()->create();
        [$order, $listing] = $this->pesanan($buyer);

        $this->actingAs(User::factory()->create())->post(route('orders.cancel', $order))
            ->assertNotFound();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(3, $listing->fresh()->stock);
    }

    public function test_pesanan_yang_sudah_lunas_tidak_bisa_dibatalkan(): void
    {
        $buyer = User::factory()->create();
        [$order, $listing] = $this->pesanan($buyer, Order::STATUS_PAID);

        $this->actingAs($buyer)->post(route('orders.cancel', $order))
            ->assertSessionHasErrors('order');

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame(3, $listing->fresh()->stock);
    }

    public function test_pembayaran_unknown_tidak_boleh_dibatalkan(): void
    {
        $buyer = User::factory()->create();
        [$order, $listing] = $this->pesanan($buyer);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider_ref' => $order->order_number,
            'gross_amount' => $order->total,
            'status' => PaymentStatus::Unknown,
        ]);

        $this->actingAs($buyer)->post(route('orders.cancel', $order))
            ->assertSessionHasErrors('order');

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(3, $listing->fresh()->stock);
    }

    public function test_tombol_batal_tidak_ditampilkan_untuk_pembayaran_unknown(): void
    {
        $buyer = User::factory()->create();
        [$order] = $this->pesanan($buyer);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider_ref' => $order->order_number,
            'gross_amount' => $order->total,
            'status' => PaymentStatus::Unknown,
        ]);

        $this->actingAs($buyer)->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee('dusk="cancel-order"', false);
    }

    public function test_pembayaran_yang_sudah_dikirim_menghalangi_pembatalan(): void
    {
        $buyer = User::factory()->create();
        [$order, $listing] = $this->pesanan($buyer);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider_ref' => $order->order_number,
            'gross_amount' => $order->total,
            'status' => PaymentStatus::Pending,
        ]);

        $this->actingAs($buyer)->post(route('orders.cancel', $order))
            ->assertSessionHasErrors('order');

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(3, $listing->fresh()->stock);
    }
}
