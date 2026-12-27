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
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-08: warga menjual material daur ulang per lot (RECYCLABLE).
 */
class RecyclableListingTest extends DuskTestCase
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
     * Warga yang sudah menjadi anggota hub (disetujui), karena listing hanya
     * boleh diajukan ke hub tempat warga berstatus anggota aktif.
     *
     * @return array{warga: User, region: Region, hub: Hub, preloved: Category, daurUlang: Category, material: Material}
     */
    private function siapkanData(): array
    {
        $region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $warga = User::factory()->create(['region_id' => $region->id]);
        $hub = Hub::create([
            'name' => 'Hub Bandung',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Bandung No. 1',
            'description' => 'Hub pengelolaan sampah',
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
            'daurUlang' => Category::factory()->forTypes(ListingType::Recyclable)->create(),
            'material' => Material::factory()->create(['name' => 'Plastik PET']),
        ];
    }

    public function test_form_menyesuaikan_field_saat_pindah_tipe(): void
    {
        $d = $this->siapkanData();

        $this->browse(function (Browser $browser) use ($d) {
            $browser->loginAs($d['warga'])
                ->visit(route('listings.create'))
                // Tipe Barang Bekas (default): field daur ulang tersembunyi.
                ->assertMissing('#material_id')
                ->assertMissing('#berat_per_lot')
                ->assertSee('Stok (item)')
                ->assertSelectHasOption('#kategori_id', (string) $d['preloved']->id)
                ->assertSelectMissingOption('#kategori_id', (string) $d['daurUlang']->id)
                // Pindah ke Material Daur Ulang.
                ->click('@tipe-RECYCLABLE')
                ->waitFor('#material_id')
                ->assertVisible('#berat_per_lot')
                ->assertSee('Harga per lot (Rp)')
                ->assertSee('Stok (lot)')
                ->assertSelectHasOption('#kategori_id', (string) $d['daurUlang']->id)
                ->assertSelectMissingOption('#kategori_id', (string) $d['preloved']->id)
                // Kembali ke Barang Bekas.
                ->click('@tipe-PRELOVED')
                ->waitUntilMissing('#material_id')
                ->assertSee('Stok (item)');
        });
    }

    public function test_warga_dapat_membuat_listing_material_daur_ulang_per_lot(): void
    {
        $d = $this->siapkanData();
        $foto = $this->fotoUji();

        $this->browse(function (Browser $browser) use ($d, $foto) {
            $browser->loginAs($d['warga'])
                ->visit(route('listings.create'))
                ->click('@tipe-RECYCLABLE')
                ->waitFor('#material_id')
                ->type('#judul', 'Botol PET Terpilah (lot 25 kg)')
                ->select('#kategori_id', (string) $d['daurUlang']->id)
                ->select('#material_id', (string) $d['material']->id)
                ->type('#berat_per_lot', '25')
                ->select('#kondisi', 'Baik')
                ->type('#harga_tampil', '112500')
                ->type('#stok', '3')
                ->select('#wilayah_id', (string) $d['region']->id)
                ->waitFor('#hub_id option[value="'.$d['hub']->id.'"]')
                ->select('#hub_id', (string) $d['hub']->id)
                ->type('#deskripsi', 'Botol PET bersih, tutup dan label sudah dilepas.')
                ->script("document.getElementById('fotos').classList.remove('hidden')");

            $browser->attach('#fotos', $foto)
                ->press('Ajukan Verifikasi')
                ->waitForText('menunggu verifikasi Hub')
                ->assertSee('Listing berhasil dibuat');
        });

        $this->assertDatabaseHas('listings', [
            'title' => 'Botol PET Terpilah (lot 25 kg)',
            'listing_type' => 'RECYCLABLE',
            'sale_unit' => 'LOT',
            'material_id' => $d['material']->id,
            'review_status' => 'PENDING_REVIEW',
        ]);
        $this->assertSame('25.00', Listing::first()->weight_per_lot_kg);
    }

    public function test_material_dan_berat_wajib_diisi_dan_errornya_tampil(): void
    {
        $d = $this->siapkanData();
        $foto = $this->fotoUji();

        $this->browse(function (Browser $browser) use ($d, $foto) {
            $browser->loginAs($d['warga'])
                ->visit(route('listings.create'))
                ->click('@tipe-RECYCLABLE')
                ->waitFor('#material_id')
                ->type('#judul', 'Botol PET Terpilah (lot 25 kg)')
                ->select('#kategori_id', (string) $d['daurUlang']->id)
                // Jenis material dan berat sengaja dikosongkan.
                ->select('#kondisi', 'Baik')
                ->type('#harga_tampil', '112500')
                ->type('#stok', '3')
                ->select('#wilayah_id', (string) $d['region']->id)
                ->waitFor('#hub_id option[value="'.$d['hub']->id.'"]')
                ->select('#hub_id', (string) $d['hub']->id)
                ->type('#deskripsi', 'Botol PET bersih.')
                ->script("document.getElementById('fotos').classList.remove('hidden')");

            $browser->attach('#fotos', $foto)
                ->press('Ajukan Verifikasi')
                ->waitForText('Jenis material wajib dipilih')
                ->assertSee('Berat per lot wajib diisi')
                // Form tetap berada di tipe Material Daur Ulang setelah gagal.
                ->assertVisible('#material_id')
                ->assertInputValue('#judul', 'Botol PET Terpilah (lot 25 kg)');
        });

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_pemilik_dapat_mengubah_listing_daur_ulang_dan_tipe_terkunci(): void
    {
        $d = $this->siapkanData();

        $listing = Listing::create([
            'user_id' => $d['warga']->id,
            'listing_type' => 'RECYCLABLE',
            'title' => 'Botol PET Lama',
            'category_id' => $d['daurUlang']->id,
            'item_condition' => 'Baik',
            'price' => 112500,
            'stock' => 3,
            'sale_unit' => 'LOT',
            'material_id' => $d['material']->id,
            'weight_per_lot_kg' => 25,
            'hub_id' => $d['hub']->id,
            'region_id' => $d['region']->id,
            'description' => 'Botol PET bersih.',
            'review_status' => 'DRAFT',
            'publish_status' => 'INACTIVE',
        ]);

        $this->browse(function (Browser $browser) use ($d, $listing) {
            $browser->loginAs($d['warga'])
                ->visit(route('listings.edit', $listing))
                // Tipe terkunci: hanya chip Material Daur Ulang yang ada.
                ->assertPresent('@tipe-RECYCLABLE')
                ->assertMissing('@tipe-PRELOVED')
                ->waitFor('#material_id')
                ->assertSelected('#material_id', (string) $d['material']->id)
                ->assertInputValue('#berat_per_lot', '25')
                ->type('#berat_per_lot', '30')
                ->press('Ajukan Verifikasi')
                ->waitForRoute('listings.index')
                ->assertSee('/ lot (30 kg)');
        });

        $listing->refresh();
        $this->assertSame('30.00', $listing->weight_per_lot_kg);
        $this->assertSame('RECYCLABLE', $listing->listing_type);
    }
}
