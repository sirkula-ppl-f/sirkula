<?php

namespace App\Services;

use App\Enums\ListingVerificationAction;
use App\Models\AuditLog;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\User;
use App\Notifications\ListingApprovedNotification;
use App\Notifications\ListingRejectedNotification;
use App\Support\NotificationSender;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi listing oleh pengelola Hub (FR-011). Admin dapat menjadi peninjau cadangan
 * dengan aturan yang sama (kecuali listing miliknya sendiri).
 */
class ListingVerificationService
{
    public const PER_PAGE = 15;

    public const REASON_MIN = 10;

    public const REASON_MAX = 500;

    public function pendingForManager(User $manager): LengthAwarePaginator
    {
        return $this->reviewableQuery($manager)
            ->where('review_status', Listing::REVIEW_PENDING)
            ->with([
                'category:id,name',
                'hub:id,name',
                'region:id,name',
                'seller:id,name,status',
            ])
            ->oldest('created_at')
            ->oldest('id')
            ->paginate(self::PER_PAGE);
    }

    public function detailForManager(User $manager, Listing $listing): Listing
    {
        return $this->reviewableQuery($manager)
            ->whereKey($listing->id)
            ->where('review_status', Listing::REVIEW_PENDING)
            ->with([
                'category:id,name',
                'hub:id,name,status',
                'images',
                'material:id,name',
                'region:id,name',
                'seller:id,name,status',
                'storefront:id,name,slug',
                'reviews.manager:id,name',
            ])
            ->firstOrFail();
    }

    public function review(
        Listing $listing,
        User $manager,
        ListingVerificationAction $action,
        string $expectedRevision,
        ?string $reason = null,
    ): ListingReview {
        return DB::transaction(function () use ($listing, $manager, $action, $expectedRevision, $reason) {
            $lockedListing = Listing::query()
                ->lockForUpdate()
                ->findOrFail($listing->id);

            $lockedHub = Hub::query()
                ->lockForUpdate()
                ->find($lockedListing->hub_id);

            if ($lockedHub?->status !== 'ACTIVE' || ! $this->canReviewHub($manager, $lockedListing->hub_id)) {
                throw new AuthorizationException;
            }

            // Peninjau tidak boleh memverifikasi listing miliknya sendiri.
            if ($lockedListing->user_id === $manager->id) {
                throw new AuthorizationException;
            }

            if ($lockedListing->publish_status === Listing::PUBLISH_ARCHIVED) {
                throw ValidationException::withMessages([
                    'action' => __('listing-verification.validation.archived', [], 'id'),
                ]);
            }

            if ($lockedListing->review_status !== Listing::REVIEW_PENDING) {
                throw ValidationException::withMessages([
                    'action' => __('listing-verification.validation.not_pending', [], 'id'),
                ]);
            }

            if (! hash_equals($this->revisionToken($lockedListing), $expectedRevision)) {
                throw ValidationException::withMessages([
                    'action' => __('listing-verification.validation.stale_revision', [], 'id'),
                ]);
            }

            if ($action === ListingVerificationAction::Reject && blank($reason)) {
                throw ValidationException::withMessages([
                    'reason' => __('listing-verification.validation.reason_required', [], 'id'),
                ]);
            }

            $previousStatus = $lockedListing->review_status;
            $reason = $action === ListingVerificationAction::Reject ? trim((string) $reason) : null;

            // Listing yang disetujui langsung tayang (FR-010/FR-012). moderation_status tidak
            // disentuh: listing yang disembunyikan admin tetap tersembunyi.
            $lockedListing->update(match ($action) {
                ListingVerificationAction::Approve => [
                    'review_status' => $action->value,
                    'publish_status' => Listing::PUBLISH_ACTIVE,
                ],
                ListingVerificationAction::Reject => ['review_status' => $action->value],
            });

            $review = ListingReview::create([
                'listing_id' => $lockedListing->id,
                'action' => $action,
                'reason' => $reason,
                'manager_id' => $manager->id,
                'previous_status' => $previousStatus,
            ]);

            if ($manager->isAdmin()) {
                $request = request();

                AuditLog::create([
                    'user_id' => $manager->id,
                    'action' => $action === ListingVerificationAction::Approve
                        ? 'LISTING_VERIFICATION_APPROVED'
                        : 'LISTING_VERIFICATION_REJECTED',
                    'entity_type' => Listing::class,
                    'entity_id' => $lockedListing->id,
                    'result' => 'SUCCESS',
                    'reason' => $reason ?? 'Disetujui oleh admin sebagai peninjau cadangan.',
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);
            }

            // Notifikasi ke penjual (FR-023); kegagalan kirim tidak membatalkan keputusan.
            NotificationSender::send(
                $lockedListing->seller,
                $action === ListingVerificationAction::Approve
                    ? new ListingApprovedNotification($lockedListing, $review->id)
                    : new ListingRejectedNotification($lockedListing, $reason, $review->id),
            );

            return $review;
        });
    }

    /**
     * Penanda versi revisi listing untuk mencegah keputusan atas tampilan usang (FR-011).
     * Menggabungkan updated_at, riwayat verifikasi terakhir, konten utama, dan daftar foto
     * agar perubahan pada detik yang sama tetap terdeteksi.
     */
    public function revisionToken(Listing $listing): string
    {
        $latestReviewId = $listing->relationLoaded('reviews')
            ? (int) ($listing->reviews->max('id') ?? 0)
            : (int) ($listing->reviews()->max('id') ?? 0);

        $imageIds = $listing->relationLoaded('images')
            ? $listing->images->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all()
            : $listing->images()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return hash('sha256', json_encode([
            'updated_at' => $listing->updated_at?->utc()->format('Y-m-d H:i:s') ?? '',
            'latest_review_id' => $latestReviewId,
            'title' => (string) $listing->title,
            'description' => (string) $listing->description,
            'listing_type' => (string) $listing->listing_type,
            'category_id' => $listing->category_id !== null ? (int) $listing->category_id : null,
            'material_id' => $listing->material_id !== null ? (int) $listing->material_id : null,
            'weight_per_lot_kg' => $listing->weight_per_lot_kg !== null
                ? number_format((float) $listing->weight_per_lot_kg, 2, '.', '')
                : null,
            'storefront_id' => $listing->storefront_id !== null ? (int) $listing->storefront_id : null,
            'item_condition' => (string) $listing->item_condition,
            'price' => (int) $listing->price,
            'stock' => (int) $listing->stock,
            'sale_unit' => (string) $listing->sale_unit,
            'hub_id' => $listing->hub_id !== null ? (int) $listing->hub_id : null,
            'region_id' => $listing->region_id !== null ? (int) $listing->region_id : null,
            'image_ids' => $imageIds,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Listing yang boleh ditinjau user ini: hub yang dikelolanya (Pengelola Hub) atau semua
     * hub aktif (Admin sebagai peninjau cadangan), tidak termasuk listing miliknya sendiri
     * maupun listing yang sudah diarsipkan penjual.
     *
     * @return Builder<Listing>
     */
    private function reviewableQuery(User $user): Builder
    {
        $query = Listing::query()
            ->where('user_id', '!=', $user->id)
            ->where('publish_status', '!=', Listing::PUBLISH_ARCHIVED)
            ->whereHas('hub', fn ($hub) => $hub->active());

        if ($user->isAdmin()) {
            return $query;
        }

        $hubIds = $this->managedActiveHubIds($user);

        if ($hubIds === []) {
            throw new AuthorizationException;
        }

        return $query->whereIn('hub_id', $hubIds);
    }

    private function canReviewHub(User $user, ?int $hubId): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return HubManager::query()
            ->where('hub_id', $hubId)
            ->where('user_id', $user->id)
            ->where('assignment_status', 'ACTIVE')
            ->lockForUpdate()
            ->exists();
    }

    /**
     * @return list<int>
     */
    private function managedActiveHubIds(User $manager): array
    {
        return HubManager::query()
            ->active()
            ->where('user_id', $manager->id)
            ->whereHas('hub', fn ($query) => $query->active())
            ->pluck('hub_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
