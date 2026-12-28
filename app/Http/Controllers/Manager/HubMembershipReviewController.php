<?php

namespace App\Http\Controllers\Manager;

use App\Enums\HubMembershipStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewHubMembershipRequest;
use App\Models\HubManager;
use App\Models\HubMembership;
use App\Services\HubMembershipService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HubMembershipReviewController extends Controller
{
    public function __construct(
        private HubMembershipService $memberships,
    ) {}

    public function index(Request $request): View
    {
        $managedHubIds = HubManager::query()
            ->active()
            ->where('user_id', $request->user()->id)
            ->whereHas('hub', fn ($query) => $query->active())
            ->pluck('hub_id');

        if ($managedHubIds->isEmpty()) {
            throw new AuthorizationException;
        }

        $memberships = HubMembership::query()
            ->whereIn('hub_id', $managedHubIds)
            ->where('user_id', '!=', $request->user()->id)
            ->where('status', HubMembershipStatus::Pending->value)
            ->with(['hub:id,name', 'user:id,name,region_id', 'user.region:id,name'])
            ->oldest('requested_at')
            ->paginate(15);

        $reviewedMemberships = HubMembership::query()
            ->whereIn('hub_id', $managedHubIds)
            ->whereIn('status', [
                HubMembershipStatus::Approved->value,
                HubMembershipStatus::Rejected->value,
            ])
            ->with(['hub:id,name', 'user:id,name', 'reviewer:id,name'])
            ->latest('reviewed_at')
            ->latest('id')
            ->limit(15)
            ->get();

        return view('manager.hub-memberships.index', compact('memberships', 'reviewedMemberships'));
    }

    public function update(
        ReviewHubMembershipRequest $request,
        HubMembership $membership,
    ): RedirectResponse {
        $decision = HubMembershipStatus::from($request->validated('decision'));

        $this->memberships->review(
            $request->user(),
            $membership,
            $decision,
            $request->validated('reason'),
        );

        return redirect()
            ->route('manager.hub-memberships.index')
            ->with('status', __('hub-membership.flash.reviewed', [
                'status' => $decision->label(),
            ], 'id'));
    }
}
