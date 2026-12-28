<?php

namespace Tests\Browser;

use App\Enums\HubMembershipStatus;
use App\Enums\ListingType;
use App\Models\Category;
use App\Models\Hub;
use App\Models\HubMembership;
use App\Models\Listing;
use App\Models\Material;
use App\Models\Region;
use App\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-09: pengrajin membuat etalase dan menjual produk upcycle.
 */
class UpcycleListingTest extends DuskTestCase
{
    use DatabaseTruncation;

    private function fotoUji(): string
    {
        $foto = base_path('tests/Browser/fixtures/foto.jpg');
        if (! is_dir(dirname($foto))) {
            mkdir(dirname($foto), 0777, true);
        }
        if (! file_exists($foto)) {
            $img = imagecreatetruecolor(200, 200);
            imagejpeg($img, $foto, 80);
        }

        return $foto;
    }

    /**
     * @return array{warga: User, region: Region, hub: Hub, preloved: Category, upcycle: Category}
     */
    private function siapkanData(): array
    {
        $region = Region::create(['name' => 'Bandung Barat', 'code' => 'BDB']);
        $warga = User::factory()->create(['region_id' => $region->id]);
        $hub = Hub::create([
            'name' => 'Hub Lembang',
            'type' => 'RW',
            'region_id' => $region->id,
            'public_address' => 'Jl. Lembang No. 1',
            'description' => 'Hub komunitas pengrajin',
            'status' => 'ACTIVE',
        ]);
        HubMembership::create([
            'hub_id' => $hub->id,
            'user_id' => $warga->id,
            'status' => HubMembershipStatus::Approved,
            'requested_at' => now(),
            'reviewed_at' => now(),
        ]);

        return [
            'warga' => $warga,
            'region' => $region,
            'hub' => $hub,
            'preloved' => Category::factory()->forTypes(ListingType::Preloved)->create(),
<<<<<<< HEAD
            'upcycle' => Category::factory()->forTypes(ListingType::Upcycle)->create(),
=======
            'daurUlang' => Category::factory()->forTypes(ListingType::Recyclable)->create(),
            'material' => Material::factory()->create(['name' => 'Plastik PET']),
>>>>>>> da633bf49ec8e73baab00ee78a8f10087fc0f65e
        ];
    }

    public function test_form_menyesuaikan_field_saat_memilih_produk_upcycle(): void
    {
        $d = $this->siapkanData();
        Storefront::factory()->create(['user_id' => $d['warga']->id, 'name' => 'Kriya Lembang', 'region_id' => $d['region']->id]);

        $this->browse(function (Browser $browser) use ($d) {
            $browser->loginAs($d['warga'])
                ->visit(route('listings.create'))
                ->assertMissing('#storefront_id')
                ->assertSelectHasOption('#kategori_id', (string) $d['preloved']->id)
                ->assertSelectMissingOption('#kategori_id', (string) $d['upcycle']->id)
                ->click('@tipe-UPCYCLE')
                ->waitFor('#storefront_id')
                ->assertSee('Stok (item)')
                ->assertMissing('#material_id')
                ->assertMissing('#berat_per_lot')
                ->assertSelectHasOption('#kategori_id', (string) $d['upcycle']->id)
                ->assertSelectMissingOption('#kategori_id', (string) $d['preloved']->id)
                ->click('@tipe-PRELOVED')
                ->waitUntilMissing('#storefront_id');
        });
    }

    public function test_warga_tanpa_etalase_diajak_membuat_etalase(): void
    {
        $d = $this->siapkanData();

        $this->browse(function (Browser $browser) use ($d) {
            $browser->loginAs($d['warga'])
                ->visit(route('listings.create'))
                ->click('@tipe-UPCYCLE')
                ->waitFor('@tanpa-etalase')
                ->assertSee('Buat etalase dulu')
                ->assertMissing('#storefront_id')
                ->clickLink('Buat etalase dulu')
                ->assertPathIs('/etalase-saya');
        });
    }

    public function test_warga_membuat_etalase_lalu_listing_upcycle(): void
    {
        $d = $this->siapkanData();
        $foto = $this->fotoUji();

        $this->browse(function (Browser $browser) use ($d, $foto) {
            // 1. Buat etalase: alamat terisi otomatis dari nama toko.
            $browser->loginAs($d['warga'])
                ->visit(route('storefront.edit'))
                ->type('#nama', 'Kriya Lembang')
                ->assertInputValue('#slug', 'kriya-lembang')
                ->type('#cerita', 'Pengrajin tas dari banner bekas sejak 2020.')
                ->select('#wilayah_id', (string) $d['region']->id)
                ->press('Buat Etalase')
                ->waitForText('Etalase berhasil dibuat')
                ->assertSee('Etalase Saya');

            // 2. Buat listing upcycle yang terhubung ke etalase tersebut.
            $browser->visit(route('listings.create'))
                ->click('@tipe-UPCYCLE')
                ->waitFor('#storefront_id')
                ->assertSelected('#storefront_id', (string) Storefront::firstOrFail()->id)
                ->type('#judul', 'Tas dari Banner Bekas')
                ->select('#kategori_id', (string) $d['upcycle']->id)
                ->select('#kondisi', 'Baik')
                ->type('#harga_tampil', '135000')
                ->type('#stok', '10')
                ->select('#wilayah_id', (string) $d['region']->id)
                ->waitFor('#hub_id option[value="'.$d['hub']->id.'"]')
                ->select('#hub_id', (string) $d['hub']->id)
                ->type('#deskripsi', 'Tas jinjing buatan pengrajin lokal.')
                ->script("document.getElementById('fotos').classList.remove('hidden')");

            $browser->attach('#fotos', $foto)
                ->press('Ajukan Verifikasi')
                ->waitForText('menunggu verifikasi Hub')
                ->assertSee('Listing berhasil dibuat');
        });

        $this->assertDatabaseHas('storefronts', ['user_id' => $d['warga']->id, 'slug' => 'kriya-lembang']);
        $this->assertDatabaseHas('listings', [
            'title' => 'Tas dari Banner Bekas',
            'listing_type' => 'UPCYCLE',
            'sale_unit' => 'ITEM',
            'storefront_id' => Storefront::firstOrFail()->id,
            'review_status' => 'PENDING_REVIEW',
        ]);
    }

    public function test_alamat_etalase_yang_sudah_dipakai_ditolak(): void
    {
        $d = $this->siapkanData();
        Storefront::factory()->create(['slug' => 'kriya-lembang']);

        $this->browse(function (Browser $browser) use ($d) {
            $browser->loginAs($d['warga'])
                ->visit(route('storefront.edit'))
                ->type('#nama', 'Kriya Lembang')
                ->type('#cerita', 'Pengrajin tas dari banner bekas sejak 2020.')
                ->select('#wilayah_id', (string) $d['region']->id)
                ->press('Buat Etalase')
                ->waitForText('Alamat etalase ini sudah dipakai')
                ->assertInputValue('#nama', 'Kriya Lembang');
        });

        $this->assertDatabaseMissing('storefronts', ['user_id' => $d['warga']->id]);
    }

    public function test_tamu_melihat_hanya_produk_yang_disetujui_di_etalase_publik(): void
    {
        $d = $this->siapkanData();
        $etalase = Storefront::factory()->create([
            'user_id' => $d['warga']->id,
            'slug' => 'kriya-lembang',
            'name' => 'Kriya Lembang',
            'region_id' => $d['region']->id,
        ]);

        $dasar = [
            'user_id' => $d['warga']->id,
            'storefront_id' => $etalase->id,
            'category_id' => $d['upcycle']->id,
            'listing_type' => 'UPCYCLE',
            'hub_id' => $d['hub']->id,
        ];
        $tayang = Listing::factory()->create($dasar + ['title' => 'Tas Tayang']);
        Listing::factory()->create($dasar + ['title' => 'Tas Masih Draf', 'review_status' => 'DRAFT']);

        $this->browse(function (Browser $browser) use ($tayang) {
            $browser->visit(route('storefront.show', 'kriya-lembang'))
                ->assertSee('Kriya Lembang')
                ->assertPresent('@storefront-card-'.$tayang->id)
                ->assertSee('Tas Tayang')
                ->assertDontSee('Tas Masih Draf')
                ->click('@storefront-card-'.$tayang->id)
                ->assertPathIs('/katalog/'.$tayang->id)
                ->assertPresent('@catalog-storefront-link');
        });
    }
}
