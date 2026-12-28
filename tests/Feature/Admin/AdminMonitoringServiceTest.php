<?php

namespace Tests\Feature\Admin;

use App\Enums\ListingType;
use App\Models\Hub;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Region;
use App\Models\User;
use App\Services\AdminMonitoringService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMonitoringServiceTest extends TestCase
{
    use RefreshDatabase;

    private AdminMonitoringService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AdminMonitoringService::class);
    }

    public function test_hanya_menghitung_pesanan_lunas_dan_mengabaikan_status_non_paid(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();

        $paidOrder = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 75_000,
        ]);
        OrderItem::factory()->recyclable(5.00)->create([
            'order_id' => $paidOrder->id,
            'quantity' => 3,
            'unit_price' => 25_000,
            'subtotal' => 75_000,
        ]);

        // Status belum lunas / gagal / dibatalkan / PAYMENT_REVIEW wajib diabaikan
        foreach (['pending', 'paymentReview', 'cancelled', 'expired'] as $state) {
            $nonPaid = $state === 'pending'
                ? Order::factory()->create(['buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'total' => 100_000])
                : Order::factory()->{$state}()->create(['buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'total' => 100_000]);

            OrderItem::factory()->recyclable(10.00)->create([
                'order_id' => $nonPaid->id,
                'quantity' => 2,
                'subtotal' => 100_000,
            ]);
        }

        $data = $this->service->getDashboardData();

        $this->assertSame(1, $data['kpis']['total_paid_orders']);
        $this->assertSame(3, $data['kpis']['total_items_quantity']);
        $this->assertSame(75_000, $data['kpis']['total_amount']);
        $this->assertSame(15.0, $data['kpis']['known_weight_kg']);
        $this->assertSame(1, $data['by_type'][ListingType::Recyclable->value]['orders_count']);
    }

    public function test_grafik_menghitung_pesanan_tanpa_item_hanya_saat_tanpa_filter_wilayah(): void
    {
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $paidAt = CarbonImmutable::now(AdminMonitoringService::TIMEZONE)->startOfMonth()->utc();
        Order::factory()->paid($paidAt)->create(['total' => 25_000]);

        $all = $this->service->monthlySeries($this->service->normalizeFilters(), 1);
        $filtered = $this->service->monthlySeries($this->service->normalizeFilters(['region_id' => $region->id]), 1);

        $this->assertSame(1, $all[0]['orders_count']);
        $this->assertSame(25_000, $all[0]['total_amount']);
        $this->assertNull($all[0]['known_weight_kg']);
        $this->assertSame(0, $filtered[0]['orders_count']);
        $this->assertSame(0, $filtered[0]['total_amount']);
    }

    public function test_satu_pesanan_di_dua_hub_dihitung_sekali_per_wilayah_dan_dipisah_per_hub(): void
    {
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $seller = User::factory()->create(['region_id' => $region->id]);
        $order = Order::factory()->paid()->create(['seller_id' => $seller->id, 'total' => 90_000]);

        foreach (['Dago' => 60_000, 'Cibiru' => 30_000] as $name => $subtotal) {
            $hub = Hub::create([
                'name' => $name,
                'type' => 'BANK_SAMPAH',
                'region_id' => $region->id,
                'public_address' => 'Jl. '.$name,
                'status' => 'ACTIVE',
            ]);
            $listing = Listing::factory()->create([
                'user_id' => $seller->id,
                'region_id' => $region->id,
                'hub_id' => $hub->id,
                'listing_type' => ListingType::Preloved->value,
            ]);
            $item = OrderItem::factory()->preloved(1.25);
            if ($name === 'Cibiru') {
                $item = $item->withoutWeight();
            }
            $item->create([
                'order_id' => $order->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
                'unit_price' => $subtotal,
                'subtotal' => $subtotal,
            ]);
        }

        $data = $this->service->getDashboardData(['region_id' => $region->id]);
        $this->assertCount(1, $data['by_region']);
        $this->assertArrayNotHasKey('hub_id', $data['by_region'][0]);
        $this->assertSame(1, $data['by_region'][0]['orders_count']);
        $this->assertSame(90_000, $data['by_region'][0]['subtotal_amount']);
        $this->assertSame(1.25, $data['by_region'][0]['known_weight_kg']);
        $this->assertSame(['Dago', 'Cibiru'], array_column($data['by_hub'], 'hub_name'));
        $this->assertSame([60_000, 30_000], array_column($data['by_hub'], 'subtotal_amount'));
        $this->assertSame([1.25, null], array_column($data['by_hub'], 'known_weight_kg'));
        $this->assertSame(1, $data['by_type'][ListingType::Preloved->value]['orders_count']);
        $this->assertSame(0, $data['by_type'][ListingType::Upcycle->value]['orders_count']);
    }

    public function test_satu_pesanan_dengan_banyak_item_tidak_dihitung_ganda(): void
    {
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $hub = Hub::create([
            'name' => 'Bank Sampah Dago',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Dago No. 10',
            'status' => 'ACTIVE',
        ]);

        $seller = User::factory()->create(['region_id' => $region->id]);
        $buyer = User::factory()->create();

        $listing1 = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
            'listing_type' => ListingType::Preloved->value,
        ]);
        $listing2 = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
            'listing_type' => ListingType::Upcycle->value,
        ]);

        $order = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 120_000,
        ]);

        // 2 item PRELOVED + 1 item UPCYCLE dalam 1 pesanan yang sama
        OrderItem::factory()->preloved(2.00)->create([
            'order_id' => $order->id,
            'listing_id' => $listing1->id,
            'quantity' => 1,
            'unit_price' => 50_000,
            'subtotal' => 50_000,
        ]);
        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $order->id,
            'listing_id' => $listing1->id,
            'quantity' => 2,
            'unit_price' => 20_000,
            'subtotal' => 40_000,
        ]);
        OrderItem::factory()->upcycle(0.50)->create([
            'order_id' => $order->id,
            'listing_id' => $listing2->id,
            'quantity' => 1,
            'unit_price' => 30_000,
            'subtotal' => 30_000,
        ]);

        $data = $this->service->getDashboardData();

        $this->assertSame(1, $data['kpis']['total_paid_orders']);
        $this->assertSame(4, $data['kpis']['total_items_quantity']);
        $this->assertSame(120_000, $data['kpis']['total_amount']);
        $this->assertSame(2.5, $data['kpis']['known_weight_kg']);
        $this->assertSame(2, $data['kpis']['items_with_weight_count']);
        $this->assertSame(1, $data['kpis']['items_without_weight_count']);

        // Per tipe: PRELOVED punya 2 baris item tetapi tetap 1 pesanan unik
        $this->assertSame(1, $data['by_type'][ListingType::Preloved->value]['orders_count']);
        $this->assertSame(3, $data['by_type'][ListingType::Preloved->value]['quantity_total']);
        $this->assertSame(90_000, $data['by_type'][ListingType::Preloved->value]['subtotal_amount']);

        // Per wilayah & per hub: tetap 1 pesanan unik
        $this->assertCount(1, $data['by_region']);
        $this->assertSame(1, $data['by_region'][0]['orders_count']);
        $this->assertSame(120_000, $data['by_region'][0]['subtotal_amount']);

        $this->assertCount(1, $data['by_hub']);
        $this->assertSame('Jawa Barat', $data['by_hub'][0]['region_name']);
        $this->assertSame('Bank Sampah Dago', $data['by_hub'][0]['hub_name']);
        $this->assertSame(1, $data['by_hub'][0]['orders_count']);
        $this->assertSame(120_000, $data['by_hub'][0]['subtotal_amount']);
    }

    public function test_berat_tidak_diketahui_bernilai_null_dan_tidak_dianggap_nol(): void
    {
        $order = Order::factory()->paid()->create(['total' => 40_000]);
        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $order->id,
            'quantity' => 2,
            'subtotal' => 40_000,
        ]);

        $data = $this->service->getDashboardData();

        $this->assertNull($data['kpis']['known_weight_kg']);
        $this->assertSame(0, $data['kpis']['items_with_weight_count']);
        $this->assertSame(1, $data['kpis']['items_without_weight_count']);
        $this->assertNull($data['by_type'][ListingType::Preloved->value]['known_weight_kg']);
        $this->assertNull($data['by_region'][0]['known_weight_kg']);
        $this->assertNull($data['by_hub'][0]['known_weight_kg']);
    }

    public function test_menghitung_listing_aktif_dan_pengguna_aktif_sesuai_aturan_bisnis(): void
    {
        $regionA = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $regionB = Region::create(['name' => 'DKI Jakarta', 'code' => '31']);

        $hubAktif = Hub::create([
            'name' => 'Hub Aktif',
            'type' => 'BANK_SAMPAH',
            'region_id' => $regionA->id,
            'public_address' => 'Jl. Aktif',
            'status' => 'ACTIVE',
        ]);
        $hubArsip = Hub::create([
            'name' => 'Hub Arsip',
            'type' => 'BANK_SAMPAH',
            'region_id' => $regionA->id,
            'public_address' => 'Jl. Arsip',
            'status' => 'ARCHIVED',
        ]);

        $sellerAktifA = User::factory()->create(['region_id' => $regionA->id]);
        $sellerAktifB = User::factory()->create(['region_id' => $regionB->id]);
        $sellerSuspended = User::factory()->suspended()->create(['region_id' => $regionA->id]);

        // 2 listing aktif di Region A (hub aktif), 1 listing aktif di Region B
        Listing::factory()->count(2)->create([
            'user_id' => $sellerAktifA->id,
            'region_id' => $regionA->id,
            'hub_id' => $hubAktif->id,
            'stock' => 3,
        ]);
        Listing::factory()->create([
            'user_id' => $sellerAktifB->id,
            'region_id' => $regionB->id,
            'hub_id' => null,
            'stock' => 2,
        ]);

        // Listing tidak memenuhi syarat aktif (wajib tidak dihitung)
        Listing::factory()->stok(0)->create(['user_id' => $sellerAktifA->id, 'region_id' => $regionA->id, 'hub_id' => $hubAktif->id]);
        Listing::factory()->belumDisetujui()->create(['user_id' => $sellerAktifA->id, 'region_id' => $regionA->id, 'hub_id' => $hubAktif->id]);
        Listing::factory()->create(['user_id' => $sellerAktifA->id, 'region_id' => $regionA->id, 'hub_id' => $hubAktif->id, 'publish_status' => 'INACTIVE']);
        Listing::factory()->create(['user_id' => $sellerSuspended->id, 'region_id' => $regionA->id, 'hub_id' => $hubAktif->id]);
        Listing::factory()->create(['user_id' => $sellerAktifA->id, 'region_id' => $regionA->id, 'hub_id' => $hubArsip->id]);
        Listing::factory()->dinonaktifkanAdmin()->create(['user_id' => $sellerAktifA->id, 'region_id' => $regionA->id, 'hub_id' => $hubAktif->id]);

        $all = $this->service->getDashboardData();
        $this->assertSame(3, $all['kpis']['active_listings_count']);
        $this->assertSame(2, $all['kpis']['active_users_count']);

        $filteredRegionA = $this->service->getDashboardData(['region_id' => $regionA->id]);
        $this->assertSame(2, $filteredRegionA['kpis']['active_listings_count']);
        $this->assertSame(1, $filteredRegionA['kpis']['active_users_count']);

        $filteredHub = $this->service->getDashboardData(['hub_id' => $hubAktif->id]);
        $this->assertSame(2, $filteredHub['kpis']['active_listings_count']);
    }

    public function test_filter_periode_wilayah_dan_hub_serta_grafik_bulanan_wib(): void
    {
        $nowWib = CarbonImmutable::create(2026, 11, 20, 10, 0, 0, AdminMonitoringService::TIMEZONE);
        $this->travelTo($nowWib);

        $jabar = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $jateng = Region::create(['name' => 'Jawa Tengah', 'code' => '33']);

        $hubBandung = Hub::create([
            'name' => 'Hub RW 05 Dago',
            'type' => 'RW',
            'region_id' => $jabar->id,
            'public_address' => 'Bandung',
            'status' => 'ACTIVE',
        ]);
        $hubSemarang = Hub::create([
            'name' => 'Hub Bank Sampah Semarang',
            'type' => 'BANK_SAMPAH',
            'region_id' => $jateng->id,
            'public_address' => 'Semarang',
            'status' => 'ACTIVE',
        ]);

        $sellerJabar = User::factory()->create(['region_id' => $jabar->id]);
        $sellerJateng = User::factory()->create(['region_id' => $jateng->id]);
        $buyer = User::factory()->create();

        $listingBandung = Listing::factory()->create([
            'user_id' => $sellerJabar->id,
            'region_id' => $jabar->id,
            'hub_id' => $hubBandung->id,
        ]);
        $listingSemarang = Listing::factory()->create([
            'user_id' => $sellerJateng->id,
            'region_id' => $jateng->id,
            'hub_id' => $hubSemarang->id,
        ]);

        // Pesanan 1 Nov 2026 01:00 WIB (= 31 Okt 2026 18:00 UTC) di Bandung -> wajib masuk bulan Nov 2026
        $novOrder = Order::factory()->paid(CarbonImmutable::create(2026, 11, 1, 1, 0, 0, AdminMonitoringService::TIMEZONE)->utc())->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $sellerJabar->id,
            'total' => 50_000,
        ]);
        OrderItem::factory()->recyclable(5.00)->create([
            'order_id' => $novOrder->id,
            'listing_id' => $listingBandung->id,
            'quantity' => 2,
            'subtotal' => 50_000,
        ]);

        // Pesanan 2 bulan lalu (Sep 2026) di Semarang
        $sepOrder = Order::factory()->paid(CarbonImmutable::create(2026, 9, 15, 14, 0, 0, AdminMonitoringService::TIMEZONE)->utc())->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $sellerJateng->id,
            'total' => 80_000,
        ]);
        OrderItem::factory()->upcycle(1.50)->create([
            'order_id' => $sepOrder->id,
            'listing_id' => $listingSemarang->id,
            'quantity' => 1,
            'subtotal' => 80_000,
        ]);

        // Filter bulan ini -> hanya Nov (Bandung)
        $thisMonth = $this->service->getDashboardData(['periode' => AdminMonitoringService::PERIOD_THIS_MONTH]);
        $this->assertSame(1, $thisMonth['kpis']['total_paid_orders']);
        $this->assertSame(50_000, $thisMonth['kpis']['total_amount']);

        // Filter wilayah Jawa Tengah -> hanya Semarang
        $onlyJateng = $this->service->getDashboardData(['region_id' => $jateng->id]);
        $this->assertSame(1, $onlyJateng['kpis']['total_paid_orders']);
        $this->assertSame(80_000, $onlyJateng['kpis']['total_amount']);
        $this->assertCount(1, $onlyJateng['by_hub']);
        $this->assertSame('Hub Bank Sampah Semarang', $onlyJateng['by_hub'][0]['hub_name']);

        // Filter hub Bandung -> hanya Bandung
        $onlyBandung = $this->service->getDashboardData(['hub_id' => $hubBandung->id]);
        $this->assertSame(1, $onlyBandung['kpis']['total_paid_orders']);
        $this->assertSame(50_000, $onlyBandung['kpis']['total_amount']);

        // Grafik bulanan semua data: 6 bulan (Jun..Nov 2026)
        $all = $this->service->getDashboardData();
        $this->assertCount(6, $all['monthly_series']);
        $this->assertSame(
            ['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'],
            array_column($all['monthly_series'], 'month_key')
        );

        $novBucket = collect($all['monthly_series'])->firstWhere('month_key', '2026-11');
        $this->assertSame(1, $novBucket['orders_count']);
        $this->assertSame(50_000, $novBucket['total_amount']);
        $this->assertSame(10.0, $novBucket['known_weight_kg']);

        $sepBucket = collect($all['monthly_series'])->firstWhere('month_key', '2026-09');
        $this->assertSame(1, $sepBucket['orders_count']);
        $this->assertSame(80_000, $sepBucket['total_amount']);
    }

    public function test_resolusi_wilayah_dan_hub_fallback_ke_wilayah_penjual_atau_label_belum_tercatat(): void
    {
        $bali = Region::create(['name' => 'Bali', 'code' => '51']);
        $sellerDenganWilayah = User::factory()->create(['region_id' => $bali->id]);
        $sellerTanpaWilayah = User::factory()->create(['region_id' => null]);
        $buyer = User::factory()->create();

        // Pesanan 1: listing_id null, tetapi penjual punya region_id Bali
        $orderBali = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $sellerDenganWilayah->id,
            'total' => 60_000,
        ]);
        OrderItem::factory()->recyclable(3.00)->create([
            'order_id' => $orderBali->id,
            'listing_id' => null,
            'quantity' => 2,
            'subtotal' => 60_000,
        ]);

        // Pesanan 2: listing_id null dan penjual tanpa wilayah
        $orderUnknown = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $sellerTanpaWilayah->id,
            'total' => 25_000,
        ]);
        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $orderUnknown->id,
            'listing_id' => null,
            'quantity' => 1,
            'subtotal' => 25_000,
        ]);

        $data = $this->service->getDashboardData();

        $byRegion = collect($data['by_region'])->keyBy('region_name');
        $this->assertTrue($byRegion->has('Bali'));
        $this->assertSame(1, $byRegion['Bali']['orders_count']);
        $this->assertSame(6.0, $byRegion['Bali']['known_weight_kg']);

        $this->assertTrue($byRegion->has(AdminMonitoringService::UNKNOWN_REGION_LABEL));
        $this->assertSame(1, $byRegion[AdminMonitoringService::UNKNOWN_REGION_LABEL]['orders_count']);
        $this->assertNull($byRegion[AdminMonitoringService::UNKNOWN_REGION_LABEL]['known_weight_kg']);

        $baliHubRow = collect($data['by_hub'])->firstWhere('region_name', 'Bali');
        $this->assertNotNull($baliHubRow);
        $this->assertSame(AdminMonitoringService::UNKNOWN_HUB_LABEL, $baliHubRow['hub_name']);
    }

    public function test_filter_wilayah_provinsi_mencakup_wilayah_anak_kabupaten_kota(): void
    {
        $provinsi = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $kota = Region::create(['name' => 'Kota Bandung', 'code' => '3273', 'parent_id' => $provinsi->id]);

        $hub = Hub::create([
            'name' => 'Hub Kota Bandung',
            'type' => 'BANK_SAMPAH',
            'region_id' => $kota->id,
            'public_address' => 'Jl. Asia Afrika',
            'status' => 'ACTIVE',
        ]);

        $seller = User::factory()->create(['region_id' => $kota->id]);
        $buyer = User::factory()->create();

        $listing = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $kota->id,
            'hub_id' => $hub->id,
            'stock' => 3,
        ]);

        $order = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 70_000,
        ]);
        OrderItem::factory()->recyclable(2.00)->create([
            'order_id' => $order->id,
            'listing_id' => $listing->id,
            'quantity' => 2,
            'subtotal' => 70_000,
        ]);

        $byProvince = $this->service->getDashboardData(['region_id' => $provinsi->id]);

        $this->assertSame(1, $byProvince['kpis']['active_listings_count']);
        $this->assertSame(1, $byProvince['kpis']['active_users_count']);
        $this->assertSame(1, $byProvince['kpis']['total_paid_orders']);
        $this->assertSame(70_000, $byProvince['kpis']['total_amount']);
        $this->assertSame(4.0, $byProvince['kpis']['known_weight_kg']);
    }
}
