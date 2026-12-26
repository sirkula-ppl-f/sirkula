<?php

namespace App\Http\Controllers\Manager;

use App\Enums\ListingVerificationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\VerifyListingRequest;
use App\Models\Listing;
use App\Services\ListingVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ListingVerificationController extends Controller
{
    public function __construct(
        private ListingVerificationService $verification,
    ) {}

    public function index(Request $request): View
    {
        $listings = $this->verification->pendingForManager($request->user());

        return view('manager.listing-verification.index', compact('listings'));
    }

    public function show(Request $request, Listing $listing): View
    {
        $listing = $this->verification->detailForManager($request->user(), $listing);
        $revisionToken = $this->verification->revisionToken($listing);

        return view('manager.listing-verification.show', compact('listing', 'revisionToken'));
    }

    public function update(
        VerifyListingRequest $request,
        Listing $listing,
    ): RedirectResponse {
        $action = ListingVerificationAction::from($request->validated('action'));

        $this->verification->review(
            $listing,
            $request->user(),
            $action,
            $request->validated('revision_token'),
            $request->validated('reason'),
        );

        return redirect()
            ->route('manager.listing-verification.index')
            ->with('status', __('listing-verification.flash.reviewed', [
                'action' => $action->label(),
            ], 'id'));
    }
}
