<?php

namespace Tests\Browser;

use App\Enums\ListingType;
use App\Models\Hub;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Region;
use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Pengujian browser Laravel Dusk untuk Dashboard Monitoring Admin & Ekspor CSV (PBI-21 / FR-022).
 */
class AdminMonitoringBrowserTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_tamu_diarahkan_ke_login_dan_warga_ditolak_mengakses_dashboard_admin(): void
    {
        $warga = User::factory()->create();

        $this->browse(function (Browser $browser) use ($warga) {
            $browser->logout()
                ->visit('/admin')
                ->waitForLocation('/login')
                ->assertPathIs('/login');

            $browser->loginAs($warga)
                ->visit('/admin')
                ->assertSee('403');
        });
    }

    public function test_admin_melihat_ringkasan_grafik_rincian_tipe_dan_tabel_wilayah_hub_tanpa_hitung_ganda(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Sirkula']);
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $hub = Hub::create([
            'name' => 'Bank Sampah RW 05 Dago',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Ir. H. Juanda No. 5',
            'status' => 'ACTIVE',
        ]);

        $seller = User::factory()->create(['region_id' => $region->id]);
        $buyer = User::factory()->create();

        $activeListing = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
            'listing_type' => ListingType::Recyclable->value,
            'stock' => 5,
        ]);

        // Satu pesanan lunas berisi 2 item (1 dengan berat 10 kg, 1 tanpa berat)
        $paidOrder = Order::factory()->paid(now()->subHour())->create([
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'order_number' => 'ORD-MON-001',
            'total' => 85_000,
        ]);

        OrderItem::factory()->recyclable(5.00)->create([
            'order_id' => $paidOrder->id,
            'listing_id' => $activeListing->id,
            'quantity' => 2,
            'unit_price' => 25_000,
            'subtotal' => 50_000,
        ]);

        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $paidOrder->id,
            'listing_id' => $activeListing->id,
            'quantity' => 1,
            'unit_price' => 35_000,
            'subtotal' => 35_000,
        ]);

        // Pesanan PAYMENT_REVIEW (wajib diabaikan dari perhitungan transaksi lunas)
        $reviewOrder = Order::factory()->paymentReview()->create([
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'order_number' => 'ORD-MON-REVIEW',
            'total' => 400_000,
        ]);
        OrderItem::factory()->upcycle(3.00)->create([
            'order_id' => $reviewOrder->id,
            'listing_id' => $activeListing->id,
            'subtotal' => 400_000,
        ]);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->resize(1280, 900)
                ->loginAs($admin)
                ->visit('/admin')
                ->waitFor('@monitoring-estimate-disclaimer')
                ->assertSeeIn('@monitoring-kpi-active-listings', '1')
                ->assertSeeIn('@monitoring-kpi-active-users', '3')
                ->assertSeeIn('@monitoring-kpi-paid-orders', '1')
                ->assertSeeIn('@monitoring-kpi-total-amount', 'Rp 85.000')
                ->assertSeeIn('@monitoring-kpi-known-weight', '10 kg')
                ->assertSeeIn('@monitoring-kpi-weight-missing', '1 item tanpa data berat')
                ->assertPresent('@monitoring-monthly-chart')
                ->assertSeeIn('@monitoring-type-RECYCLABLE', 'Material Daur Ulang')
                ->assertSeeIn('@monitoring-type-PRELOVED', 'Tidak diketahui')
                ->assertSeeIn('@monitoring-region-hub-table', 'Jawa Barat')
                ->assertSeeIn('@monitoring-region-hub-table', 'Bank Sampah RW 05 Dago')
                ->assertSeeIn('@monitoring-region-hub-table', 'Rp 85.000')
                ->assertVisible('@monitoring-export-csv')
                ->assertDontSee('Rp 400.000');
        });
    }

    public function test_admin_memfilter_wilayah_dan_mereset_filter_serta_tautan_csv_mengikuti_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $jabar = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $jatim = Region::create(['name' => 'Jawa Timur', 'code' => '35']);

        $hubBandung = Hub::create([
            'name' => 'Hub Bandung',
            'type' => 'BANK_SAMPAH',
            'region_id' => $jabar->id,
            'public_address' => 'Bandung',
            'status' => 'ACTIVE',
        ]);
        $hubSurabaya = Hub::create([
            'name' => 'Hub Surabaya',
            'type' => 'KOMUNITAS',
            'region_id' => $jatim->id,
            'public_address' => 'Surabaya',
            'status' => 'ACTIVE',
        ]);

        $sellerJabar = User::factory()->create(['region_id' => $jabar->id]);
        $sellerJatim = User::factory()->create(['region_id' => $jatim->id]);
        $buyer = User::factory()->create();

        $listingBandung = Listing::factory()->create([
            'user_id' => $sellerJabar->id,
            'region_id' => $jabar->id,
            'hub_id' => $hubBandung->id,
        ]);
        $listingSurabaya = Listing::factory()->create([
            'user_id' => $sellerJatim->id,
            'region_id' => $jatim->id,
            'hub_id' => $hubSurabaya->id,
        ]);

        $orderJabar = Order::factory()->paid(now()->subHours(2))->create([
            'seller_id' => $sellerJabar->id,
            'buyer_id' => $buyer->id,
            'total' => 45_000,
        ]);
        OrderItem::factory()->recyclable(3.00)->create([
            'order_id' => $orderJabar->id,
            'listing_id' => $listingBandung->id,
            'quantity' => 1,
            'subtotal' => 45_000,
        ]);

        $orderJatim = Order::factory()->paid(now()->subHour())->create([
            'seller_id' => $sellerJatim->id,
            'buyer_id' => $buyer->id,
            'total' => 90_000,
        ]);
        OrderItem::factory()->upcycle(1.00)->create([
            'order_id' => $orderJatim->id,
            'listing_id' => $listingSurabaya->id,
            'quantity' => 1,
            'subtotal' => 90_000,
        ]);

        $this->browse(function (Browser $browser) use ($admin, $jabar) {
            $browser->resize(1280, 900)
                ->loginAs($admin)
                ->visit('/admin')
                ->waitFor('@monitoring-kpi-paid-orders')
                ->assertSeeIn('@monitoring-kpi-paid-orders', '2')
                ->select('@monitoring-filter-region', (string) $jabar->id)
                ->click('@monitoring-filter-apply')
                ->waitFor('@monitoring-filter-reset')
                ->assertSeeIn('@monitoring-kpi-paid-orders', '1')
                ->assertSeeIn('@monitoring-kpi-total-amount', 'Rp 45.000')
                ->assertSeeIn('@monitoring-region-hub-table', 'Hub Bandung')
                ->assertDontSeeIn('@monitoring-region-hub-table', 'Hub Surabaya')
                ->assertAttributeContains('@monitoring-export-csv', 'href', 'region_id='.$jabar->id)
                ->click('@monitoring-filter-reset')
                ->waitForLocation('/admin')
                ->assertSeeIn('@monitoring-kpi-paid-orders', '2');
        });
    }

    public function test_filter_hub_membatasi_subtotal_satu_pesanan_lintas_hub_dan_tautan_ekspor(): void
    {
        $admin = User::factory()->admin()->create();
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $seller = User::factory()->create(['region_id' => $region->id]);
        $order = Order::factory()->paid()->create(['seller_id' => $seller->id, 'total' => 90_000]);

        $hubs = [];
        foreach (['Hub Dago' => 60_000, 'Hub Cibiru' => 30_000] as $name => $amount) {
            $hub = Hub::create([
                'name' => $name,
                'type' => 'BANK_SAMPAH',
                'region_id' => $region->id,
                'public_address' => $name,
                'status' => 'ACTIVE',
            ]);
            $hubs[$name] = $hub->id;
            $listing = Listing::factory()->create([
                'user_id' => $seller->id,
                'region_id' => $region->id,
                'hub_id' => $hub->id,
                'listing_type' => ListingType::Preloved->value,
            ]);
            OrderItem::factory()->preloved(2.00)->create([
                'order_id' => $order->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
                'unit_price' => $amount,
                'subtotal' => $amount,
            ]);
        }

        $this->browse(function (Browser $browser) use ($admin, $hubs) {
            $browser->resize(1280, 900)
                ->loginAs($admin)
                ->visit('/admin')
                ->waitFor('@monitoring-region-hub-table')
                ->assertSeeIn('@monitoring-kpi-paid-orders', '1')
                ->assertSeeIn('@monitoring-region-table', 'Rp 90.000')
                ->assertSeeIn('@monitoring-region-hub-table', 'Hub Dago')
                ->assertSeeIn('@monitoring-region-hub-table', 'Hub Cibiru')
                ->assertSeeIn('@monitoring-kpi-known-weight', '4 kg')
                ->select('@monitoring-filter-hub', (string) $hubs['Hub Cibiru'])
                ->click('@monitoring-filter-apply')
                ->waitFor('@monitoring-filter-reset')
                ->assertSelected('@monitoring-filter-hub', (string) $hubs['Hub Cibiru'])
                ->assertSeeIn('@monitoring-kpi-paid-orders', '1')
                ->assertSeeIn('@monitoring-kpi-total-amount', 'Rp 30.000')
                ->assertSeeIn('@monitoring-kpi-known-weight', '2 kg')
                ->assertSeeIn('@monitoring-region-table', 'Rp 30.000')
                ->assertSeeIn('@monitoring-region-hub-table', 'Hub Cibiru')
                ->assertDontSeeIn('@monitoring-region-hub-table', 'Hub Dago')
                ->assertAttributeContains('@monitoring-export-csv', 'href', 'hub_id='.$hubs['Hub Cibiru']);
        });
    }

    public function test_tampilan_dashboard_monitoring_responsif_360px_tanpa_horizontal_overflow(): void
    {
        $admin = User::factory()->admin()->create();
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $hub = Hub::create([
            'name' => 'Bank Sampah RW 05 Dago',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Bandung',
            'status' => 'ACTIVE',
        ]);

        $seller = User::factory()->create(['region_id' => $region->id]);
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
        ]);

        $order = Order::factory()->paid(now())->create([
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'total' => 60_000,
        ]);
        OrderItem::factory()->recyclable(2.50)->create([
            'order_id' => $order->id,
            'listing_id' => $listing->id,
            'quantity' => 2,
            'subtotal' => 60_000,
        ]);

        $this->browse(function (Browser $browser) use ($admin) {
            $devTools = new ChromeDevToolsDriver($browser->driver);
            $devTools->execute('Emulation.setDeviceMetricsOverride', [
                'width' => 360,
                'height' => 800,
                'deviceScaleFactor' => 1,
                'mobile' => true,
            ]);

            try {
                $browser->loginAs($admin)
                    ->visit('/admin')
                    ->waitFor('@monitoring-region-hub-table')
                    ->assertVisible('@monitoring-export-csv')
                    ->assertVisible('@nav-toggle');

                [$scrollWidth, $innerWidth] = $browser->script(
                    'return [document.documentElement.scrollWidth, window.innerWidth];'
                )[0];

                $this->assertLessThanOrEqual(360, $innerWidth, 'Viewport tes harus selebar 360px.');
                $this->assertLessThanOrEqual(
                    $innerWidth,
                    $scrollWidth,
                    "Halaman dashboard monitoring mengalami horizontal overflow pada lebar 360px ({$scrollWidth}px > {$innerWidth}px)."
                );
            } finally {
                $devTools->execute('Emulation.clearDeviceMetricsOverride');
            }
        });
    }
}
