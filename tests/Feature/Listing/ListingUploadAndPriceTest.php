<?php

namespace Tests\Feature\Listing;

use App\Enums\HubMembershipStatus;
use App\Enums\ListingType;
use App\Models\Category;
use App\Models\Hub;
use App\Models\HubMembership;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\Material;
use App\Models\ReferencePrice;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Revisi PBI-07/08/09: batas unggah foto (NFR-007), pengolahan foto yang aman
 * (FR-013), dan harga acuan di form listing (FR-008).
 */
class ListingUploadAndPriceTest extends TestCase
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

        $this->warga = User::factory()->create();
        $this->region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $this->hub = Hub::create([
            'name' => 'Hub Bandung',
            'type' => 'BANK_SAMPAH',
            'region_id' => $this->region->id,
            'public_address' => 'Jl. Contoh No. 1',
            'description' => 'Hub contoh',
            'status' => 'ACTIVE',
        ]);

        HubMembership::create([
            'hub_id' => $this->hub->id,
            'user_id' => $this->warga->id,
            'status' => HubMembershipStatus::Approved,
            'requested_at' => now(),
            'reviewed_at' => now(),
        ]);

        $this->category = Category::factory()->forTypes(ListingType::Preloved)->create();
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge([
            'tipe' => 'PRELOVED',
            'judul' => 'Sepeda Baru',
            'kategori_id' => $this->category->id,
            'kondisi' => 'Baik',
            'harga' => 850000,
            'stok' => 1,
            'wilayah_id' => $this->region->id,
            'hub_id' => $this->hub->id,
            'deskripsi' => 'Masih mulus.',
            'action' => 'draft',
        ], $override);
    }

    /** Berkas bertanda tangan PNG yang lolos validasi tetapi isinya tidak bisa didecode. */
    private function fotoRusak(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('rusak.png', "\x89PNG\r\n\x1a\n".str_repeat('x', 200));
    }

    private function listingDenganFotoLama(): Listing
    {
        $listing = Listing::create([
            'user_id' => $this->warga->id,
            'listing_type' => 'PRELOVED',
            'title' => 'Sepeda Lama',
            'category_id' => $this->category->id,
            'item_condition' => 'Baik',
            'price' => 100000,
            'stock' => 1,
            'hub_id' => $this->hub->id,
            'region_id' => $this->region->id,
            'description' => 'Masih bisa dipakai.',
            'review_status' => 'DRAFT',
            'publish_status' => 'INACTIVE',
        ]);

        Storage::disk('public')->put('listings/lama.jpg', 'isi-foto-lama');
        $listing->images()->create(['path_foto' => 'listings/lama.jpg', 'is_primary' => true]);

        return $listing;
    }

    // --- NFR-007: batas unggah 30 kali per menit per pengguna ---

    public function test_buat_listing_dibatasi_30_kali_per_menit_per_pengguna(): void
    {
        RateLimiter::clear('listing-upload:'.$this->warga->id);

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($this->warga)
                ->post(route('listings.store'), [])
                ->assertStatus(302);
        }

        $this->actingAs($this->warga)
            ->post(route('listings.store'), [])
            ->assertStatus(429);

        // Pengguna lain tidak ikut terkena batas.
        $this->actingAs(User::factory()->create())
            ->post(route('listings.store'), [])
            ->assertStatus(302);
    }

    public function test_ubah_listing_dibatasi_30_kali_per_menit_per_pengguna(): void
    {
        $listing = $this->listingDenganFotoLama();

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($this->warga)
                ->put(route('listings.update', $listing), [])
                ->assertStatus(302);
        }

        $this->actingAs($this->warga)
            ->put(route('listings.update', $listing), [])
            ->assertStatus(429);
    }

    // --- FR-013: foto diolah lebih dulu, perubahan atomik ---

    public function test_foto_rusak_saat_buat_listing_menjadi_error_validasi_dan_tidak_menyimpan_apa_pun(): void
    {
        $this->actingAs($this->warga)
            ->post(route('listings.store'), $this->payload(['fotos' => [UploadedFile::fake()->image('a.jpg'), $this->fotoRusak()]]))
            ->assertSessionHasErrors('fotos.1');

        $this->assertDatabaseCount('listings', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_foto_rusak_saat_ubah_listing_tidak_mengubah_data_maupun_foto_lama(): void
    {
        $listing = $this->listingDenganFotoLama();

        $this->actingAs($this->warga)
            ->put(route('listings.update', $listing), $this->payload(['judul' => 'Judul Baru', 'fotos' => [$this->fotoRusak()]]))
            ->assertSessionHasErrors('fotos.0');

        $listing->refresh();
        $this->assertSame('Sepeda Lama', $listing->title);
        $this->assertSame(['listings/lama.jpg'], $listing->images()->pluck('path_foto')->all());
        $this->assertTrue(Storage::disk('public')->exists('listings/lama.jpg'));
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_foto_valid_saat_ubah_listing_mengganti_foto_lama(): void
    {
        $listing = $this->listingDenganFotoLama();

        $this->actingAs($this->warga)
            ->put(route('listings.update', $listing), $this->payload(['judul' => 'Judul Baru', 'fotos' => [UploadedFile::fake()->image('baru.jpg')]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('listings.index'));

        $listing->refresh();
        $this->assertSame('Judul Baru', $listing->title);
        $this->assertCount(1, $listing->images);
        $this->assertNotSame('listings/lama.jpg', $listing->images->first()->path_foto);
        $this->assertFalse(Storage::disk('public')->exists('listings/lama.jpg'));
        $this->assertTrue(Storage::disk('public')->exists($listing->images->first()->path_foto));
    }

    public function test_ubah_listing_tanpa_foto_baru_tidak_menyentuh_foto_lama(): void
    {
        $listing = $this->listingDenganFotoLama();

        $this->actingAs($this->warga)
            ->put(route('listings.update', $listing), $this->payload(['judul' => 'Judul Baru']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Judul Baru', $listing->refresh()->title);
        $this->assertTrue(Storage::disk('public')->exists('listings/lama.jpg'));
        $this->assertCount(1, $listing->images);
    }

    public function test_foto_yang_sudah_tertulis_dibersihkan_bila_penyimpanan_gagal_di_tengah_saat_buat_listing(): void
    {
        $this->withoutExceptionHandling();
        $this->gagalPadaFotoKe(2);

        try {
            $this->actingAs($this->warga)->post(route('listings.store'), $this->payload([
                'fotos' => [
                    UploadedFile::fake()->image('a.jpg'),
                    UploadedFile::fake()->image('b.jpg'),
                    UploadedFile::fake()->image('c.jpg'),
                ],
            ]));
            $this->fail('Seharusnya melempar exception.');
        } catch (\RuntimeException $e) {
            $this->assertSame('simulasi gagal', $e->getMessage());
        }

        $this->assertDatabaseCount('listings', 0);
        $this->assertDatabaseCount('listing_images', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_foto_yang_sudah_tertulis_dibersihkan_bila_penyimpanan_gagal_di_tengah_saat_ubah_listing(): void
    {
        $this->withoutExceptionHandling();
        $listing = $this->listingDenganFotoLama();
        $this->gagalPadaFotoKe(2);

        try {
            $this->actingAs($this->warga)->put(route('listings.update', $listing), $this->payload([
                'judul' => 'Judul Baru',
                'fotos' => [
                    UploadedFile::fake()->image('a.jpg'),
                    UploadedFile::fake()->image('b.jpg'),
                ],
            ]));
            $this->fail('Seharusnya melempar exception.');
        } catch (\RuntimeException $e) {
            $this->assertSame('simulasi gagal', $e->getMessage());
        }

        // Transaksi dibatalkan: data dan foto lama utuh, berkas baru tidak tersisa.
        $listing->refresh();
        $this->assertSame('Sepeda Lama', $listing->title);
        $this->assertSame(['listings/lama.jpg'], $listing->images()->pluck('path_foto')->all());
        $this->assertSame(['listings/lama.jpg'], Storage::disk('public')->allFiles());
    }

    /** Simulasi gangguan: penyimpanan baris foto ke-$urutan melempar error. */
    private function gagalPadaFotoKe(int $urutan): void
    {
        $hitung = 0;

        ListingImage::creating(function () use (&$hitung, $urutan) {
            if (++$hitung === $urutan) {
                throw new \RuntimeException('simulasi gagal');
            }
        });
    }

    // --- FR-008: harga acuan di form listing ---

    public function test_harga_acuan_ditampilkan_untuk_material_dan_wilayah_terpilih(): void
    {
        $provinsi = Region::create(['name' => 'Jawa Barat', 'code' => 'JBR']);
        $kota = Region::create(['name' => 'Bandung Kota', 'code' => 'BDK', 'parent_id' => $provinsi->id]);
        $material = Material::factory()->create(['name' => 'Plastik PET']);
        ReferencePrice::factory()->forMaterial($material)->forRegion($provinsi)->effectiveOn('2026-10-01')->create([
            'price_per_kg' => 4500,
            'source' => 'Bank Sampah Induk',
        ]);

        // Wilayah kota/kabupaten dinaikkan ke provinsi induknya.
        $this->actingAs($this->warga)
            ->getJson(route('listings.reference-price', ['material_id' => $material->id, 'wilayah_id' => $kota->id]))
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('price_per_kg', 4500)
            ->assertJsonPath('region', 'Jawa Barat')
            ->assertJsonPath('source', 'Bank Sampah Induk')
            ->assertJsonPath('effective_date', '1 Okt 2026');
    }

    public function test_harga_acuan_tidak_tersedia_bila_belum_ada_harga_atau_input_tidak_valid(): void
    {
        $provinsi = Region::create(['name' => 'Jawa Barat', 'code' => 'JBR']);
        $material = Material::factory()->create();
        $nonaktif = Material::factory()->inactive()->create();
        ReferencePrice::factory()->forMaterial($nonaktif)->forRegion($provinsi)->create();

        $kasus = [
            ['material_id' => $material->id, 'wilayah_id' => $provinsi->id], // belum ada harga
            ['material_id' => $nonaktif->id, 'wilayah_id' => $provinsi->id], // material nonaktif
            ['material_id' => 99999, 'wilayah_id' => $provinsi->id],         // material tidak ada
            ['material_id' => $material->id],                                // wilayah kosong
            [],
        ];

        foreach ($kasus as $query) {
            $this->actingAs($this->warga)
                ->getJson(route('listings.reference-price', $query))
                ->assertOk()
                ->assertJsonPath('available', false);
        }
    }

    public function test_harga_acuan_hanya_untuk_warga_yang_login(): void
    {
        $this->getJson(route('listings.reference-price'))->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create())
            ->getJson(route('listings.reference-price'))
            ->assertForbidden();
    }

    public function test_halaman_edit_listing_daur_ulang_langsung_menampilkan_harga_acuan_awal(): void
    {
        $provinsi = Region::create(['name' => 'Jawa Barat', 'code' => 'JBR']);
        $hubJabar = Hub::create([
            'name' => 'Hub Jawa Barat',
            'type' => 'BANK_SAMPAH',
            'region_id' => $provinsi->id,
            'public_address' => 'Jl. Jabar No. 1',
            'description' => 'Hub contoh',
            'status' => 'ACTIVE',
        ]);
        HubMembership::create([
            'hub_id' => $hubJabar->id,
            'user_id' => $this->warga->id,
            'status' => HubMembershipStatus::Approved,
            'requested_at' => now(),
            'reviewed_at' => now(),
        ]);

        $material = Material::factory()->create(['name' => 'Plastik PET']);
        ReferencePrice::factory()->forMaterial($material)->forRegion($provinsi)->effectiveOn('2026-10-01')->create([
            'price_per_kg' => 4500,
            'source' => 'Bank Sampah Induk',
        ]);

        $listing = Listing::create([
            'user_id' => $this->warga->id,
            'listing_type' => ListingType::Recyclable->value,
            'title' => 'Botol PET Terpilah',
            'category_id' => Category::factory()->forTypes(ListingType::Recyclable)->create()->id,
            'item_condition' => 'Baik',
            'price' => 45000,
            'stock' => 2,
            'sale_unit' => 'LOT',
            'material_id' => $material->id,
            'weight_per_lot_kg' => 10,
            'hub_id' => $hubJabar->id,
            'region_id' => $provinsi->id,
            'description' => 'Botol PET bersih.',
            'review_status' => 'DRAFT',
            'publish_status' => 'INACTIVE',
        ]);

        $this->actingAs($this->warga)
            ->get(route('listings.edit', $listing))
            ->assertOk()
            ->assertSee('<title>Ubah Listing · Sirkula</title>', false)
            ->assertSee('data-url="/listings/harga-acuan"', false)
            ->assertSee('Plastik PET (Jawa Barat): Rp 4.500/kg')
            ->assertSee('setara Rp45.000 per lot 10 kg');
    }
}
