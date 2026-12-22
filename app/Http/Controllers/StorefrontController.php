<?php

namespace App\Http\Controllers;

use App\Http\Requests\Storefront\SaveStorefrontRequest;
use App\Models\Region;
use App\Models\Storefront;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * PBI-09: etalase UMKM/pengrajin upcycle (FR-009).
 * Satu etalase per akun. Halaman publik hanya menampilkan produk upcycle
 * milik etalase yang sudah disetujui hub.
 */
class StorefrontController extends Controller
{
    /** Form buat etalase (belum punya) atau ubah etalase (sudah punya). */
    public function edit(Request $request): View
    {
        return view('storefronts.edit', [
            'storefront' => $request->user()->storefront,
            'regions' => Region::orderBy('name')->get(),
        ]);
    }

    public function store(SaveStorefrontRequest $request): RedirectResponse
    {
        if ($request->user()->storefront()->exists()) {
            return redirect()->route('storefront.edit')->with('error', 'Kamu sudah memiliki etalase. Ubah etalase yang ada.');
        }

        $request->user()->storefront()->create($this->data($request));

        return redirect()->route('storefront.edit')->with('success', 'Etalase berhasil dibuat.');
    }

    public function update(SaveStorefrontRequest $request): RedirectResponse
    {
        $storefront = $request->user()->storefront;

        abort_if($storefront === null, 404);

        $storefront->update($this->data($request));

        return redirect()->route('storefront.edit')->with('success', 'Etalase berhasil diperbarui.');
    }

    /** Halaman etalase publik (tanpa login). */
    public function show(string $slug): View
    {
        $storefront = Storefront::query()
            ->where('slug', $slug)
            ->with(['region', 'owner'])
            ->firstOrFail();

        // Etalase milik akun yang ditangguhkan tidak ditampilkan.
        abort_unless($storefront->owner?->isActive(), 404);

        $listings = $storefront->publicListings()
            ->with(['category', 'region', 'hub', 'images'])
            ->latest()
            ->paginate(12);

        return view('storefronts.show', compact('storefront', 'listings'));
    }

    /**
     * @return array{name: string, slug: string, story: string, region_id: int|string}
     */
    private function data(SaveStorefrontRequest $request): array
    {
        return [
            'name' => $request->nama,
            'slug' => $request->slug,
            'story' => $request->cerita,
            'region_id' => $request->wilayah_id,
        ];
    }
}
