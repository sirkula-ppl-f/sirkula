<?php

namespace App\Services;

use App\Enums\HubMembershipStatus;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\HubMembership;
use App\Models\User;
use App\Notifications\HubMembershipApprovedNotification;
use App\Notifications\HubMembershipRejectedNotification;
use App\Support\NotificationSender;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HubMembershipService
{
    /**
     * Warga bebas memilih Hub aktif mana pun tanpa dikunci ke wilayah profil (FR-006).
     */
    public function request(User $user, Hub $hub): HubMembership
    {
        return DB::transaction(function () use ($user, $hub) {
            $lockedHub = Hub::query()->lockForUpdate()->findOrFail($hub->id);
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($lockedHub->status !== 'ACTIVE') {
                throw ValidationException::withMessages([
                    'hub' => __('hub-membership.validation.inactive_hub', [], 'id'),
                ]);
            }

            $membership = HubMembership::query()
                ->where('hub_id', $lockedHub->id)
                ->where('user_id', $lockedUser->id)
                ->lockForUpdate()
                ->first();

            if ($membership?->status === HubMembershipStatus::Pending) {
                throw ValidationException::withMessages([
                    'hub' => __('hub-membership.validation.already_pending', [], 'id'),
                ]);
            }

            if ($membership?->status === HubMembershipStatus::Approved) {
                throw ValidationException::withMessages([
                    'hub' => __('hub-membership.validation.already_approved', [], 'id'),
                ]);
            }

            $attributes = [
                'status' => HubMembershipStatus::Pending,
                'requested_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_reason' => null,
            ];

            if ($membership) {
                $membership->update($attributes);

                return $membership->refresh();
            }

            return HubMembership::create([
                'hub_id' => $lockedHub->id,
                'user_id' => $lockedUser->id,
                ...$attributes,
            ]);
        });
    }

    public function review(
        User $manager,
        HubMembership $membership,
        HubMembershipStatus $decision,
        ?string $reason = null,
    ): HubMembership {
        if (! in_array($decision, [HubMembershipStatus::Approved, HubMembershipStatus::Rejected], true)) {
            throw ValidationException::withMessages([
                'decision' => __('hub-membership.validation.invalid_decision', [], 'id'),
            ]);
        }

        return DB::transaction(function () use ($manager, $membership, $decision, $reason) {
            $lockedMembership = HubMembership::query()
                ->lockForUpdate()
                ->findOrFail($membership->id);

            $lockedHub = Hub::query()
                ->lockForUpdate()
                ->find($lockedMembership->hub_id);

            $assignment = HubManager::query()
                ->where('hub_id', $lockedMembership->hub_id)
                ->where('user_id', $manager->id)
                ->where('assignment_status', 'ACTIVE')
                ->lockForUpdate()
                ->first();

            if (! $assignment || $lockedHub?->status !== 'ACTIVE') {
                throw new AuthorizationException;
            }

            // Pengelola tidak boleh meninjau pengajuan keanggotaannya sendiri.
            if ($lockedMembership->user_id === $manager->id) {
                throw new AuthorizationException;
            }

            if ($lockedMembership->status !== HubMembershipStatus::Pending) {
                throw ValidationException::withMessages([
                    'decision' => __('hub-membership.validation.not_pending', [], 'id'),
                ]);
            }

            if ($decision === HubMembershipStatus::Rejected && blank($reason)) {
                throw ValidationException::withMessages([
                    'reason' => __('hub-membership.validation.reason_required', [], 'id'),
                ]);
            }

            $trimmedReason = filled($reason) ? trim((string) $reason) : null;

            $lockedMembership->update([
                'status' => $decision,
                'reviewed_by' => $manager->id,
                'reviewed_at' => now(),
                'review_reason' => $trimmedReason,
            ]);

            $dedupeSuffix = (string) Str::uuid();

            NotificationSender::send(
                $lockedMembership->user,
                $decision === HubMembershipStatus::Approved
                    ? new HubMembershipApprovedNotification($lockedHub, $trimmedReason, $dedupeSuffix)
                    : new HubMembershipRejectedNotification($lockedHub, $trimmedReason, $dedupeSuffix),
            );

            return $lockedMembership->refresh();
        });
    }
}
