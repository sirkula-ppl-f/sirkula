<?php

namespace Tests\Feature\Storefront;

use App\Enums\ListingType;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Region;
use App\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-09 (FR-009): etalase UMKM/pengrajin upcycle.
 */
class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    private User $warga;

    private Region $region;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warga = User::factory()->create();
        $this->region = Region::create(['name' => 'Bandung Barat', 'code' => 'BDB']);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge([
            'nama' => 'Kriya Lembang',
            'slug' => 'kriya-lembang',
            'cerita' => 'Pengrajin tas dari banner bekas sejak 2020.',
            'wilayah_id' => $this->region->id,
        ], $override);
    }

    private function listingUpcycle(Storefront $storefront, array $override = []): Listing
    {
        return Listing::factory()->create(array_merge([
            'user_id' => $storefront->user_id,
            'storefront_id' => $storefront->id,
            'category_id' => Category::factory()->forTypes(ListingType::Upcycle)->create()->id,
            'listing_type' => 'UPCYCLE',
            'title' => 'Tas dari Banner Bekas',
        ], $override));
    }

    public function test_warga_dapat_membuat_etalase(): void
    {
        $this->actingAs($this->warga)
            ->post(route('storefront.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('storefront.edit'));

        $this->assertDatabaseHas('storefronts', [
            'user_id' => $this->warga->id,
            'name' => 'Kriya Lembang',
            'slug' => 'kriya-lembang',
            'region_id' => $this->region->id,
        ]);
    }

    public function test_halaman_kelola_menampilkan_form_buat_lalu_form_ubah(): void
    {
        $this->actingAs($this->warga)
            ->get(route('storefront.edit'))
            ->assertOk()
            ->assertSee('Buat Etalase');

        Storefront::factory()->create(['user_id' => $this->warga->id, 'name' => 'Toko Lama', 'slug' => 'toko-lama']);
        // Objek user yang sama dipakai ulang antar-request di dalam satu test.
        $this->warga->unsetRelation('storefront');

        $this->get(route('storefront.edit'))
            ->assertOk()
            ->assertSee('Etalase Saya')
            ->assertSee('Toko Lama');
    }

    public function test_satu_akun_hanya_boleh_punya_satu_etalase(): void
    {
        Storefront::factory()->create(['user_id' => $this->warga->id, 'slug' => 'toko-pertama']);

        $this->actingAs($this->warga)
            ->post(route('storefront.store'), $this->payload(['slug' => 'toko-kedua']))
            ->assertRedirect(route('storefront.edit'))
            ->assertSessionHas('error');

        $this->assertSame(1, Storefront::where('user_id', $this->warga->id)->count());
    }

    public function test_alamat_etalase_harus_unik(): void
    {
        Storefront::factory()->create(['slug' => 'kriya-lembang']);

        $this->actingAs($this->warga)
            ->post(route('storefront.store'), $this->payload())
            ->assertSessionHasErrors('slug');

        $this->assertDatabaseCount('storefronts', 1);
    }

    public function test_alamat_etalase_hanya_huruf_kecil_angka_dan_tanda_hubung(): void
    {
        foreach (['Kriya Lembang', 'kriya_lembang', 'kriya--lembang', '-kriya', 'ab', 'kriya/lembang'] as $slug) {
            $this->actingAs($this->warga)
                ->post(route('storefront.store'), $this->payload(['slug' => $slug]))
                ->assertSessionHasErrors('slug');
        }

        $this->assertDatabaseCount('storefronts', 0);
    }

    public function test_alamat_huruf_besar_dinormalkan_menjadi_huruf_kecil(): void
    {
        $this->actingAs($this->warga)
            ->post(route('storefront.store'), $this->payload(['slug' => 'Kriya-Lembang']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('storefronts', ['slug' => 'kriya-lembang']);
    }

    public function test_semua_field_wajib_diisi(): void
    {
        foreach (['nama', 'slug', 'cerita', 'wilayah_id'] as $field) {
            $this->actingAs($this->warga)
                ->post(route('storefront.store'), $this->payload([$field => '']))
                ->assertSessionHasErrors($field);
        }

        $this->assertDatabaseCount('storefronts', 0);
    }

    public function test_wilayah_harus_ada(): void
    {
        $this->actingAs($this->warga)
            ->post(route('storefront.store'), $this->payload(['wilayah_id' => 99999]))
            ->assertSessionHasErrors('wilayah_id');
    }

    public function test_pemilik_dapat_mengubah_etalase_dengan_alamat_sendiri(): void
    {
        $storefront = Storefront::factory()->create(['user_id' => $this->warga->id, 'slug' => 'kriya-lembang']);

        // Slug milik sendiri tidak dianggap duplikat.
        $this->actingAs($this->warga)
            ->put(route('storefront.update'), $this->payload(['nama' => 'Kriya Lembang Baru']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('storefront.edit'));

        $this->assertSame('Kriya Lembang Baru', $storefront->refresh()->name);
    }

    public function test_ubah_etalase_tidak_boleh_memakai_alamat_etalase_lain(): void
    {
        Storefront::factory()->create(['slug' => 'toko-orang-lain']);
        Storefront::factory()->create(['user_id' => $this->warga->id, 'slug' => 'toko-saya']);

        $this->actingAs($this->warga)
            ->put(route('storefront.update'), $this->payload(['slug' => 'toko-orang-lain']))
            ->assertSessionHasErrors('slug');
    }

    public function test_ubah_tanpa_etalase_ditolak(): void
    {
        $this->actingAs($this->warga)
            ->put(route('storefront.update'), $this->payload())
            ->assertNotFound();
    }

    public function test_warga_hanya_mengubah_etalase_miliknya_sendiri(): void
    {
        $milikOrang = Storefront::factory()->create(['slug' => 'toko-orang', 'name' => 'Toko Orang']);
        $milikSaya = Storefront::factory()->create(['user_id' => $this->warga->id, 'slug' => 'toko-saya']);

        $this->actingAs($this->warga)
            ->put(route('storefront.update'), $this->payload(['nama' => 'Diubah', 'slug' => 'toko-saya']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Diubah', $milikSaya->refresh()->name);
        $this->assertSame('Toko Orang', $milikOrang->refresh()->name);
    }

    public function test_tamu_diarahkan_login_dan_admin_tidak_boleh_mengelola_etalase(): void
    {
        $this->get(route('storefront.edit'))->assertRedirect(route('login'));
        $this->post(route('storefront.store'), $this->payload())->assertRedirect(route('login'));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('storefront.edit'))
            ->assertForbidden();
    }

    public function test_halaman_publik_hanya_menampilkan_produk_upcycle_yang_disetujui(): void
    {
        $storefront = Storefront::factory()->create(['slug' => 'kriya-lembang', 'name' => 'Kriya Lembang']);

        $tayang = $this->listingUpcycle($storefront, ['title' => 'Tas Tayang']);
        $this->listingUpcycle($storefront, ['title' => 'Tas Draf', 'review_status' => 'DRAFT']);
        $this->listingUpcycle($storefront, ['title' => 'Tas Menunggu', 'review_status' => 'PENDING_REVIEW']);
        $this->listingUpcycle($storefront, ['title' => 'Tas Habis', 'stock' => 0]);
        $this->listingUpcycle($storefront, ['title' => 'Tas Diarsip', 'publish_status' => 'ARCHIVED']);
        $this->listingUpcycle($storefront, ['title' => 'Tas Disembunyikan Admin'])->update(['moderation_status' => 'HIDDEN']);

        // Produk non-upcycle di etalase yang sama (data tidak lazim) tidak boleh tampil.
        $this->listingUpcycle($storefront, ['title' => 'Barang Bekas Nyasar', 'listing_type' => 'PRELOVED']);

        // Produk upcycle milik etalase lain tidak boleh tampil.
        $this->listingUpcycle(Storefront::factory()->create(), ['title' => 'Tas Toko Lain']);

        $this->get(route('storefront.show', 'kriya-lembang'))
            ->assertOk()
            ->assertSee('<title>Kriya Lembang · Sirkula</title>', false)
            ->assertSee('Kriya Lembang')
            ->assertSee('Tas Tayang')
            ->assertSee(route('catalog.show', $tayang->id), false)
            ->assertDontSee('Tas Draf')
            ->assertDontSee('Tas Menunggu')
            ->assertDontSee('Tas Habis')
            ->assertDontSee('Tas Diarsip')
            ->assertDontSee('Tas Disembunyikan Admin')
            ->assertDontSee('Barang Bekas Nyasar')
            ->assertDontSee('Tas Toko Lain');
    }

    public function test_halaman_publik_dapat_dibuka_tamu_dan_tidak_menampilkan_data_pribadi(): void
    {
        $pemilik = User::factory()->create(['name' => 'Bu Rina', 'email' => 'rahasia@example.test']);
        Storefront::factory()->create(['user_id' => $pemilik->id, 'slug' => 'kriya-rina', 'region_id' => $this->region->id]);

        $this->get(route('storefront.show', 'kriya-rina'))
            ->assertOk()
            ->assertSee('Bu Rina')
            ->assertSee('Bandung Barat')
            ->assertSee('Belum ada produk yang tayang')
            ->assertDontSee('rahasia@example.test');
    }

    public function test_etalase_tidak_ditemukan_atau_pemilik_ditangguhkan_menghasilkan_404(): void
    {
        $this->get(route('storefront.show', 'tidak-ada'))->assertNotFound();

        $ditangguhkan = User::factory()->suspended()->create();
        Storefront::factory()->create(['user_id' => $ditangguhkan->id, 'slug' => 'toko-ditangguhkan']);

        $this->get(route('storefront.show', 'toko-ditangguhkan'))->assertNotFound();
    }

    public function test_detail_katalog_produk_upcycle_menautkan_ke_etalase(): void
    {
        $storefront = Storefront::factory()->create(['slug' => 'kriya-lembang', 'name' => 'Kriya Lembang']);
        $listing = $this->listingUpcycle($storefront);

        $this->get(route('catalog.show', $listing->id))
            ->assertOk()
            ->assertSee(route('storefront.show', 'kriya-lembang'), false);
    }
}
