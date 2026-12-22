<?php

namespace Tests\Feature\Admin;

use App\Enums\ListingType;
use App\Models\Hub;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use App\Services\AdminMonitoringService;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\ListingModerationService;
use App\Services\Payments\PaymentService;
use App\Support\ModerationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithMidtrans;
use Tests\TestCase;

/**
 * Pengujian integrasi lintas modul untuk memastikan PBI-21 konsisten dengan:
 * - PBI-11 (CartService)
 * - PBI-12 (CheckoutService & reservasi stok)
 * - PBI-13 (PaymentService, MidtransWebhookController, PaymentStatusResolver)
 * - PBI-06 (ListingModerationService)
 * - PBI-19 (Pengelolaan status akun pengguna)
 */
class AdminMonitoringSystemIntegrationTest extends TestCase
{
    use InteractsWithMidtrans;
    use RefreshDatabase;

    public function test_alur_penuh_keranjang_checkout_midtrans_moderasi_dan_suspend_konsisten_di_monitoring_dan_csv(): void
    {
        $this->setUpMidtrans();

        $admin = User::factory()->admin()->create();
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $hub = Hub::create([
            'name' => 'Bank Sampah RW 05 Dago',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Ir. H. Juanda No. 5',
            'status' => 'ACTIVE',
        ]);

        $seller = User::factory()->create(['region_id' => $region->id]);
        $buyer = User::factory()->create(['region_id' => $region->id]);

        // Listing 1: stok pas 2 -> akan habis (stok = 0) saat checkout
        $listingHabisSaatCheckout = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
            'listing_type' => ListingType::Recyclable->value,
            'title' => 'Lot Botol PET Bersih',
            'price' => 30_000,
            'stock' => 2,
            'sale_unit' => 'LOT',
        ]);

        // Listing 2: stok 5 -> masih tersisa 4 setelah checkout 1 item
        $listingMasihTersedia = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
            'listing_type' => ListingType::Preloved->value,
            'title' => 'Rak Buku Kayu Preloved',
            'price' => 45_000,
            'stock' => 5,
            'sale_unit' => 'ITEM',
        ]);

        $monitoring = app(AdminMonitoringService::class);
        $cartService = app(CartService::class);
        $checkoutService = app(CheckoutService::class);
        $paymentService = app(PaymentService::class);
        $moderationService = app(ListingModerationService::class);

        // Kondisi awal: 2 listing aktif, 3 user aktif (admin + seller + buyer), 0 pesanan lunas
        $initial = $monitoring->getDashboardData();
        $this->assertSame(2, $initial['kpis']['active_listings_count']);
        $this->assertSame(3, $initial['kpis']['active_users_count']);
        $this->assertSame(0, $initial['kpis']['total_paid_orders']);

        // 1. Pembeli memasukkan 2 barang ke keranjang dan melakukan checkout (PBI-11 & PBI-12)
        $cartService->add($buyer, $listingHabisSaatCheckout, 2);
        $cartService->add($buyer, $listingMasihTersedia, 1);

        $preview = $checkoutService->preview($buyer, $seller->id);
        $order = $checkoutService->checkout($buyer, $seller->id, 'chk-pbi21-int-001', $preview['preview_hash']);

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->status);
        $this->assertSame(105_000, $order->total);

        // Selama PENDING_PAYMENT: pesanan belum dihitung lunas, tapi listing yang stoknya 0 langsung turun dari listing aktif
        $afterCheckout = $monitoring->getDashboardData();
        $this->assertSame(1, $afterCheckout['kpis']['active_listings_count']);
        $this->assertSame(0, $afterCheckout['kpis']['total_paid_orders']);
        $this->assertSame(0, $afterCheckout['kpis']['total_amount']);

        // 2. Pembayaran dimulai & webhook settlement Midtrans diterima dua kali (idempoten, PBI-13)
        $paymentService->start($order);
        $payload = $this->notification($order, 'settlement');

        $this->postJson(route('payments.webhook'), $payload)->assertOk();
        $this->postJson(route('payments.webhook'), $payload)->assertOk();

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);

        // Setelah PAID: terhitung 1 pesanan lunas (tidak ganda meski 2 item & 2 webhook), berat null (bukan 0 kg)
        $afterPaid = $monitoring->getDashboardData();
        $this->assertSame(1, $afterPaid['kpis']['total_paid_orders']);
        $this->assertSame(3, $afterPaid['kpis']['total_items_quantity']);
        $this->assertSame(105_000, $afterPaid['kpis']['total_amount']);
        $this->assertNull($afterPaid['kpis']['known_weight_kg']);
        $this->assertSame(2, $afterPaid['kpis']['items_without_weight_count']);

        $this->assertSame(1, $afterPaid['by_type'][ListingType::Recyclable->value]['orders_count']);
        $this->assertSame(60_000, $afterPaid['by_type'][ListingType::Recyclable->value]['subtotal_amount']);
        $this->assertSame(1, $afterPaid['by_type'][ListingType::Preloved->value]['orders_count']);
        $this->assertSame(45_000, $afterPaid['by_type'][ListingType::Preloved->value]['subtotal_amount']);

        $this->assertCount(1, $afterPaid['by_hub']);
        $this->assertSame('Jawa Barat', $afterPaid['by_hub'][0]['region_name']);
        $this->assertSame('Bank Sampah RW 05 Dago', $afterPaid['by_hub'][0]['hub_name']);
        $this->assertSame(1, $afterPaid['by_hub'][0]['orders_count']);
        $this->assertSame(105_000, $afterPaid['by_hub'][0]['subtotal_amount']);

        // 3. Admin menonaktifkan listing tersisa (PBI-06) & menangguhkan akun pembeli (PBI-19)
        $moderationService->deactivate(
            $listingMasihTersedia->fresh(),
            new ModerationContext($admin, 'Informasi kondisi barang perlu diperjelas.', 'req-pbi21-mod-001')
        );

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $buyer), [
                'reason' => 'Pengujian integrasi penangguhan akun pembeli.',
            ])
            ->assertRedirect();

        // Listing aktif turun menjadi 0, user aktif turun menjadi 2, namun transaksi PAID tetap utuh di UI & CSV!
        $afterModeration = $monitoring->getDashboardData();
        $this->assertSame(0, $afterModeration['kpis']['active_listings_count']);
        $this->assertSame(2, $afterModeration['kpis']['active_users_count']);
        $this->assertSame(1, $afterModeration['kpis']['total_paid_orders']);
        $this->assertSame(105_000, $afterModeration['kpis']['total_amount']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('1 dinonaktifkan admin')
            ->assertSee('1 akun ditangguhkan')
            ->assertSee('Rp 105.000')
            ->assertSee('Belum terdata');

        $csv = $this->actingAs($admin)
            ->get(route('admin.monitoring.export'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Ringkasan,"Listing Aktif",0', $csv);
        $this->assertStringContainsString('Ringkasan,"Pengguna Aktif",2', $csv);
        $this->assertStringContainsString('Ringkasan,"Total Pesanan Lunas",1', $csv);
        $this->assertStringContainsString('Ringkasan,"Total Nilai Transaksi (Rp)",105000', $csv);
        $this->assertStringContainsString('Ringkasan,"Estimasi Berat Tercatat (kg)","Tidak diketahui"', $csv);
    }
}
