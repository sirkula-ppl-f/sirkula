<?php

namespace Tests\Feature\Listing;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CreateListingTest extends TestCase
{
    use RefreshDatabase;

    private User $warga;

    private Region $region;

    private Hub $hub;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $this->warga = User::factory()->create(['region_id' => $this->region->id]);
        $this->hub = $this->buatHub($this->region);
        $this->buatKeanggotaanDisetujui($this->warga, $this->hub);
        $this->category = Category::factory()->forTypes(ListingType::Preloved)->create();
    }

    private function buatHub(Region $region, array $attributes = []): Hub
    {
        return Hub::create(array_merge([
            'name' => 'Hub '.$region->name,
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Contoh No. 1',
            'description' => 'Hub pengelolaan sampah',
            'status' => 'ACTIVE',
        ], $attributes));
    }

    private function buatKeanggotaanDisetujui(User $user, Hub $hub): HubMembership
    {
        return HubMembership::create([
            'hub_id' => $hub->id,
            'user_id' => $user->id,
            'status' => HubMembershipStatus::Approved,
            'requested_at' => now(),
            'reviewed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge([
            'tipe' => 'PRELOVED',
            'judul' => 'Sepeda Lipat Bekas',
            'kategori_id' => $this->category->id,
            'kondisi' => 'Baik',
            'harga' => 850000,
            'stok' => 1,
            'wilayah_id' => $this->region->id,
            'hub_id' => $this->hub->id,
            'deskripsi' => 'Masih mulus, ada lecet kecil di rangka.',
            'action' => 'submit',
            'fotos' => [UploadedFile::fake()->image('foto1.jpg')],
        ], $override);
    }

    public function test_halaman_create_hanya_menampilkan_kategori_aktif_untuk_preloved(): void
    {
        $nonaktif = Category::factory()->inactive()->forTypes(ListingType::Preloved)->create(['name' => 'Kategori Nonaktif']);
        $bukanPreloved = Category::factory()->forTypes(ListingType::Recyclable)->create(['name' => 'Khusus Daur Ulang']);

        $this->actingAs($this->warga)
            ->get(route('listings.create'))
            ->assertOk()
            ->assertSee($this->category->name)
            ->assertDontSee($nonaktif->name)
            ->assertDontSee($bukanPreloved->name.'</option>', false)
            ->assertSee('Material Daur Ulang')
            ->assertSee('Produk Upcycle');
    }

    public function test_warga_dapat_menyimpan_listing_sebagai_draf(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload([
                'action' => 'draft',
                'fotos' => [
                    UploadedFile::fake()->image('a.jpg'),
                    UploadedFile::fake()->image('b.png'),
                ],
            ]))
            ->assertRedirect(route('listings.index'))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        $listing = Listing::firstOrFail();
        $this->assertSame('DRAFT', $listing->review_status);
        $this->assertSame($this->warga->id, $listing->user_id);
        $this->assertSame(850000, (int) $listing->price);
        $this->assertSame('Baik', $listing->item_condition);
        $this->assertCount(2, $listing->images);
        $this->assertTrue((bool) $listing->images->first()->is_primary);

        foreach ($listing->images as $image) {
            $this->assertTrue(Storage::disk('public')->exists($image->path_foto));
        }
    }

    public function test_warga_dapat_mengajukan_listing_untuk_diverifikasi(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['action' => 'submit']))
            ->assertRedirect(route('listings.index'))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('listings', [
            'title' => 'Sepeda Lipat Bekas',
            'review_status' => 'PENDING_REVIEW',
            'hub_id' => $this->hub->id,
            'region_id' => $this->region->id,
        ]);
    }

    public function test_foto_lebih_dari_lima_ditolak(): void
    {
        $fotos = array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg"), range(1, 6));

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['fotos' => $fotos]))
            ->assertSessionHasErrors('fotos');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_foto_lebih_dari_2_mb_ditolak(): void
    {
        $besar = UploadedFile::fake()->image('besar.jpg')->size(3000);

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['fotos' => [$besar]]))
            ->assertSessionHasErrors('fotos.0');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_hub_dari_wilayah_lain_ditolak(): void
    {
        $wilayahLain = Region::create(['name' => 'Garut', 'code' => 'GRT']);
        $hubLain = $this->buatHub($wilayahLain);

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['hub_id' => $hubLain->id]))
            ->assertSessionHasErrors('hub_id');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_hub_nonaktif_ditolak(): void
    {
        $arsip = $this->buatHub($this->region, ['name' => 'Hub Arsip', 'status' => 'ARCHIVED']);

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['hub_id' => $arsip->id]))
            ->assertSessionHasErrors('hub_id');
    }

    public function test_hub_tanpa_keanggotaan_disetujui_tidak_ditampilkan_dan_ditolak(): void
    {
        $hubTanpaKeanggotaan = $this->buatHub($this->region, ['name' => 'Hub Belum Disetujui']);

        $this->actingAs($this->warga)
            ->get(route('listings.create'))
            ->assertOk()
            ->assertSee($this->hub->name)
            ->assertDontSee($hubTanpaKeanggotaan->name);

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['hub_id' => $hubTanpaKeanggotaan->id]))
            ->assertSessionHasErrors('hub_id');
    }

    public function test_kategori_nonaktif_ditolak(): void
    {
        $nonaktif = Category::factory()->inactive()->forTypes(ListingType::Preloved)->create();

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['kategori_id' => $nonaktif->id]))
            ->assertSessionHasErrors('kategori_id');
    }

    public function test_kategori_yang_tidak_berlaku_untuk_preloved_ditolak(): void
    {
        $daurUlang = Category::factory()->forTypes(ListingType::Recyclable)->create();

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['kategori_id' => $daurUlang->id]))
            ->assertSessionHasErrors('kategori_id');
    }

    public function test_kondisi_di_luar_opsi_ditolak(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['kondisi' => 'Rusak berat']))
            ->assertSessionHasErrors('kondisi');
    }

    public function test_harga_desimal_ditolak(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['harga' => '1000.75']))
            ->assertSessionHasErrors('harga');
    }

    public function test_tipe_tidak_dikenal_ditolak(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['tipe' => 'LAINNYA']))
            ->assertSessionHasErrors('tipe');
    }

    public function test_admin_tidak_dapat_membuat_listing(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('listings.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('listings.store'), $this->payload())->assertForbidden();

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_tamu_diarahkan_untuk_login(): void
    {
        $this->get(route('listings.create'))->assertRedirect();
        $this->post(route('listings.store'), $this->payload())->assertRedirect();

        $this->assertDatabaseCount('listings', 0);
    }

    private function kategoriDaurUlang(): Category
    {
        return Category::factory()->forTypes(ListingType::Recyclable)->create();
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payloadDaurUlang(array $override = []): array
    {
        return $this->payload(array_merge([
            'tipe' => 'RECYCLABLE',
            'judul' => 'Botol PET Terpilah (lot 25 kg)',
            'kategori_id' => $this->kategoriDaurUlang()->id,
            'material_id' => Material::factory()->create()->id,
            'berat_per_lot' => '25',
            'harga' => 112500,
            'stok' => 3,
        ], $override));
    }

    public function test_listing_daur_ulang_tersimpan_per_lot_dengan_material_dan_berat(): void
    {
        $material = Material::factory()->create();

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payloadDaurUlang(['material_id' => $material->id, 'berat_per_lot' => '12.5']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('listings.index'));

        $listing = Listing::firstOrFail();
        $this->assertSame('RECYCLABLE', $listing->listing_type);
        $this->assertSame('LOT', $listing->sale_unit);
        $this->assertSame($material->id, (int) $listing->material_id);
        $this->assertSame('12.50', $listing->weight_per_lot_kg);
        $this->assertSame('PENDING_REVIEW', $listing->review_status);
        $this->assertCount(1, $listing->images);
    }

    public function test_listing_daur_ulang_dapat_disimpan_sebagai_draf(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payloadDaurUlang(['action' => 'draft']))
            ->assertSessionHasNoErrors();

        $listing = Listing::firstOrFail();
        $this->assertSame('DRAFT', $listing->review_status);
        $this->assertSame('LOT', $listing->sale_unit);
    }

    public function test_listing_preloved_tetap_per_item_tanpa_material_dan_berat(): void
    {
        $material = Material::factory()->create();

        // Material dan berat yang ikut terkirim untuk Barang Bekas harus diabaikan.
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['material_id' => $material->id, 'berat_per_lot' => '10']))
            ->assertSessionHasNoErrors();

        $listing = Listing::firstOrFail();
        $this->assertSame('ITEM', $listing->sale_unit);
        $this->assertNull($listing->material_id);
        $this->assertNull($listing->weight_per_lot_kg);
    }

    public function test_jenis_material_wajib_untuk_daur_ulang(): void
    {
        foreach ([null, ''] as $kosong) {
            $this->actingAs($this->warga)
                ->post(route('listings.store'), $this->payloadDaurUlang(['material_id' => $kosong]))
                ->assertSessionHasErrors('material_id');
        }

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_berat_per_lot_wajib_untuk_daur_ulang(): void
    {
        foreach ([null, ''] as $kosong) {
            $this->actingAs($this->warga)
                ->post(route('listings.store'), $this->payloadDaurUlang(['berat_per_lot' => $kosong]))
                ->assertSessionHasErrors('berat_per_lot');
        }

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_berat_per_lot_nol_negatif_atau_bukan_angka_ditolak(): void
    {
        foreach (['0', '0.00', '-5', 'dua puluh'] as $berat) {
            $this->actingAs($this->warga)
                ->post(route('listings.store'), $this->payloadDaurUlang(['berat_per_lot' => $berat]))
                ->assertSessionHasErrors('berat_per_lot');
        }

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_berat_per_lot_tiga_desimal_ditolak(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payloadDaurUlang(['berat_per_lot' => '1.234']))
            ->assertSessionHasErrors('berat_per_lot');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_material_nonaktif_ditolak(): void
    {
        $nonaktif = Material::factory()->inactive()->create();

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payloadDaurUlang(['material_id' => $nonaktif->id]))
            ->assertSessionHasErrors('material_id');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_kategori_yang_tidak_berlaku_untuk_daur_ulang_ditolak(): void
    {
        // $this->category hanya berlaku untuk PRELOVED.
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payloadDaurUlang(['kategori_id' => $this->category->id]))
            ->assertSessionHasErrors('kategori_id');

        $this->assertDatabaseCount('listings', 0);
    }

    // PBI-09: Produk Upcycle (UPCYCLE) wajib terhubung ke etalase

    /** Satu akun hanya boleh punya satu etalase, jadi pakai yang sudah ada bila ada. */
    private function etalaseWarga(): Storefront
    {
        return Storefront::query()->where('user_id', $this->warga->id)->first()
            ?? Storefront::factory()->create(['user_id' => $this->warga->id]);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payloadUpcycle(array $override = []): array
    {
        return $this->payload(array_merge([
            'tipe' => 'UPCYCLE',
            'judul' => 'Tas dari Banner Bekas',
            'kategori_id' => Category::factory()->forTypes(ListingType::Upcycle)->create()->id,
            'storefront_id' => $this->etalaseWarga()->id,
            'harga' => 135000,
            'stok' => 10,
        ], $override));
    }

    public function test_listing_upcycle_tersimpan_per_item_dengan_etalase(): void
    {
        $etalase = $this->etalaseWarga();

        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payloadUpcycle(['storefront_id' => $etalase->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('listings.index'));

        $listing = Listing::firstOrFail();
        $this->assertSame('UPCYCLE', $listing->listing_type);
        $this->assertSame('ITEM', $listing->sale_unit);
        $this->assertSame($etalase->id, (int) $listing->storefront_id);
        $this->assertNull($listing->material_id);
        $this->assertNull($listing->weight_per_lot_kg);
        $this->assertSame('PENDING_REVIEW', $listing->review_status);
        $this->assertCount(1, $listing->images);
    }

    public function test_listing_upcycle_dapat_disimpan_sebagai_draf(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payloadUpcycle(['action' => 'draft']))
            ->assertSessionHasNoErrors();

        $this->assertSame('DRAFT', Listing::firstOrFail()->review_status);
    }

    public function test_etalase_wajib_untuk_produk_upcycle(): void
    {
        foreach ([null, ''] as $kosong) {
            $this->actingAs($this->warga)
                ->post(route('listings.store'), $this->payloadUpcycle(['storefront_id' => $kosong]))
                ->assertSessionHasErrors('storefront_id');
        }

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_etalase_milik_orang_lain_atau_tidak_ada_ditolak(): void
    {
        $milikOrang = Storefront::factory()->create();

        foreach ([$milikOrang->id, 99999] as $id) {
            $this->actingAs($this->warga)
                ->post(route('listings.store'), $this->payloadUpcycle(['storefront_id' => $id]))
                ->assertSessionHasErrors('storefront_id');
        }

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_kategori_yang_tidak_berlaku_untuk_upcycle_ditolak(): void
    {
        // $this->category hanya berlaku untuk PRELOVED.
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payloadUpcycle(['kategori_id' => $this->category->id]))
            ->assertSessionHasErrors('kategori_id');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_material_berat_dan_etalase_diabaikan_untuk_tipe_lain(): void
    {
        $material = Material::factory()->create();
        $etalase = $this->etalaseWarga();

        // Barang Bekas yang mengirim etalase, material, dan berat: ketiganya tidak disimpan.
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload([
                'storefront_id' => $etalase->id,
                'material_id' => $material->id,
                'berat_per_lot' => '10',
            ]))
            ->assertSessionHasNoErrors();

        $listing = Listing::firstOrFail();
        $this->assertNull($listing->storefront_id);
        $this->assertNull($listing->material_id);
        $this->assertNull($listing->weight_per_lot_kg);
    }

    public function test_halaman_create_menampilkan_etalase_milik_sendiri(): void
    {
        $etalase = Storefront::factory()->create(['user_id' => $this->warga->id, 'name' => 'Kriya Lembang']);
        Storefront::factory()->create(['name' => 'Toko Orang Lain']);

        $this->actingAs($this->warga)
            ->get(route('listings.create'))
            ->assertOk()
            ->assertSee('id="storefront_id"', false)
            ->assertSee('value="'.$etalase->id.'"', false)
            ->assertSee('Kriya Lembang')
            ->assertDontSee('Toko Orang Lain');
    }

    public function test_halaman_create_menawarkan_pembuatan_etalase_bila_belum_punya(): void
    {
        $this->actingAs($this->warga)
            ->get(route('listings.create'))
            ->assertOk()
            ->assertDontSee('id="storefront_id"', false)
            ->assertSee('Buat etalase dulu')
            ->assertSee(route('storefront.edit'), false);
    }

    public function test_form_buat_listing_menampilkan_informasi_keanggotaan_hub_menunggu_dan_tautan_hub(): void
    {
        $wargaBaru = User::factory()->create();

        HubMembership::create([
            'hub_id' => $this->hub->id,
            'user_id' => $wargaBaru->id,
            'status' => HubMembershipStatus::Pending,
            'requested_at' => now(),
        ]);

        $this->actingAs($wargaBaru)
            ->get(route('listings.create'))
            ->assertOk()
            ->assertViewHas('pendingHubRegionIds', [$this->region->id])
            ->assertViewHas('activeHubRegionIds', [$this->region->id])
            ->assertSee('Pengajuan keanggotaan Hub Anda masih menunggu persetujuan pengelola Hub.')
            ->assertSee(route('hub-memberships.index'), false);
    }

    public function test_pesan_validasi_hub_dan_foto_menggunakan_label_bahasa_indonesia(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload([
                'hub_id' => '',
                'fotos' => [],
            ]))
            ->assertSessionHasErrors([
                'hub_id' => 'Hub komunitas wajib diisi.',
                'fotos' => 'Foto produk wajib diisi.',
            ]);
    }
}
