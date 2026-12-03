<?php

namespace App\Http\Controllers;

use App\Models\Hub;
use App\Services\HubMembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HubMembershipController extends Controller
{
    public function __construct(
        private HubMembershipService $memberships,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $hubs = Hub::query()
            ->active()
            ->when(
                $user->region_id !== null,
                fn ($query) => $query->where('region_id', $user->region_id),
                fn ($query) => $query->whereRaw('1 = 0'),
            )
            ->with([
                'region:id,name',
                'memberships' => fn ($query) => $query->where('user_id', $user->id),
            ])
            ->orderBy('name')
            ->paginate(12);

        return view('hub-memberships.index', compact('hubs', 'user'));
    }

    public function store(Request $request, Hub $hub): RedirectResponse
    {
        $this->memberships->request($request->user(), $hub);

        return redirect()
            ->route('hub-memberships.index')
            ->with('success', __('hub-membership.flash.requested', [], 'id'));
    }
}
