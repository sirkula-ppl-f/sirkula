<?php

namespace App\Http\Controllers;

use App\Enums\HubMembershipStatus;
use App\Enums\ItemCondition;
use App\Enums\ListingModerationStatus;
use App\Enums\ListingType;
use App\Http\Requests\StoreListingRequest;
use App\Http\Requests\UpdateListingRequest;
use App\Models\Category;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\HubMembership;
use App\Models\Listing;
use App\Models\Material;
use App\Models\Region;
use App\Notifications\ListingSubmittedForReviewNotification;
use App\Rules\ActiveCategoryForType;
use App\Rules\ActiveMaterial;
use App\Services\ListingPhotoService;
use App\Services\ReferencePriceService;
use App\Support\IndonesianFormat;
use App\Support\NotificationSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Throwable;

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
            // Disetujui hub tetapi dinonaktifkan admin (PBI-06): tidak tampil di katalog.
            $listing->moderation_status === ListingModerationStatus::Hidden => 'nonaktif',
            default => 'tayang',
        };
    }

    public function edit(Listing $listing, ReferencePriceService $referencePriceService)
    {
        $this->pastikanBisaDiubah($listing);

        $initialReferencePrice = null;
        if ($listing->listing_type === ListingType::Recyclable->value && $listing->material_id && $listing->region_id) {
            $material = Material::query()->active()->find($listing->material_id);
            $wilayah = Region::find($listing->region_id);
            $harga = ($material && $wilayah) ? $referencePriceService->latestFor($material, $wilayah) : null;

            $initialReferencePrice = $harga === null
                ? [
                    'available' => false,
                    'message' => 'Belum ada harga acuan untuk material dan wilayah ini.',
                ]
                : [
                    'available' => true,
                    'material' => $material->name,
                    'region' => $harga->region?->name,
                    'price_per_kg' => $harga->price_per_kg,
                    'price_label' => IndonesianFormat::pricePerKg($harga->price_per_kg),
                    'effective_date' => IndonesianFormat::date($harga->effective_date),
                    'source' => $harga->source,
                ];
        }

        return view('listings.create', array_merge(
            $this->dataFormListing(),
            [
                'listing' => $listing,
                'initialReferencePrice' => $initialReferencePrice,
            ]
        ));
    }

    public function update(
        UpdateListingRequest $request,
        Listing $listing,
        ListingPhotoService $photoService
    ) {
        $this->pastikanBisaDiubah($listing);

        $fotoBaru = $request->hasFile('fotos')
            ? $photoService->olahFoto($request->file('fotos'))
            : null;

        $fotoLama = [];
        $fotoDitulis = [];

        try {
            DB::transaction(function () use (
                $request,
                $listing,
                $fotoBaru,
                &$fotoLama,
                &$fotoDitulis,
                $photoService
            ) {
                $listing->update($this->dataListing($request, $listing));

                if ($fotoBaru !== null) {
                    $fotoLama = $listing->images()->pluck('path_foto')->all();
                    $listing->images()->delete();

                    $fotoDitulis = $photoService->simpanFoto($listing, $fotoBaru);
                }
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete($fotoDitulis);

            throw $e;
        }

        Storage::disk('public')->delete($fotoLama);

        if ($listing->fresh()->review_status === 'PENDING_REVIEW') {
            $this->beritahuPengelolaHub($listing);
        }

        return redirect()->route('listings.index')->with('status', 'Listing diperbarui.');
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

        $kesalahan = $this->kesalahanDataMaster($listing);

        if ($kesalahan->isNotEmpty()) {
            return redirect()->route('listings.edit', $listing)->withErrors($kesalahan);
        }

        $listing->update(['review_status' => 'PENDING_REVIEW']);
        $this->beritahuPengelolaHub($listing);

        return redirect()->route('listings.index')->with('status', 'Listing diajukan ke Hub.');
    }

    /**
     * Kategori draf harus masih aktif dan berlaku untuk tipenya; material (khusus daur ulang) harus
     * masih aktif (PBI-04). Data master bisa dinonaktifkan admin setelah draf disimpan.
     */
    private function kesalahanDataMaster(Listing $listing): MessageBag
    {
        // listing_type nullable di database; fallback sama dengan StoreListingRequest::tipeListing().
        $tipe = ListingType::tryFrom((string) $listing->listing_type) ?? ListingType::Preloved;

        $aturan = ['kategori_id' => ['bail', 'required', new ActiveCategoryForType($tipe)]];

        if ($tipe === ListingType::Recyclable) {
            $aturan['material_id'] = ['bail', 'required', new ActiveMaterial];
        }

        return Validator::make(
            ['kategori_id' => $listing->category_id, 'material_id' => $listing->material_id],
            $aturan,
            [],
            ['kategori_id' => 'kategori', 'material_id' => 'jenis material'],
        )->errors();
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

        $pendingHubRegionIds = Hub::active()
            ->whereHas('memberships', fn ($query) => $query
                ->where('user_id', Auth::id())
                ->where('status', HubMembershipStatus::Pending->value))
            ->distinct()
            ->pluck('region_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $activeHubRegionIds = Hub::active()
            ->distinct()
            ->pluck('region_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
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
            'pendingHubRegionIds' => $pendingHubRegionIds,
            'activeHubRegionIds' => $activeHubRegionIds,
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
        $upcycle = $tipeListing === ListingType::Upcycle->value;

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

    public function store(
        StoreListingRequest $request,
        ListingPhotoService $photoService
    ) {
        $statusListing = $request->action === 'draft' ? 'DRAFT' : 'PENDING_REVIEW';

        $fotoBaru = $photoService->olahFoto($request->file('fotos', []));
        $fotoDitulis = [];

        $listing = null;

        try {
            DB::transaction(function () use (
                $request,
                $fotoBaru,
                &$fotoDitulis,
                &$listing,
                $photoService
            ) {
                $listing = Listing::create($this->dataListing($request));

                $fotoDitulis = $photoService->simpanFoto($listing, $fotoBaru);
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete($fotoDitulis);

            throw $e;
        }

        if ($statusListing === 'PENDING_REVIEW' && $listing !== null) {
            $this->beritahuPengelolaHub($listing);
        }

        $pesanSukses = $statusListing === 'DRAFT'
            ? 'Listing berhasil disimpan sebagai draf.'
            : 'Listing berhasil dibuat dan sedang menunggu verifikasi Hub.';

        return redirect()->route('listings.index')->with('status', $pesanSukses);
    }

    private function beritahuPengelolaHub(Listing $listing): void
    {
        if ($listing->hub_id === null) {
            return;
        }

        $dedupeSuffix = (string) Str::uuid();
        $managers = HubManager::query()
            ->active()
            ->where('hub_id', $listing->hub_id)
            ->where('user_id', '!=', $listing->user_id)
            ->with('user')
            ->get();

        foreach ($managers as $assignment) {
            if ($assignment->user !== null) {
                NotificationSender::send(
                    $assignment->user,
                    new ListingSubmittedForReviewNotification($listing, $dedupeSuffix),
                );
            }
        }
    }

    /**
     * Harga acuan terbaru (FR-008) untuk material + wilayah yang sedang dipilih di form listing.
     * Hanya informatif: tidak mengubah harga yang ditetapkan penjual.
     */
    public function hargaAcuan(Request $request, ReferencePriceService $service): JsonResponse
    {
        $material = Material::query()->active()->find((int) $request->query('material_id'));
        $wilayah = Region::find((int) $request->query('wilayah_id'));

        $harga = ($material && $wilayah) ? $service->latestFor($material, $wilayah) : null;

        if ($harga === null) {
            return response()->json([
                'available' => false,
                'message' => 'Belum ada harga acuan untuk material dan wilayah ini.',
            ]);
        }

        return response()->json([
            'available' => true,
            'material' => $material->name,
            'region' => $harga->region?->name,
            'price_per_kg' => $harga->price_per_kg,
            'price_label' => IndonesianFormat::pricePerKg($harga->price_per_kg),
            'effective_date' => IndonesianFormat::date($harga->effective_date),
            'source' => $harga->source,
        ]);
    }
}
