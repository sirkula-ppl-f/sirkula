<?php

namespace App\Services;

use App\Enums\ListingModerationAction;
use App\Exceptions\ListingModerationException;
use App\Models\AuditLog;
use App\Models\Listing;
use App\Models\ListingModeration;
use App\Support\ModerationContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Moderasi listing oleh admin (PBI-06, FR-020) beserta jejak auditnya (FR-021).
 *
 * - Satu-satunya yang boleh mengubah listings.moderation_status dan menulis listing_moderations.
 * - Hanya kolom moderation_status yang diubah. review_status, publish_status, stok, harga, hub, dan
 *   kolom lain tidak pernah disentuh, jadi pemulihan tidak melewati verifikasi hub.
 * - Tidak menulis ke orders, order_items, payments, payment_events, atau cart_items.
 *
 * Bacaan halaman admin (daftar, detail, riwayat, pilihan filter) ada di ListingModerationQuery.
 */
class ListingModerationService
{
    public const AUDIT_SUCCESS = 'SUCCESS';

    public const AUDIT_REJECTED = 'REJECTED';

    /**
     * Panjang maksimal listing_moderations.request_id.
     */
    public const REQUEST_ID_MAX = 64;

    public const PER_PAGE = 15;

    /**
     * Pilihan filter status verifikasi di halaman admin. DRAFT tidak dimoderasi, jadi tidak ditawarkan.
     * Nilai lain di database (misalnya PENDING dari factory) tetap tampil apa adanya, hanya tidak bisa difilter.
     */
    public const REVIEW_FILTER_VALUES = [Listing::REVIEW_PENDING, Listing::REVIEW_APPROVED, Listing::REVIEW_REJECTED];

    /**
     * Nonaktifkan visibilitas listing. Alasan sudah divalidasi FormRequest.
     *
     * @throws ListingModerationException listing draf atau sudah dinonaktifkan (dicatat sebagai audit REJECTED)
     * @throws AuthorizationException bila admin di $context bukan admin
     */
    public function deactivate(Listing $listing, ModerationContext $context): ListingModeration
    {
        return $this->moderate($listing, ListingModerationAction::Deactivate, $context);
    }

    /**
     * Pulihkan visibilitas listing: hanya moderation_status kembali VISIBLE. Listing baru tampil di
     * katalog bila syarat lain terpenuhi; lihat visibilityBlockers().
     *
     * @throws ListingModerationException listing draf atau tidak sedang dinonaktifkan (dicatat sebagai audit REJECTED)
     * @throws AuthorizationException bila admin di $context bukan admin
     */
    public function restore(Listing $listing, ModerationContext $context): ListingModeration
    {
        return $this->moderate($listing, ListingModerationAction::Restore, $context);
    }

    /**
     * Key lang alasan listing tidak tampil di katalog, urut sama dengan syarat Listing::scopePurchasable().
     * Kosong jika dan hanya jika $listing->isPurchasable() bernilai true. Logikanya ada di
     * Listing::visibilityBlockers(); method ini dipertahankan untuk pemanggil yang sudah ada.
     *
     * Relasi seller dan hub sebaiknya sudah dimuat supaya tidak ada query per listing.
     *
     * @return list<string>
     */
    public function visibilityBlockers(Listing $listing): array
    {
        return $listing->visibilityBlockers();
    }

    private function moderate(Listing $listing, ListingModerationAction $action, ModerationContext $context): ListingModeration
    {
        $this->ensureAllowed($context);

        try {
            [$moderation, $attributes] = DB::transaction(fn () => $this->applyLocked($listing->getKey(), $action, $context));
        } catch (ListingModerationException $e) {
            // Ditulis di luar transaksi di atas supaya tidak ikut di-rollback.
            $this->auditEntry($context, $action, $listing->getKey())
                ->fill(['result' => self::AUDIT_REJECTED, 'reason' => $e->getMessage()])
                ->save();

            throw $e;
        }

        // Instance milik pemanggil ikut memuat status terbaru; relasi yang sudah dimuat tetap ada.
        $listing->setRawAttributes($attributes, true);

        return $moderation;
    }

    /**
     * @throws AuthorizationException bila admin di $context bukan admin
     * @throws InvalidArgumentException bila request ID kosong atau lebih dari REQUEST_ID_MAX karakter
     */
    private function ensureAllowed(ModerationContext $context): void
    {
        if (! $context->admin->isAdmin()) {
            throw new AuthorizationException(__('listing-moderation.errors.forbidden'));
        }

        if ($context->requestId === '' || strlen($context->requestId) > self::REQUEST_ID_MAX) {
            throw new InvalidArgumentException('Request ID moderasi harus 1–'.self::REQUEST_ID_MAX.' karakter. Pakai App\Support\RequestId::for().');
        }
    }

    /**
     * Isi transaksi moderasi: kunci baris listing, periksa aturan, catat riwayat, ubah status, dan tulis audit.
     *
     * @return array{0: ListingModeration, 1: array<string, mixed>} riwayat baru dan atribut listing terbaru
     *
     * @throws ListingModerationException
     */
    private function applyLocked(int $listingId, ListingModerationAction $action, ModerationContext $context): array
    {
        // Baris dikunci supaya dua admin (atau dua tab) tidak memproses listing yang sama bersamaan.
        $locked = Listing::query()->lockForUpdate()->findOrFail($listingId);

        $this->ensureApplicable($locked, $action);

        $moderation = ListingModeration::create([
            'listing_id' => $listingId,
            'action' => $action,
            ...$context->moderationAttributes(),
            'review_status_snapshot' => $locked->review_status,
            'publish_status_snapshot' => $locked->publish_status,
        ]);

        $locked->update(['moderation_status' => $action->targetStatus()]);

        $this->auditEntry($context, $action, $listingId)->save();

        return [$moderation, $locked->getAttributes()];
    }

    /**
     * @throws ListingModerationException
     */
    private function ensureApplicable(Listing $listing, ListingModerationAction $action): void
    {
        if ($listing->review_status === Listing::REVIEW_DRAFT) {
            throw ListingModerationException::draft();
        }

        if ($listing->moderation_status === $action->targetStatus()) {
            throw $action === ListingModerationAction::Deactivate
                ? ListingModerationException::alreadyHidden()
                : ListingModerationException::alreadyVisible();
        }
    }

    /**
     * Satu baris audit_logs (FR-021), belum disimpan: hasil SUCCESS dengan alasan dari admin. Kolom request ID
     * belum ada di audit_logs (PBI-19), jadi request ID hanya tersimpan di listing_moderations untuk aksi
     * yang berhasil.
     */
    private function auditEntry(ModerationContext $context, ListingModerationAction $action, int $listingId): AuditLog
    {
        $request = request();

        return new AuditLog([
            'user_id' => $context->admin->getKey(),
            'action' => $action->auditAction(),
            'entity_type' => Listing::class,
            'entity_id' => $listingId,
            'result' => self::AUDIT_SUCCESS,
            'reason' => $context->reason,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}
