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

class AdminMonitoringDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_warga_dan_admin_ditangguhkan_ditolak_mengakses_dashboard_monitoring(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));

        $warga = User::factory()->create();
        $this->actingAs($warga)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $suspendedAdmin = User::factory()->admin()->suspended()->create();
        $this->actingAs($suspendedAdmin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_melihat_kpi_monitoring_grafik_rincian_tipe_dan_tabel_wilayah_hub(): void
    {
        $nowWib = CarbonImmutable::create(2026, 11, 25, 14, 0, 0, AdminMonitoringService::TIMEZONE);
        $this->travelTo($nowWib);

        $admin = User::factory()->admin()->create(['name' => 'Admin Utama']);
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $hub = Hub::create([
            'name' => 'Bank Sampah RW 05 Dago',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Ir. H. Juanda',
            'status' => 'ACTIVE',
        ]);

        $seller = User::factory()->create(['region_id' => $region->id]);
        $buyer = User::factory()->create();
        User::factory()->suspended()->create();

        $activeListing = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
            'listing_type' => ListingType::Recyclable->value,
            'stock' => 4,
        ]);
        Listing::factory()->dinonaktifkanAdmin()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
        ]);

        // 1 pesanan PAID berisi 2 item
        $paidOrder = Order::factory()->paid($nowWib->utc())->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 135_000,
        ]);
        OrderItem::factory()->recyclable(5.00)->create([
            'order_id' => $paidOrder->id,
            'listing_id' => $activeListing->id,
            'quantity' => 2,
            'subtotal' => 100_000,
        ]);
        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $paidOrder->id,
            'listing_id' => $activeListing->id,
            'quantity' => 1,
            'subtotal' => 35_000,
        ]);

        // Pesanan belum lunas (tidak boleh ikut terhitung)
        $pendingOrder = Order::factory()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 999_000,
        ]);
        OrderItem::factory()->upcycle(2.00)->create([
            'order_id' => $pendingOrder->id,
            'listing_id' => $activeListing->id,
            'subtotal' => 999_000,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Monitoring')
            ->assertSee('Angka transaksi & berat material bersifat estimasi')
            ->assertSee('1 dinonaktifkan admin')
            ->assertSee('1 akun ditangguhkan')
            ->assertSee('Rp 135.000')
            ->assertSee('10 kg')
            ->assertSee('1 item tanpa data berat')
            ->assertSee('Nov 2026')
            ->assertSee('Barang Bekas')
            ->assertSee('Material Daur Ulang')
            ->assertSee('Produk Upcycle')
            ->assertSee('Jawa Barat')
            ->assertSee('Bank Sampah RW 05 Dago')
            ->assertDontSee('Rp 999.000');
    }

    public function test_berat_tidak_diketahui_ditampilkan_belum_terdata_bukan_nol_kg(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->paid()->create(['total' => 45_000]);
        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $order->id,
            'quantity' => 1,
            'subtotal' => 45_000,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Belum terdata')
            ->assertSee('Tidak diketahui')
            ->assertSee('1 item tanpa data berat');

        // Tidak ada nilai berat berupa angka "0 kg" di dalam elemen nilai metrik <dd>
        $this->assertDoesNotMatchRegularExpression('/\b0(,0+)? kg\s*<\/dd>/', $response->getContent());
    }

    public function test_filter_periode_wilayah_dan_hub_diteruskan_ke_tautan_ekspor_csv(): void
    {
        $admin = User::factory()->admin()->create();
        $region = Region::create(['name' => 'DI Yogyakarta', 'code' => '34']);
        $hub = Hub::create([
            'name' => 'Komunitas Sirkular Sleman',
            'type' => 'KOMUNITAS',
            'region_id' => $region->id,
            'public_address' => 'Sleman',
            'status' => 'ACTIVE',
        ]);

        $expectedExportUrl = route('admin.monitoring.export', [
            'periode' => AdminMonitoringService::PERIOD_THIS_MONTH,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', [
                'periode' => AdminMonitoringService::PERIOD_THIS_MONTH,
                'region_id' => $region->id,
                'hub_id' => $hub->id,
            ]))
            ->assertOk()
            ->assertSee('Reset')
            ->assertSee('href="'.e($expectedExportUrl).'"', false);
    }

    public function test_filter_tidak_valid_atau_array_kembali_ke_default_tanpa_error(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard', [
                'periode' => ['tidak_valid'],
                'region_id' => ['bukan_angka'],
                'hub_id' => '999999',
            ]))
            ->assertOk()
            ->assertDontSee('dusk="monitoring-filter-reset"', false);
    }

    public function test_nama_wilayah_dan_hub_diescape_untuk_mencegah_xss(): void
    {
        $admin = User::factory()->admin()->create();
        $region = Region::create([
            'name' => 'Wilayah <script>alert("xss-region")</script>',
            'code' => '99',
        ]);
        $hub = Hub::create([
            'name' => 'Hub <img src=x onerror=alert(1)>',
            'type' => 'KOMUNITAS',
            'region_id' => $region->id,
            'public_address' => 'Jl. Uji',
            'status' => 'ACTIVE',
        ]);

        $seller = User::factory()->create(['region_id' => $region->id]);
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create([
            'user_id' => $seller->id,
            'region_id' => $region->id,
            'hub_id' => $hub->id,
        ]);
        $order = Order::factory()->paid()->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 25_000,
        ]);
        OrderItem::factory()->preloved(1.00)->create([
            'order_id' => $order->id,
            'listing_id' => $listing->id,
            'subtotal' => 25_000,
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('<script>alert("xss-region")</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss-region&quot;)&lt;/script&gt;', $html);
    }

    public function test_hub_diarsipkan_ditandai_pada_filter_dashboard_monitoring(): void
    {
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);

        $activeHub = Hub::create([
            'name' => 'Bank Daur Ulang Telkom',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Telekomunikasi No. 1',
            'status' => 'ACTIVE',
        ]);

        $archivedHub = Hub::create([
            'name' => 'Bank Daur Ulang Telkom',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Telekomunikasi No. 2',
            'status' => 'ARCHIVED',
        ]);

        $options = app(AdminMonitoringService::class)->hubOptions();

        $this->assertSame('Bank Daur Ulang Telkom', $options[$activeHub->id]);
        $this->assertSame('Bank Daur Ulang Telkom (diarsipkan)', $options[$archivedHub->id]);
    }
}
