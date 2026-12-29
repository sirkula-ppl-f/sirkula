<?php

namespace Tests\Feature;

use App\Enums\ListingModerationStatus;
use App\Enums\ListingType;
use App\Enums\ListingVerificationAction;
use App\Exceptions\ListingReviewImmutableException;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\Material;
use App\Models\Region;
use App\Models\Storefront;
use App\Models\User;
use App\Services\ListingVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingVerificationTest extends TestCase
{
    use RefreshDatabase;

    private Region $region;

    private Hub $hub;

    private User $manager;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $this->hub = $this->createHub('Hub Bandung');
        $this->manager = User::factory()->create();
        $this->assignManager($this->manager, $this->hub);
        $this->listing = $this->createPendingListing($this->hub, 'Sepeda Warga');
    }

    public function test_antrean_hanya_memuat_listing_pending_dari_hub_yang_dikelola(): void
    {
        $otherHub = $this->createHub('Hub Lain');
        $otherListing = $this->createPendingListing($otherHub, 'Listing Hub Lain');
        $approved = Listing::factory()->create([
            'hub_id' => $this->hub->id,
            'region_id' => $this->region->id,
            'title' => 'Listing Selesai',
            'review_status' => Listing::REVIEW_APPROVED,
        ]);

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.index'))
            ->assertOk()
            ->assertSee($this->listing->title)
            ->assertDontSee($otherListing->title)
            ->assertDontSee($approved->title);
    }

    public function test_detail_menampilkan_informasi_relevan_tanpa_email_penjual(): void
    {
        $seller = User::factory()->create([
            'name' => 'Penjual Aman',
            'email' => 'rahasia-penjual@example.test',
        ]);
        $material = Material::factory()->create(['name' => 'Plastik PET']);
        $storefront = Storefront::factory()->create(['user_id' => $seller->id, 'name' => 'Kriya Lokal']);
        $this->listing->update([
            'user_id' => $seller->id,
            'listing_type' => ListingType::Recyclable->value,
            'sale_unit' => 'LOT',
            'material_id' => $material->id,
            'weight_per_lot_kg' => 12.5,
            'storefront_id' => $storefront->id,
        ]);
        $this->listing->images()->create(['path_foto' => 'listings/utama.jpg', 'is_primary' => true]);
        $this->listing->images()->create(['path_foto' => 'listings/kedua.jpg', 'is_primary' => false]);

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.show', $this->listing))
            ->assertOk()
            ->assertSee('Sepeda Warga')
            ->assertSee('Material Daur Ulang')
            ->assertSee('Plastik PET')
            ->assertSee('12,5 kg')
            ->assertSee('Kriya Lokal')
            ->assertSee('listings/utama.jpg')
            ->assertSee('listings/kedua.jpg')
            ->assertSee('Penjual Aman')
            ->assertSee('Setujui Listing')
            ->assertSee('Tolak Listing')
            ->assertDontSee('rahasia-penjual@example.test');
    }

    public function test_pengelola_dapat_menyetujui_dan_listing_langsung_tayang(): void
    {
        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Approve,
            ))
            ->assertRedirect(route('manager.listing-verification.index'))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        $listing = $this->listing->fresh();
        $this->assertSame(Listing::REVIEW_APPROVED, $listing->review_status);
        $this->assertSame(Listing::PUBLISH_ACTIVE, $listing->publish_status);
        $this->assertTrue($listing->isPurchasable());
        $this->get(route('catalog.show', $listing))->assertOk();

        $review = ListingReview::sole();
        $this->assertSame(ListingVerificationAction::Approve, $review->action);
        $this->assertSame(Listing::REVIEW_PENDING, $review->previous_status);
        $this->assertSame($this->manager->id, $review->manager_id);
        $this->assertNull($review->reason);
    }

    public function test_persetujuan_tidak_menampilkan_kembali_listing_yang_disembunyikan_admin(): void
    {
        $this->listing->update(['moderation_status' => ListingModerationStatus::Hidden]);

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Approve,
            ))
            ->assertRedirect(route('manager.listing-verification.index'))
            ->assertSessionHasNoErrors();

        $listing = $this->listing->fresh();
        $this->assertSame(Listing::REVIEW_APPROVED, $listing->review_status);
        $this->assertSame(ListingModerationStatus::Hidden, $listing->moderation_status);
        $this->assertFalse($listing->isPurchasable());

        $review = ListingReview::sole();
        $this->assertSame(ListingVerificationAction::Approve, $review->action);
        $this->assertSame(Listing::REVIEW_PENDING, $review->previous_status);
        $this->assertSame($this->manager->id, $review->manager_id);
        $this->assertNull($review->reason);
    }

    public function test_penjual_menerima_notifikasi_dan_alasan_penolakan_terlihat(): void
    {
        $seller = $this->listing->seller;
        $reason = 'Foto tidak sesuai dengan kondisi barang.';

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Reject,
                $reason,
            ))
            ->assertSessionHasNoErrors();

        $notification = $seller->notifications()->sole();
        $this->assertSame('listing_rejected', $notification->data['type']);
        $this->assertStringContainsString($reason, $notification->data['message']);

        $this->actingAs($seller)
            ->get(route('listings.index', ['status' => 'ditolak']))
            ->assertOk()
            ->assertSee($reason);

        $other = $this->createPendingListing($this->hub, 'Listing Disetujui');
        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $other), $this->reviewPayload(
                $other,
                ListingVerificationAction::Approve,
            ));

        $this->assertSame('listing_approved', $other->seller->notifications()->sole()->data['type']);

        // Pengajuan ulang dan penolakan kedua di detik yang sama tetap mengirim notifikasi baru.
        $this->listing->refresh()->update(['review_status' => Listing::REVIEW_PENDING]);
        $secondReason = 'Foto masih buram setelah diperbaiki.';

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Reject,
                $secondReason,
            ))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $seller->notifications()->count());
        $this->assertTrue(
            $seller->notifications()->get()->contains(
                fn ($n) => str_contains((string) ($n->data['message'] ?? ''), $secondReason)
            )
        );
        $this->actingAs($seller)
            ->get(route('listings.index', ['status' => 'ditolak']))
            ->assertOk()
            ->assertSee($secondReason)
            ->assertDontSee($reason);
    }

    public function test_admin_dapat_menjadi_peninjau_cadangan_untuk_hub_aktif_mana_pun(): void
    {
        $admin = User::factory()->admin()->create();
        $otherHub = $this->createHub('Hub Tanpa Pengelola');
        $otherListing = $this->createPendingListing($otherHub, 'Listing Hub Tanpa Pengelola');

        $this->actingAs($admin)
            ->get(route('manager.listing-verification.index'))
            ->assertOk()
            ->assertSee('dusk="admin-sidebar"', false)
            ->assertSee($this->listing->title)
            ->assertSee($otherListing->title);

        $this->actingAs($admin)
            ->patch(route('manager.listing-verification.update', $otherListing), $this->reviewPayload(
                $otherListing,
                ListingVerificationAction::Reject,
                'Admin menolak karena data tidak lengkap.',
            ))
            ->assertSessionHasNoErrors();

        $this->assertSame(Listing::REVIEW_REJECTED, $otherListing->fresh()->review_status);
        $this->assertSame($admin->id, ListingReview::sole()->manager_id);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'LISTING_VERIFICATION_REJECTED',
            'entity_type' => Listing::class,
            'entity_id' => $otherListing->id,
            'result' => 'SUCCESS',
        ]);
    }

    public function test_admin_tidak_dapat_meninjau_listing_miliknya_sendiri_atau_hub_arsip(): void
    {
        $admin = User::factory()->admin()->create();
        $own = $this->createPendingListing($this->hub, 'Listing Milik Admin');
        $own->update(['user_id' => $admin->id]);

        $this->actingAs($admin)
            ->get(route('manager.listing-verification.show', $own))
            ->assertNotFound();
        $this->actingAs($admin)
            ->patch(route('manager.listing-verification.update', $own), $this->reviewPayload(
                $own,
                ListingVerificationAction::Approve,
            ))
            ->assertForbidden();

        $this->hub->update(['status' => 'ARCHIVED']);
        $this->actingAs($admin)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Approve,
            ))
            ->assertForbidden();

        $this->assertDatabaseCount('listing_reviews', 0);
    }

    public function test_peninjauan_dibatasi_30_kali_per_menit(): void
    {
        $url = route('manager.listing-verification.update', $this->listing);
        $payload = $this->reviewPayload($this->listing, ListingVerificationAction::Approve);

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($this->manager)->patch($url, $payload);
        }

        $this->actingAs($this->manager)
            ->patch($url, $payload)
            ->assertStatus(429);
    }

    public function test_penolakan_memerlukan_alasan_dan_tidak_membuat_listing_tampil(): void
    {
        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Reject,
                '',
            ))
            ->assertSessionHasErrors([
                'reason' => 'Alasan penolakan wajib diisi.',
            ]);

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Reject,
                'pendek',
            ))
            ->assertSessionHasErrors('reason');

        $reason = 'Kondisi barang tidak sesuai dengan deskripsi listing.';

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Reject,
                '  '.$reason.'  ',
            ))
            ->assertSessionHasNoErrors();

        $this->assertSame(Listing::REVIEW_REJECTED, $this->listing->fresh()->review_status);
        $this->assertFalse($this->listing->fresh()->isPurchasable());
        $this->assertSame($reason, ListingReview::sole()->reason);
        $this->get(route('catalog.show', $this->listing))->assertNotFound();
    }

    public function test_aksi_ganda_ditolak_tanpa_menambah_riwayat(): void
    {
        $url = route('manager.listing-verification.update', $this->listing);
        $payload = $this->reviewPayload($this->listing, ListingVerificationAction::Approve);

        $this->actingAs($this->manager)
            ->patch($url, $payload)
            ->assertSessionHasNoErrors();

        $this->actingAs($this->manager)
            ->patch($url, $payload)
            ->assertSessionHasErrors('action');

        $this->assertDatabaseCount('listing_reviews', 1);
    }

    public function test_listing_yang_diarsipkan_penjual_dikeluarkan_dari_antrean_dan_ditolak_saat_verifikasi(): void
    {
        $admin = User::factory()->admin()->create();
        $seller = $this->listing->seller;
        $preArchiveToken = $this->revisionToken($this->listing);

        $this->actingAs($seller)
            ->patch(route('listings.archive', $this->listing))
            ->assertRedirect(route('listings.index'));

        $archived = $this->listing->fresh();
        $this->assertSame(Listing::PUBLISH_ARCHIVED, $archived->publish_status);
        $this->assertSame(Listing::REVIEW_PENDING, $archived->review_status);

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.index'))
            ->assertOk()
            ->assertDontSee($archived->title);

        $this->actingAs($admin)
            ->get(route('manager.listing-verification.index'))
            ->assertOk()
            ->assertDontSee($archived->title);

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.show', $archived))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('manager.listing-verification.show', $archived))
            ->assertNotFound();

        $url = route('manager.listing-verification.update', $archived);

        $this->actingAs($this->manager)
            ->patch($url, [
                'action' => ListingVerificationAction::Approve->value,
                'revision_token' => $preArchiveToken,
            ])
            ->assertSessionHasErrors([
                'action' => __('listing-verification.validation.archived', [], 'id'),
            ]);

        $this->actingAs($this->manager)
            ->patch($url, $this->reviewPayload($archived, ListingVerificationAction::Approve))
            ->assertSessionHasErrors([
                'action' => __('listing-verification.validation.archived', [], 'id'),
            ]);

        $this->actingAs($this->manager)
            ->patch($url, $this->reviewPayload(
                $archived,
                ListingVerificationAction::Reject,
                'Mencoba menolak listing yang sudah diarsipkan.',
            ))
            ->assertSessionHasErrors([
                'action' => __('listing-verification.validation.archived', [], 'id'),
            ]);

        $listing = $this->listing->fresh();
        $this->assertSame(Listing::PUBLISH_ARCHIVED, $listing->publish_status);
        $this->assertSame(Listing::REVIEW_PENDING, $listing->review_status);
        $this->assertFalse($listing->isPurchasable());
        $this->get(route('catalog.show', $listing))->assertNotFound();
        $this->assertDatabaseCount('listing_reviews', 0);
        $this->assertSame(0, $seller->notifications()->count());
    }

    public function test_keputusan_atas_revisi_usang_ditolak_setelah_listing_ditolak_dan_diperbaiki(): void
    {
        $this->listing->update(['publish_status' => 'INACTIVE']);
        $seller = $this->listing->seller;

        $v1Response = $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.show', $this->listing))
            ->assertOk();
        $v1Token = $this->extractRevisionToken($v1Response->getContent());

        // Pengelola menolak versi 1.
        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), [
                'action' => ListingVerificationAction::Reject->value,
                'revision_token' => $v1Token,
                'reason' => 'Foto belum jelas pada versi pertama.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(Listing::REVIEW_REJECTED, $this->listing->fresh()->review_status);

        // Penjual memperbaiki listing menjadi versi 2 dan mengajukan ulang.
        $this->travel(5)->seconds();
        $this->listing->refresh()->update([
            'title' => 'Sepeda Warga Revisi 2',
            'description' => 'Deskripsi diperbarui setelah penolakan.',
            'review_status' => Listing::REVIEW_PENDING,
        ]);

        // Tab lama (versi 1) menekan Setujui atau Tolak -> harus ditolak.
        $url = route('manager.listing-verification.update', $this->listing);

        $this->actingAs($this->manager)
            ->patch($url, [
                'action' => ListingVerificationAction::Approve->value,
                'revision_token' => $v1Token,
            ])
            ->assertSessionHasErrors([
                'action' => __('listing-verification.validation.stale_revision', [], 'id'),
            ]);

        $this->actingAs($this->manager)
            ->patch($url, [
                'action' => ListingVerificationAction::Reject->value,
                'revision_token' => $v1Token,
                'reason' => 'Menolak dari tab lama yang usang.',
            ])
            ->assertSessionHasErrors([
                'action' => __('listing-verification.validation.stale_revision', [], 'id'),
            ]);

        $listingAfterStale = $this->listing->fresh();
        $this->assertSame(Listing::REVIEW_PENDING, $listingAfterStale->review_status);
        $this->assertSame('INACTIVE', $listingAfterStale->publish_status);
        $this->assertFalse($listingAfterStale->isPurchasable());
        $this->assertDatabaseCount('listing_reviews', 1);
        $this->assertSame(1, $seller->notifications()->count());
        $this->assertSame('listing_rejected', $seller->notifications()->sole()->data['type']);

        // Setelah memuat ulang halaman detail versi 2, pengelola dapat menyetujui versi 2.
        $v2Response = $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.show', $this->listing))
            ->assertOk()
            ->assertSee('Sepeda Warga Revisi 2');
        $v2Token = $this->extractRevisionToken($v2Response->getContent());
        $this->assertNotSame($v1Token, $v2Token);

        $this->actingAs($this->manager)
            ->patch($url, [
                'action' => ListingVerificationAction::Approve->value,
                'revision_token' => $v2Token,
            ])
            ->assertRedirect(route('manager.listing-verification.index'))
            ->assertSessionHasNoErrors();

        $approved = $this->listing->fresh();
        $this->assertSame(Listing::REVIEW_APPROVED, $approved->review_status);
        $this->assertSame(Listing::PUBLISH_ACTIVE, $approved->publish_status);
        $this->assertDatabaseCount('listing_reviews', 2);
    }

    public function test_keputusan_atas_revisi_usang_juga_ditolak_pada_detik_yang_sama(): void
    {
        $this->freezeTime();
        $this->listing->update(['publish_status' => 'INACTIVE']);

        $v1Token = $this->revisionToken($this->listing);

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), [
                'action' => ListingVerificationAction::Reject->value,
                'revision_token' => $v1Token,
                'reason' => 'Perlu perbaikan deskripsi barang.',
            ])
            ->assertSessionHasNoErrors();

        // Pengajuan ulang di detik yang sama (updated_at sama persis).
        $this->listing->refresh()->update(['review_status' => Listing::REVIEW_PENDING]);

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), [
                'action' => ListingVerificationAction::Approve->value,
                'revision_token' => $v1Token,
            ])
            ->assertSessionHasErrors([
                'action' => __('listing-verification.validation.stale_revision', [], 'id'),
            ]);

        $this->assertSame(Listing::REVIEW_PENDING, $this->listing->fresh()->review_status);
        $this->assertSame('INACTIVE', $this->listing->fresh()->publish_status);
        $this->assertDatabaseCount('listing_reviews', 1);
    }

    public function test_verifikasi_tanpa_penanda_revisi_ditolak(): void
    {
        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), [
                'action' => ListingVerificationAction::Approve->value,
            ])
            ->assertSessionHasErrors('revision_token');

        $this->assertSame(Listing::REVIEW_PENDING, $this->listing->fresh()->review_status);
        $this->assertDatabaseCount('listing_reviews', 0);
    }

    public function test_pengelola_tidak_dapat_memverifikasi_listing_miliknya_sendiri(): void
    {
        $ownListing = $this->createPendingListing($this->hub, 'Listing Milik Pengelola');
        $ownListing->update(['user_id' => $this->manager->id]);

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.index'))
            ->assertOk()
            ->assertSee($this->listing->title)
            ->assertDontSee($ownListing->title);

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.show', $ownListing))
            ->assertNotFound();

        $url = route('manager.listing-verification.update', $ownListing);

        $this->actingAs($this->manager)
            ->patch($url, $this->reviewPayload($ownListing, ListingVerificationAction::Approve))
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->patch($url, $this->reviewPayload(
                $ownListing,
                ListingVerificationAction::Reject,
                'Mencoba menolak listing sendiri.',
            ))
            ->assertForbidden();

        $this->assertSame(Listing::REVIEW_PENDING, $ownListing->fresh()->review_status);
        $this->assertDatabaseCount('listing_reviews', 0);
    }

    public function test_pengelola_tidak_dapat_melihat_atau_memproses_listing_hub_lain(): void
    {
        $otherHub = $this->createHub('Hub Lain');
        $otherListing = $this->createPendingListing($otherHub, 'Listing Hub Lain');

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.show', $otherListing))
            ->assertNotFound();

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $otherListing), $this->reviewPayload(
                $otherListing,
                ListingVerificationAction::Approve,
            ))
            ->assertForbidden();

        $this->assertSame(Listing::REVIEW_PENDING, $otherListing->fresh()->review_status);
        $this->assertDatabaseCount('listing_reviews', 0);
    }

    public function test_warga_biasa_admin_tamu_dan_pengelola_nonaktif_tidak_dapat_memverifikasi(): void
    {
        $ordinaryResident = User::factory()->create();
        $this->actingAs($ordinaryResident)
            ->get(route('manager.listing-verification.index'))
            ->assertForbidden();

        auth()->logout();
        $this->get(route('manager.listing-verification.index'))
            ->assertRedirect(route('login'));

        HubManager::query()->where('user_id', $this->manager->id)->update([
            'assignment_status' => 'INACTIVE',
            'deactivated_at' => now(),
        ]);

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.index'))
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Approve,
            ))
            ->assertForbidden();
    }

    public function test_hub_arsip_tidak_dapat_memproses_listing(): void
    {
        $this->hub->update(['status' => 'ARCHIVED']);

        $this->actingAs($this->manager)
            ->get(route('manager.listing-verification.index'))
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Approve,
            ))
            ->assertForbidden();
    }

    public function test_riwayat_verifikasi_tidak_dapat_diubah_atau_dihapus(): void
    {
        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Approve,
            ));

        $review = ListingReview::sole();

        $this->expectException(ListingReviewImmutableException::class);
        $review->update(['reason' => 'Perubahan tidak diizinkan.']);
    }

    public function test_riwayat_verifikasi_tidak_dapat_dihapus(): void
    {
        $this->actingAs($this->manager)
            ->patch(route('manager.listing-verification.update', $this->listing), $this->reviewPayload(
                $this->listing,
                ListingVerificationAction::Approve,
            ));

        $this->expectException(ListingReviewImmutableException::class);
        ListingReview::sole()->delete();
    }

    /**
     * @return array<string, string>
     */
    private function reviewPayload(
        Listing $listing,
        ListingVerificationAction $action,
        ?string $reason = null,
    ): array {
        $payload = [
            'action' => $action->value,
            'revision_token' => $this->revisionToken($listing),
        ];

        if ($reason !== null) {
            $payload['reason'] = $reason;
        }

        return $payload;
    }

    private function revisionToken(Listing $listing): string
    {
        return app(ListingVerificationService::class)->revisionToken($listing->fresh());
    }

    private function extractRevisionToken(string $html): string
    {
        $matched = preg_match('/name="revision_token" value="([^"]+)"/', $html, $matches);
        $this->assertSame(1, $matched, 'Input hidden revision_token tidak ditemukan di halaman detail.');

        return $matches[1];
    }

    private function createHub(string $name): Hub
    {
        return Hub::create([
            'name' => $name,
            'type' => 'BANK_SAMPAH',
            'region_id' => $this->region->id,
            'public_address' => 'Jl. Contoh No. 1',
            'status' => 'ACTIVE',
        ]);
    }

    private function assignManager(User $manager, Hub $hub): HubManager
    {
        return HubManager::create([
            'hub_id' => $hub->id,
            'user_id' => $manager->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);
    }

    private function createPendingListing(Hub $hub, string $title): Listing
    {
        return Listing::factory()->create([
            'hub_id' => $hub->id,
            'region_id' => $this->region->id,
            'title' => $title,
            'description' => 'Barang sesuai foto dan siap diverifikasi.',
            'review_status' => Listing::REVIEW_PENDING,
        ]);
    }
}
