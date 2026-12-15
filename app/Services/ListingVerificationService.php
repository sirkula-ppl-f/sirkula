<?php

namespace App\Services;

use App\Enums\ListingVerificationAction;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ListingVerificationService
{
    public const PER_PAGE = 15;

    public const REASON_MIN = 10;

    public const REASON_MAX = 500;

    public function pendingForManager(User $manager): LengthAwarePaginator
    {
        $hubIds = $this->managedActiveHubIds($manager);

        if ($hubIds === []) {
            throw new AuthorizationException;
        }

        return Listing::query()
            ->whereIn('hub_id', $hubIds)
            ->where('user_id', '!=', $manager->id)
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
        $hubIds = $this->managedActiveHubIds($manager);

        if ($hubIds === []) {
            throw new AuthorizationException;
        }

        return Listing::query()
            ->whereKey($listing->id)
            ->whereIn('hub_id', $hubIds)
            ->where('user_id', '!=', $manager->id)
            ->where('review_status', Listing::REVIEW_PENDING)
            ->with([
                'category:id,name',
                'hub:id,name,status',
                'images',
                'region:id,name',
                'seller:id,name,status',
                'reviews.manager:id,name',
            ])
            ->firstOrFail();
    }

    public function review(
        Listing $listing,
        User $manager,
        ListingVerificationAction $action,
        ?string $reason = null,
    ): ListingReview {
        return DB::transaction(function () use ($listing, $manager, $action, $reason) {
            $lockedListing = Listing::query()
                ->lockForUpdate()
                ->findOrFail($listing->id);

            $lockedHub = Hub::query()
                ->lockForUpdate()
                ->find($lockedListing->hub_id);

            $assignment = HubManager::query()
                ->where('hub_id', $lockedListing->hub_id)
                ->where('user_id', $manager->id)
                ->where('assignment_status', 'ACTIVE')
                ->lockForUpdate()
                ->first();

            if (! $assignment || $lockedHub?->status !== 'ACTIVE') {
                throw new AuthorizationException;
            }

            // Pengelola tidak boleh memverifikasi listing miliknya sendiri.
            if ($lockedListing->user_id === $manager->id) {
                throw new AuthorizationException;
            }

            if ($lockedListing->review_status !== Listing::REVIEW_PENDING) {
                throw ValidationException::withMessages([
                    'action' => __('listing-verification.validation.not_pending', [], 'id'),
                ]);
            }

            if ($action === ListingVerificationAction::Reject && blank($reason)) {
                throw ValidationException::withMessages([
                    'reason' => __('listing-verification.validation.reason_required', [], 'id'),
                ]);
            }

            $previousStatus = $lockedListing->review_status;
            $lockedListing->update(['review_status' => $action->value]);

            return ListingReview::create([
                'listing_id' => $lockedListing->id,
                'action' => $action,
                'reason' => $action === ListingVerificationAction::Reject ? trim((string) $reason) : null,
                'manager_id' => $manager->id,
                'previous_status' => $previousStatus,
            ]);
        });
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
