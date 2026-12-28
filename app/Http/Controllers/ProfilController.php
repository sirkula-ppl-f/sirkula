<?php

namespace App\Http\Controllers;

use App\Models\Region;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfilController extends Controller
{
    public function show(?User $user = null): View
    {
        $user ??= auth()->user();

        abort_unless($user->isActive(), 404);

        $user->load('region');

        $approvedHubs = $user->hubMemberships()
            ->where('status', 'APPROVED')
            ->whereHas('hub', fn ($query) => $query->where('status', 'ACTIVE'))
            ->with('hub')
            ->get()
            ->pluck('hub')
            ->sortBy('name')
            ->values();

        $listings = $user->listings()
            ->purchasable()
            ->latest()
            ->get();

        return view('profil.show', compact('user', 'approvedHubs', 'listings'));
    }

    public function edit(): View
    {
        $user = auth()->user();
        $regions = Region::orderBy('name')->get();

        return view('profil.edit', compact('user', 'regions'));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'region_id' => ['required', 'integer', 'exists:regions,id'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->update($validated);

        return redirect()
            ->route('profil.edit')
            ->with('success', 'Profil berhasil diperbarui.');
    }
}
