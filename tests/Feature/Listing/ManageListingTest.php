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
use Tests\TestCase;

class ManageListingTest extends TestCase
{
    use RefreshDatabase;

    private User $pemilik;

    private Region $region;

    private Hub $hub;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pemilik = User::factory()->create();
        $this->region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $this->hub = Hub::create([
            'name' => 'Hub Bandung',
            'type' => 'BANK_SAMPAH',
            'region_id' => $this->region->id,
            'public_address' => 'Jl. Contoh No. 1',
            'description' => 'Hub contoh',
            'status' => 'ACTIVE',
        ]);
        $this->category = Category::factory()->forTypes(ListingType::Preloved)->create();

        // PBI-02: membuat/mengubah listing mensyaratkan keanggotaan Hub APPROVED.
        HubMembership::create([
            'hub_id' => $this->hub->id,
            'user_id' => $this->pemilik->id,
            'status' => HubMembershipStatus::Approved,
            'requested_at' => now(),
            'reviewed_at' => now(),
        ]);
    }

    private function buatListing(string $review = 'DRAFT', string $publish = 'INACTIVE'): Listing
    {
        return Listing::create([
            'user_id' => $this->pemilik->id,
            'listing_type' => 'PRELOVED',
            'title' => 'Sepeda Lama',
            'category_id' => $this->category->id,
            'item_condition' => 'Baik',
            'price' => 100000,
            'stock' => 1,
            'hub_id' => $this->hub->id,
            'region_id' => $this->region->id,
            'description' => 'Masih bisa dipakai.',
            'review_status' => $review,
            'publish_status' => $publish,
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(string $action = 'draft'): array
    {
        return [
            'tipe' => 'PRELOVED',
            'judul' => 'Sepeda Baru Diubah',
            'kategori_id' => $this->category->id,
            'kondisi' => 'Baik',
            'harga' => 150000,
            'stok' => 2,
            'wilayah_id' => $this->region->id,
            'hub_id' => $this->hub->id,
            'deskripsi' => 'Deskripsi baru.',
            'action' => $action,
        ];
    }

    public function test_pemilik_dapat_membuka_halaman_edit(): void
    {
        $listing = $this->buatListing();

        $this->actingAs($this->pemilik)
            ->get(route('listings.edit', $listing))
            ->assertOk()
            ->assertSee('Sepeda Lama');
    }

    public function test_bukan_pemilik_ditolak_pada_semua_aksi(): void
    {
        $listing = $this->buatListing();
        $this->actingAs(User::factory()->create());

        $this->get(route('listings.edit', $listing))->assertForbidden();
        $this->put(route('listings.update', $listing), $this->payload())->assertForbidden();
        $this->patch(route('listings.submit', $listing))->assertForbidden();
        $this->patch(route('listings.archive', $listing))->assertForbidden();

        $listing->refresh();
        $this->assertSame('Sepeda Lama', $listing->title);
        $this->assertSame('DRAFT', $listing->review_status);
        $this->assertSame('INACTIVE', $listing->publish_status);
    }

    public function test_pemilik_dapat_mengubah_draf_tanpa_foto_baru(): void
    {
        $listing = $this->buatListing();

        $this->actingAs($this->pemilik)
            ->put(route('listings.update', $listing), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('listings.index'));

        $listing->refresh();
        $this->assertSame('Sepeda Baru Diubah', $listing->title);
        $this->assertSame('DRAFT', $listing->review_status);
    }

    public function test_listing_ditolak_dan_tayang_kembali_menunggu_verifikasi_setelah_diajukan(): void
    {
        $this->actingAs($this->pemilik);

        foreach ([['REJECTED', 'INACTIVE'], ['APPROVED', 'ACTIVE']] as [$review, $publish]) {
            $listing = $this->buatListing($review, $publish);

            $this->put(route('listings.update', $listing), $this->payload('submit'))
                ->assertSessionHasNoErrors();

            $this->assertSame('PENDING_REVIEW', $listing->refresh()->review_status);
        }
    }

    public function test_listing_menunggu_verifikasi_dan_diarsipkan_tidak_bisa_diubah(): void
    {
        $this->actingAs($this->pemilik);

        foreach ([$this->buatListing('PENDING_REVIEW'), $this->buatListing('DRAFT', 'ARCHIVED')] as $listing) {
            $this->get(route('listings.edit', $listing))->assertForbidden();
            $this->put(route('listings.update', $listing), $this->payload())->assertForbidden();
            $this->patch(route('listings.submit', $listing))->assertForbidden();
        }
    }

    public function test_draf_dapat_diajukan_ke_hub(): void
    {
        $listing = $this->buatListing();

        $this->actingAs($this->pemilik)
            ->patch(route('listings.submit', $listing))
            ->assertRedirect(route('listings.index'));

        $this->assertSame('PENDING_REVIEW', $listing->refresh()->review_status);
    }

    public function test_draf_dengan_hub_nonaktif_tidak_diajukan(): void
    {
        $listing = $this->buatListing();
        $this->hub->update(['status' => 'ARCHIVED']);

        $this->actingAs($this->pemilik)
            ->patch(route('listings.submit', $listing))
            ->assertRedirect(route('listings.edit', $listing));

        $this->assertSame('DRAFT', $listing->refresh()->review_status);
    }

    // PBI-04: kategori dan material bisa dinonaktifkan admin setelah draf disimpan.

    public function test_draf_dengan_kategori_nonaktif_tidak_diajukan(): void
    {
        $listing = $this->buatListing();
        $this->category->update(['is_active' => false]);

        $this->actingAs($this->pemilik)
            ->patch(route('listings.submit', $listing))
            ->assertRedirect(route('listings.edit', $listing))
            ->assertSessionHasErrors([
                'kategori_id' => 'Kategori yang dipilih sudah nonaktif dan tidak dapat dipakai untuk listing baru.',
            ]);

        $this->assertSame('DRAFT', $listing->refresh()->review_status);
    }

    public function test_draf_dengan_kategori_yang_tidak_berlaku_untuk_tipenya_tidak_diajukan(): void
    {
        $listing = $this->buatListing();
        $listing->update(['category_id' => Category::factory()->forTypes(ListingType::Upcycle)->create()->id]);

        $this->actingAs($this->pemilik)
            ->patch(route('listings.submit', $listing))
            ->assertRedirect(route('listings.edit', $listing))
            ->assertSessionHasErrors([
                'kategori_id' => 'Kategori yang dipilih tidak berlaku untuk Barang Bekas.',
            ]);

        $this->assertSame('DRAFT', $listing->refresh()->review_status);
    }

    public function test_draf_daur_ulang_dengan_material_nonaktif_atau_kosong_tidak_diajukan(): void
    {
        $kasus = [
            'nonaktif' => [
                fn () => Material::factory()->inactive()->create()->id,
                'Jenis material yang dipilih sudah nonaktif dan tidak dapat dipakai untuk listing baru.',
            ],
            'kosong' => [fn () => null, 'Jenis material wajib diisi.'],
        ];

        foreach ($kasus as [$materialId, $pesan]) {
            $listing = $this->buatListingDaurUlang();
            $listing->update(['material_id' => $materialId()]);

            $this->actingAs($this->pemilik)
                ->patch(route('listings.submit', $listing))
                ->assertRedirect(route('listings.edit', $listing))
                ->assertSessionHasErrors(['material_id' => $pesan])
                ->assertSessionDoesntHaveErrors('kategori_id');

            $this->assertSame('DRAFT', $listing->refresh()->review_status);
        }
    }

    public function test_draf_daur_ulang_dengan_kategori_dan_material_aktif_dapat_diajukan(): void
    {
        $listing = $this->buatListingDaurUlang();

        $this->actingAs($this->pemilik)
            ->patch(route('listings.submit', $listing))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('listings.index'));

        $this->assertSame('PENDING_REVIEW', $listing->refresh()->review_status);
    }

    public function test_pemilik_dapat_mengarsipkan_tanpa_menghapus_data(): void
    {
        $listing = $this->buatListing('APPROVED', 'ACTIVE');

        $this->actingAs($this->pemilik)
            ->patch(route('listings.archive', $listing))
            ->assertRedirect(route('listings.index'));

        $listing->refresh();
        $this->assertSame('ARCHIVED', $listing->publish_status);
        $this->assertSame('APPROVED', $listing->review_status);
    }

    private function buatListingDaurUlang(): Listing
    {
        return Listing::create([
            'user_id' => $this->pemilik->id,
            'listing_type' => 'RECYCLABLE',
            'title' => 'Botol PET Lama',
            'category_id' => Category::factory()->forTypes(ListingType::Recyclable)->create()->id,
            'item_condition' => 'Baik',
            'price' => 112500,
            'stock' => 3,
            'sale_unit' => 'LOT',
            'material_id' => Material::factory()->create()->id,
            'weight_per_lot_kg' => 25,
            'hub_id' => $this->hub->id,
            'region_id' => $this->region->id,
            'description' => 'Botol PET bersih.',
            'review_status' => 'DRAFT',
            'publish_status' => 'INACTIVE',
        ]);
    }

    /** @return array<string, mixed> */
    private function payloadDaurUlang(Listing $listing, array $override = []): array
    {
        return array_merge($this->payload(), [
            'tipe' => 'RECYCLABLE',
            'kategori_id' => $listing->category_id,
            'material_id' => $listing->material_id,
            'berat_per_lot' => '30',
        ], $override);
    }

    public function test_pemilik_dapat_mengubah_material_dan_berat_listing_daur_ulang(): void
    {
        $listing = $this->buatListingDaurUlang();
        $materialBaru = Material::factory()->create();

        $this->actingAs($this->pemilik)
            ->put(route('listings.update', $listing), $this->payloadDaurUlang($listing, [
                'material_id' => $materialBaru->id,
                'berat_per_lot' => '30.25',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('listings.index'));

        $listing->refresh();
        $this->assertSame($materialBaru->id, (int) $listing->material_id);
        $this->assertSame('30.25', $listing->weight_per_lot_kg);
        $this->assertSame('RECYCLABLE', $listing->listing_type);
        $this->assertSame('LOT', $listing->sale_unit);
    }

    public function test_ubah_listing_daur_ulang_tetap_mewajibkan_material_dan_berat_valid(): void
    {
        $listing = $this->buatListingDaurUlang();
        $nonaktif = Material::factory()->inactive()->create();

        $kasus = [
            'material_id' => [null, $nonaktif->id],
            'berat_per_lot' => [null, '0', '1.234'],
        ];

        foreach ($kasus as $field => $nilaiTidakValid) {
            foreach ($nilaiTidakValid as $nilai) {
                $this->actingAs($this->pemilik)
                    ->put(route('listings.update', $listing), $this->payloadDaurUlang($listing, [$field => $nilai]))
                    ->assertSessionHasErrors($field);
            }
        }

        $this->assertSame('25.00', $listing->refresh()->weight_per_lot_kg);
    }

    public function test_tipe_listing_daur_ulang_tidak_bisa_diganti_saat_edit(): void
    {
        $listing = $this->buatListingDaurUlang();

        $this->actingAs($this->pemilik)
            ->put(route('listings.update', $listing), $this->payload() + ['kategori_id' => $this->category->id])
            ->assertSessionHasErrors('tipe');

        $listing->refresh();
        $this->assertSame('RECYCLABLE', $listing->listing_type);
        $this->assertSame('Botol PET Lama', $listing->title);
        $this->assertNotNull($listing->material_id);
    }

    public function test_tipe_listing_preloved_tidak_bisa_diganti_ke_daur_ulang_saat_edit(): void
    {
        $listing = $this->buatListing();
        $material = Material::factory()->create();

        $this->actingAs($this->pemilik)
            ->put(route('listings.update', $listing), array_merge($this->payload(), [
                'tipe' => 'RECYCLABLE',
                'kategori_id' => Category::factory()->forTypes(ListingType::Recyclable)->create()->id,
                'material_id' => $material->id,
                'berat_per_lot' => '25',
            ]))
            ->assertSessionHasErrors('tipe');

        $listing->refresh();
        $this->assertSame('PRELOVED', $listing->listing_type);
        $this->assertNull($listing->material_id);
        $this->assertNull($listing->weight_per_lot_kg);
    }

    // PBI-09: ubah listing Produk Upcycle

    private function buatListingUpcycle(?Storefront $etalase = null): Listing
    {
        $etalase ??= Storefront::factory()->create(['user_id' => $this->pemilik->id]);

        return Listing::create([
            'user_id' => $this->pemilik->id,
            'listing_type' => 'UPCYCLE',
            'title' => 'Tas Lama',
            'category_id' => Category::factory()->forTypes(ListingType::Upcycle)->create()->id,
            'item_condition' => 'Baik',
            'price' => 135000,
            'stock' => 10,
            'sale_unit' => 'ITEM',
            'storefront_id' => $etalase->id,
            'hub_id' => $this->hub->id,
            'region_id' => $this->region->id,
            'description' => 'Tas dari banner bekas.',
            'review_status' => 'DRAFT',
            'publish_status' => 'INACTIVE',
        ]);
    }

    /** @return array<string, mixed> */
    private function payloadUpcycle(Listing $listing, array $override = []): array
    {
        return array_merge($this->payload(), [
            'tipe' => 'UPCYCLE',
            'kategori_id' => $listing->category_id,
            'storefront_id' => $listing->storefront_id,
        ], $override);
    }

    public function test_pemilik_dapat_mengubah_listing_upcycle_dan_etalase_tetap_terhubung(): void
    {
        $listing = $this->buatListingUpcycle();

        $this->actingAs($this->pemilik)
            ->put(route('listings.update', $listing), $this->payloadUpcycle($listing, ['judul' => 'Tas Baru', 'harga' => 150000]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('listings.index'));

        $listing->refresh();
        $this->assertSame('Tas Baru', $listing->title);
        $this->assertSame(150000, (int) $listing->price);
        $this->assertSame('UPCYCLE', $listing->listing_type);
        $this->assertNotNull($listing->storefront_id);
        $this->assertNull($listing->material_id);
    }

    public function test_ubah_listing_upcycle_tetap_mewajibkan_etalase_milik_sendiri(): void
    {
        $listing = $this->buatListingUpcycle();
        $milikOrang = Storefront::factory()->create();

        foreach ([null, $milikOrang->id] as $id) {
            $this->actingAs($this->pemilik)
                ->put(route('listings.update', $listing), $this->payloadUpcycle($listing, ['storefront_id' => $id]))
                ->assertSessionHasErrors('storefront_id');
        }

        $this->assertNotSame($milikOrang->id, (int) $listing->refresh()->storefront_id);
    }

    public function test_tipe_upcycle_tidak_bisa_diganti_saat_edit(): void
    {
        $listing = $this->buatListingUpcycle();

        $this->actingAs($this->pemilik)
            ->put(route('listings.update', $listing), $this->payload() + ['kategori_id' => $this->category->id])
            ->assertSessionHasErrors('tipe');

        $listing->refresh();
        $this->assertSame('UPCYCLE', $listing->listing_type);
        $this->assertSame('Tas Lama', $listing->title);
        $this->assertNotNull($listing->storefront_id);
    }

    public function test_listing_preloved_tidak_bisa_diganti_menjadi_upcycle_saat_edit(): void
    {
        $listing = $this->buatListing();
        $etalase = Storefront::factory()->create(['user_id' => $this->pemilik->id]);

        $this->actingAs($this->pemilik)
            ->put(route('listings.update', $listing), array_merge($this->payload(), [
                'tipe' => 'UPCYCLE',
                'kategori_id' => Category::factory()->forTypes(ListingType::Upcycle)->create()->id,
                'storefront_id' => $etalase->id,
            ]))
            ->assertSessionHasErrors('tipe');

        $listing->refresh();
        $this->assertSame('PRELOVED', $listing->listing_type);
        $this->assertNull($listing->storefront_id);
    }

    public function test_halaman_edit_listing_upcycle_menampilkan_etalase_terpilih(): void
    {
        $etalase = Storefront::factory()->create(['user_id' => $this->pemilik->id, 'name' => 'Kriya Lembang']);
        $listing = $this->buatListingUpcycle($etalase);

        $this->actingAs($this->pemilik)
            ->get(route('listings.edit', $listing))
            ->assertOk()
            ->assertSee('Tas Lama')
            ->assertSee('Kriya Lembang')
            ->assertSee('value="'.$etalase->id.'" selected', false);
    }

    public function test_draf_tidak_dapat_diajukan_tanpa_keanggotaan_hub_yang_disetujui(): void
    {
        $hubLain = Hub::create([
            'name' => 'Hub Tanpa Anggota',
            'type' => 'RW',
            'region_id' => $this->region->id,
            'public_address' => 'Jl. Lain No. 2',
            'description' => 'Hub lain',
            'status' => 'ACTIVE',
        ]);

        $listing = $this->buatListing();
        $listing->update(['hub_id' => $hubLain->id]);

        $this->actingAs($this->pemilik)
            ->patch(route('listings.submit', $listing))
            ->assertRedirect(route('listings.edit', $listing))
            ->assertSessionHasErrors('hub_id');

        $this->assertSame('DRAFT', $listing->fresh()->review_status);
    }
}
