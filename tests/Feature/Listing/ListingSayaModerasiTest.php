<?php

namespace Tests\Feature\Listing;

use App\Models\Listing;
use App\Models\User;
use App\Services\ListingModerationService;
use App\Support\ModerationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Status moderasi admin (PBI-06) di halaman Listing Saya milik penjual.
 *
 * Alasan moderasi hanya untuk admin (lang listing-moderation reason_hint), jadi penjual hanya
 * melihat label dan keterangan umum.
 */
class ListingSayaModerasiTest extends TestCase
{
    use RefreshDatabase;

    private const ALASAN_NONAKTIF = 'Foto produk memuat nomor telepon pribadi penjual.';

    private const ALASAN_PULIH = 'Penjual sudah mengganti foto produk.';

    private const KETERANGAN = 'Listing ini dinonaktifkan admin dan tidak tampil di katalog. Mengubah listing tidak otomatis menampilkannya lagi.';

    private const NAMA_ADMIN = 'Admin Moderator Sirkula';

    private User $penjual;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->penjual = User::factory()->create();
        $this->admin = User::factory()->admin()->create(['name' => self::NAMA_ADMIN]);
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function listing(array $atribut = []): Listing
    {
        return Listing::factory()->create(['user_id' => $this->penjual->id, ...$atribut]);
    }

    private function konteks(string $alasan): ModerationContext
    {
        return new ModerationContext($this->admin, $alasan, (string) Str::uuid());
    }

    private function nonaktifkan(Listing $listing): Listing
    {
        app(ListingModerationService::class)->deactivate($listing, $this->konteks(self::ALASAN_NONAKTIF));

        return $listing;
    }

    private function pulihkan(Listing $listing): Listing
    {
        app(ListingModerationService::class)->restore($listing, $this->konteks(self::ALASAN_PULIH));

        return $listing;
    }

    private function halaman(string $status = ''): TestResponse
    {
        return $this->actingAs($this->penjual)
            ->get(route('listings.index', $status !== '' ? ['status' => $status] : []))
            ->assertOk();
    }

    public function test_listing_tayang_yang_dinonaktifkan_admin_masuk_tab_nonaktif(): void
    {
        $listing = $this->nonaktifkan($this->listing(['title' => 'Sepeda Lipat Biru']));

        $this->halaman('nonaktif')
            ->assertSee('Sepeda Lipat Biru')
            ->assertSee('>DINONAKTIFKAN ADMIN</span>', false)
            ->assertSee('dusk="listing-nonaktif-admin"', false)
            ->assertSee(self::KETERANGAN)
            ->assertSee('href="'.route('listings.edit', $listing).'"', false)
            ->assertSee('action="'.route('listings.archive', $listing).'"', false)
            ->assertSee('Arsipkan</button>', false);

        $this->halaman('tayang')
            ->assertDontSee('Sepeda Lipat Biru')
            ->assertDontSee('>DINONAKTIFKAN ADMIN</span>', false);
    }

    public function test_alasan_moderasi_dan_nama_admin_tidak_tampil_ke_penjual(): void
    {
        $this->nonaktifkan($this->listing());
        $this->nonaktifkan($this->listing(['review_status' => Listing::REVIEW_PENDING, 'publish_status' => 'INACTIVE']));
        $this->nonaktifkan($this->listing(['review_status' => Listing::REVIEW_REJECTED, 'publish_status' => 'INACTIVE']));
        $this->pulihkan($this->nonaktifkan($this->listing()));

        foreach (['', 'draf', 'menunggu', 'tayang', 'nonaktif', 'ditolak', 'arsip'] as $status) {
            $this->halaman($status)
                ->assertDontSee(self::ALASAN_NONAKTIF)
                ->assertDontSee(self::ALASAN_PULIH)
                ->assertDontSee(self::NAMA_ADMIN);
        }
    }

    public function test_hitungan_tab_memisahkan_listing_yang_dinonaktifkan_admin(): void
    {
        $this->listing();
        $this->nonaktifkan($this->listing());
        $this->nonaktifkan($this->listing());
        $this->nonaktifkan($this->listing(['review_status' => Listing::REVIEW_PENDING, 'publish_status' => 'INACTIVE']));
        $this->nonaktifkan($this->listing(['review_status' => Listing::REVIEW_REJECTED, 'publish_status' => 'INACTIVE']));
        $this->nonaktifkan($this->listing(['publish_status' => Listing::PUBLISH_ARCHIVED]));

        $this->halaman()
            ->assertSee('Semua (6)')
            ->assertSee('Draf (0)')
            ->assertSee('Menunggu Verifikasi (1)')
            ->assertSee('Tayang (1)')
            ->assertSee('Dinonaktifkan Admin (2)')
            ->assertSee('Ditolak (1)')
            ->assertSee('Diarsipkan (1)');
    }

    public function test_listing_menunggu_dan_ditolak_yang_dinonaktifkan_tetap_di_tab_asal_dengan_keterangan(): void
    {
        $this->nonaktifkan($this->listing([
            'title' => 'Kursi Rotan',
            'review_status' => Listing::REVIEW_PENDING,
            'publish_status' => 'INACTIVE',
        ]));
        $this->nonaktifkan($this->listing([
            'title' => 'Meja Kayu Jati',
            'review_status' => Listing::REVIEW_REJECTED,
            'publish_status' => 'INACTIVE',
        ]));

        $this->halaman('menunggu')
            ->assertSee('Kursi Rotan')
            ->assertSee('>MENUNGGU VERIFIKASI</span>', false)
            ->assertSee(self::KETERANGAN);

        $this->halaman('ditolak')
            ->assertSee('Meja Kayu Jati')
            ->assertSee('>DITOLAK</span>', false)
            ->assertSee('Perbaiki & Ajukan Ulang')
            ->assertSee(self::KETERANGAN);

        $this->halaman('nonaktif')
            ->assertDontSee('Kursi Rotan')
            ->assertDontSee('Meja Kayu Jati');
    }

    public function test_listing_arsip_yang_dinonaktifkan_hanya_mendapat_keterangan_singkat(): void
    {
        $this->nonaktifkan($this->listing(['title' => 'Rak Buku Bekas', 'publish_status' => Listing::PUBLISH_ARCHIVED]));

        foreach (['arsip', ''] as $status) {
            $this->halaman($status)
                ->assertSee('Rak Buku Bekas')
                ->assertSee('>DIARSIPKAN</span>', false)
                ->assertSee('dusk="listing-nonaktif-admin">Listing ini dinonaktifkan admin dan tidak tampil di katalog.</p>', false)
                ->assertDontSee('Mengubah listing tidak otomatis menampilkannya lagi.');
        }

        $this->halaman('nonaktif')->assertDontSee('Rak Buku Bekas');
    }

    public function test_listing_yang_dipulihkan_kembali_tayang_tanpa_keterangan(): void
    {
        $this->pulihkan($this->nonaktifkan($this->listing(['title' => 'Lemari Pakaian'])));

        $this->halaman('tayang')
            ->assertSee('Lemari Pakaian')
            ->assertSee('>TAYANG</span>', false)
            ->assertDontSee('>DINONAKTIFKAN ADMIN</span>', false)
            ->assertDontSee(self::KETERANGAN)
            ->assertSee('Dinonaktifkan Admin (0)');
    }
}
