<?php

namespace App\Http\Controllers;

use App\Enums\HubMembershipStatus;
use App\Enums\ItemCondition;
use App\Enums\ListingType;
use App\Http\Requests\StoreListingRequest;
use App\Http\Requests\UpdateListingRequest;
use App\Models\Category;
use App\Models\Hub;
use App\Models\HubMembership;
use App\Models\Listing;
use App\Models\Material;
use App\Models\Region;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

class ListingController extends Controller
{
    public function index()
    {
        $semua = Listing::where('user_id', Auth::id())
            ->with('reviews')
            ->latest('updated_at')
            ->get()
            ->each(fn (Listing $l) => $l->tab = $this->tentukanTab($l));

        $filter = (string) request('status');
        $listings = $filter ? $semua->where('tab', $filter) : $semua;
        $jumlah = $semua->countBy('tab');
        $total = $semua->count();
        $namaHub = Hub::pluck('name', 'id');

        return view('listings.index', compact('listings', 'filter', 'jumlah', 'total', 'namaHub'));
    }

    private function tentukanTab(Listing $listing): string
    {
        return match (true) {
            $listing->publish_status === 'ARCHIVED' => 'arsip',
            $listing->review_status === 'DRAFT' => 'draf',
            $listing->review_status === 'PENDING_REVIEW' => 'menunggu',
            $listing->review_status === 'REJECTED' => 'ditolak',
            default => 'tayang',
        };
    }

    public function edit(Listing $listing)
    {
        $this->pastikanBisaDiubah($listing);

        return view('listings.create', array_merge(
            $this->dataFormListing(),
            ['listing' => $listing]
        ));
    }

    public function update(UpdateListingRequest $request, Listing $listing)
    {
        $this->pastikanBisaDiubah($listing);

        $listing->update(
            $this->dataListing($request, $listing)
        );

        // Kalau ada foto baru, semua foto lama diganti
        if ($request->hasFile('fotos')) {
            $this->gantiFoto($listing, $request->file('fotos'));
        }

        return redirect()->route('listings.index')->with('status', 'Listing diperbarui.');
    }

    private function gantiFoto(Listing $listing, array $files): void
    {
        $lama = $listing->images()->pluck('path_foto')->all();

        $listing->images()->delete();

        $this->simpanFoto($listing, $files);

        Storage::disk('public')->delete($lama);
    }

    public function ajukan(Listing $listing)
    {
        abort_unless($listing->user_id === Auth::id() && $listing->review_status === 'DRAFT'
            && $listing->publish_status !== 'ARCHIVED', 403);

        if (! Hub::active()->whereKey($listing->hub_id)->exists()) {
            return redirect()->route('listings.edit', $listing)->with('status', 'Hub tidak aktif, pilih Hub lain.');
        }

        $hasApprovedMembership = HubMembership::query()
            ->where('hub_id', $listing->hub_id)
            ->where('user_id', Auth::id())
            ->where('status', HubMembershipStatus::Approved->value)
            ->exists();

        if (! $hasApprovedMembership) {
            return redirect()
                ->route('listings.edit', $listing)
                ->withErrors(['hub_id' => __('hub-membership.validation.approved_required', [], 'id')]);
        }

        $listing->update(['review_status' => 'PENDING_REVIEW']);

        return redirect()->route('listings.index')->with('status', 'Listing diajukan ke Hub.');
    }

    public function archive(Listing $listing)
    {
        abort_unless($listing->user_id === Auth::id(), 403);
        $listing->update(['publish_status' => 'ARCHIVED']);

        return redirect()->route('listings.index')->with('status', 'Listing diarsipkan.');
    }

    private function pastikanBisaDiubah(Listing $listing): void
    {
        abort_unless(
            $listing->user_id === Auth::id()
            && in_array($listing->review_status, ['DRAFT', 'REJECTED', 'APPROVED'])
            && $listing->publish_status !== 'ARCHIVED',
            403
        );
    }

    public function create()
    {
        return view('listings.create', $this->dataFormListing());
    }

    private function dataFormListing(): array
    {
        $types = StoreListingRequest::tipeTersedia();

        $hubs = Hub::active()
            ->whereHas('memberships', fn ($query) => $query
                ->where('user_id', Auth::id())
                ->where('status', HubMembershipStatus::Approved->value))
            ->orderBy('name')
            ->get(['id', 'name', 'region_id']);

        $categories = Category::query()
            ->active()
            ->whereHas('categoryListingTypes', fn ($q) => $q->whereIn('listing_type', array_map(
                fn ($t) => $t->value,
                $types
            ))
            )
            ->with('categoryListingTypes')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'types' => $c->listingTypes()
                    ->map(fn (ListingType $t) => $t->value)
                    ->values()
                    ->all(),
            ]);

        return [
            'hubs' => $hubs,
            'categories' => $categories,
            'materials' => Material::query()->active()->orderBy('name')->get(['id', 'name']),
            'regions' => Region::orderBy('name')->get(),
            'conditions' => ItemCondition::cases(),
            'types' => $types,
            'storefront' => Auth::user()->storefront,
        ];
    }

    private function dataListing(
        StoreListingRequest|UpdateListingRequest $request,
        ?Listing $listing = null
    ): array {
        $tipeListing = $listing?->listing_type ?? $request->tipe;
        $daurUlang = $tipeListing === 'RECYCLABLE';
        $upcycle = $request->tipe === ListingType::Upcycle->value;

        $data = [
            'title' => $request->judul,
            'category_id' => $request->kategori_id,
            'item_condition' => $request->kondisi,
            'price' => $request->harga,
            'stock' => $request->stok,
            'material_id' => $daurUlang ? $request->material_id : null,
            'weight_per_lot_kg' => $daurUlang ? $request->berat_per_lot : null,
            'storefront_id' => $upcycle ? $request->storefront_id : null,
            'hub_id' => $request->hub_id,
            'region_id' => $request->wilayah_id,
            'description' => $request->deskripsi,
            'review_status' => $request->action === 'draft'
                ? 'DRAFT'
                : 'PENDING_REVIEW',
        ];

        if ($listing === null) {
            $data['user_id'] = Auth::id();
            $data['listing_type'] = $request->tipe;
            $data['sale_unit'] = $daurUlang ? 'LOT' : 'ITEM';
        }

        return $data;
    }

    public function store(StoreListingRequest $request)
    {
        $statusListing = $request->action === 'draft' ? 'DRAFT' : 'PENDING_REVIEW';

        DB::transaction(function () use ($request) {
            $listing = Listing::create(
                $this->dataListing($request)
            );

            $this->simpanFoto($listing, $request->file('fotos', []));
        });

        $pesanSukses = $statusListing === 'DRAFT'
            ? 'Listing berhasil disimpan sebagai draf.'
            : 'Listing berhasil dibuat dan sedang menunggu verifikasi Hub.';

        return redirect()->route('listings.create')->with('success', $pesanSukses);
    }

    private function simpanFoto(Listing $listing, array $files): void
    {
        $manager = ImageManager::usingDriver(Driver::class);

        foreach ($files as $index => $file) {
            $path = 'listings/'.Str::random(40).'.jpg';

            // Re-encode: metadata lokasi (EXIF) ikut terhapus
            $encoded = $manager->decode($file)
                ->encodeUsingFormat(Format::JPEG, quality: 90);

            Storage::disk('public')->put($path, (string) $encoded);

            $listing->images()->create([
                'path_foto' => $path,
                'is_primary' => $index === 0,
            ]);
        }
    }
}
