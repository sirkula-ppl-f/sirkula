<?php

namespace App\Http\Controllers;

use App\Models\Hub;
use App\Models\Region;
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
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $regionId = ctype_digit((string) $request->query('region_id')) ? (int) $request->query('region_id') : null;

        $hubsQuery = Hub::query()
            ->active()
            ->with([
                'region:id,name',
                'memberships' => fn ($query) => $query->where('user_id', $user->id),
            ]);

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $hubsQuery->whereRaw("name LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
        }

        if ($regionId !== null) {
            $childIds = Region::query()->where('parent_id', $regionId)->pluck('id')->all();
            $hubsQuery->whereIn('region_id', [$regionId, ...$childIds]);
        }

        if ($user->region_id !== null) {
            // Utamakan Hub di wilayah profil pengguna pada urutan teratas tanpa memblokir Hub wilayah lain.
            $hubsQuery->orderByRaw('CASE WHEN region_id = ? THEN 0 ELSE 1 END', [(int) $user->region_id]);
        }

        $hubs = $hubsQuery
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $myMemberships = $user->hubMemberships()
            ->with(['hub:id,name,type,region_id,status', 'hub.region:id,name'])
            ->latest('requested_at')
            ->latest('id')
            ->get();

        $regions = Region::query()->orderBy('name')->get(['id', 'name']);

        return view('hub-memberships.index', compact('hubs', 'myMemberships', 'regions', 'search', 'regionId', 'user'));
    }

    public function store(Request $request, Hub $hub): RedirectResponse
    {
        $this->memberships->request($request->user(), $hub);

        return redirect()
            ->route('hub-memberships.index')
            ->with('status', __('hub-membership.flash.requested', [], 'id'));
    }
}
