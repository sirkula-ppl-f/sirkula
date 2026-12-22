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

class ListingCreateTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_warga_dapat_membuat_listing_dan_mengajukannya(): void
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
        $category = Category::factory()->forTypes(ListingType::Preloved)->create();

        $foto = base_path('tests/Browser/fixtures/foto.jpg');
        if (! is_dir(dirname($foto))) {
            mkdir(dirname($foto), 0777, true);
        }
        if (! file_exists($foto)) {
            $img = imagecreatetruecolor(200, 200);
            imagejpeg($img, $foto, 80);
        }

        $this->browse(function (Browser $browser) use ($warga, $region, $hub, $category, $foto) {
            $browser->loginAs($warga)
                ->visit(route('listings.create'))
                ->type('#judul', 'Sepeda Lipat Bekas')
                ->select('#kategori_id', (string) $category->id)
                ->select('#kondisi', 'Baik')
                ->type('#harga_tampil', '850000')
                ->type('#stok', '1')
                ->select('#wilayah_id', (string) $region->id)
                ->waitFor('#hub_id option[value="'.$hub->id.'"]')
                ->select('#hub_id', (string) $hub->id)
                ->type('#deskripsi', 'Masih mulus, ada lecet kecil di rangka.')
                ->script("document.getElementById('fotos').classList.remove('hidden')");

            $browser->attach('#fotos', $foto)
                ->press('Ajukan Verifikasi')
                ->waitForText('menunggu verifikasi Hub')
                ->assertSee('Listing berhasil dibuat');
        });

        $this->assertDatabaseHas('listings', [
            'title' => 'Sepeda Lipat Bekas',
            'review_status' => 'PENDING_REVIEW',
        ]);
        $this->assertSame(1, Listing::first()->images()->count());
    }

    public function test_warga_dapat_membuat_listing_material_daur_ulang_per_lot(): void
    {
        $warga = User::factory()->create();
        $region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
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
        $category = Category::factory()->forTypes(ListingType::Recyclable)->create();
        $material = Material::factory()->create(['name' => 'Plastik PET']);

        $foto = base_path('tests/Browser/fixtures/foto.jpg');
        if (! is_dir(dirname($foto))) {
            mkdir(dirname($foto), 0777, true);
        }
        if (! file_exists($foto)) {
            $img = imagecreatetruecolor(200, 200);
            imagejpeg($img, $foto, 80);
        }

        $this->browse(function (Browser $browser) use ($warga, $region, $hub, $category, $material, $foto) {
            $browser->loginAs($warga)
                ->visit(route('listings.create'))
                ->assertMissing('#material_id')          // belum tampil di tipe Barang Bekas
                ->click('@tipe-RECYCLABLE')
                ->waitFor('#material_id')                // tampil setelah pilih Material Daur Ulang
                ->assertSee('Harga per lot (Rp)')
                ->assertSee('Stok (lot)')
                ->type('#judul', 'Botol PET Terpilah (lot 25 kg)')
                ->select('#kategori_id', (string) $category->id)
                ->select('#material_id', (string) $material->id)
                ->type('#berat_per_lot', '25')
                ->select('#kondisi', 'Baik')
                ->type('#harga_tampil', '112500')
                ->type('#stok', '3')
                ->select('#wilayah_id', (string) $region->id)
                ->waitFor('#hub_id option[value="'.$hub->id.'"]')
                ->select('#hub_id', (string) $hub->id)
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
            'material_id' => $material->id,
            'review_status' => 'PENDING_REVIEW',
        ]);
        $this->assertSame('25.00', Listing::first()->weight_per_lot_kg);
    }
}
