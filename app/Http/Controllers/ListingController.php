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
use App\Services\ReferencePriceService;
use App\Support\IndonesianFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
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

        // Foto diolah (decode + re-encode) lebih dulu, sebelum data atau foto lama disentuh.
        // Kalau ada berkas yang gagal diolah, update dibatalkan tanpa mengubah apa pun.
        $fotoBaru = $request->hasFile('fotos') ? $this->olahFoto($request->file('fotos')) : null;

        $fotoLama = [];
        $fotoDitulis = [];

        try {
            DB::transaction(function () use ($request, $listing, $fotoBaru, &$fotoLama, &$fotoDitulis) {
                $daurUlang = $listing->listing_type === 'RECYCLABLE';
                $upcycle = $listing->listing_type === ListingType::Upcycle->value;

                $listing->update([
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
                    'review_status' => $request->action === 'draft' ? 'DRAFT' : 'PENDING_REVIEW',
                ]);

                // Kalau ada foto baru, semua foto lama diganti
                if ($fotoBaru !== null) {
                    $fotoLama = $listing->images()->pluck('path_foto')->all();
                    $listing->images()->delete();
                    $fotoDitulis = $this->simpanFoto($listing, $fotoBaru);
                }
            });
        } catch (Throwable $e) {
            // Transaksi dibatalkan: foto lama utuh, berkas baru yang sempat tertulis dibuang.
            Storage::disk('public')->delete($fotoDitulis);

            throw $e;
        }

        // Berkas lama baru dihapus setelah data baru pasti tersimpan.
        Storage::disk('public')->delete($fotoLama);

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

        // Foto diolah lebih dulu: berkas yang gagal diolah menghentikan proses sebelum ada data tersimpan.
        $fotoBaru = $this->olahFoto($request->file('fotos', []));
        $fotoDitulis = [];

        try {
            DB::transaction(function () use ($request, $statusListing, $fotoBaru, &$fotoDitulis) {
                $daurUlang = $request->tipe === 'RECYCLABLE';
                $upcycle = $request->tipe === ListingType::Upcycle->value;

                $listing = Listing::create([
                    'user_id' => Auth::id(),
                    'listing_type' => $request->tipe,
                    'title' => $request->judul,
                    'category_id' => $request->kategori_id,
                    'item_condition' => $request->kondisi,
                    'price' => $request->harga,
                    'stock' => $request->stok,
                    'sale_unit' => $daurUlang ? 'LOT' : 'ITEM',
                    'material_id' => $daurUlang ? $request->material_id : null,
                    'weight_per_lot_kg' => $daurUlang ? $request->berat_per_lot : null,
                    'storefront_id' => $upcycle ? $request->storefront_id : null,
                    'hub_id' => $request->hub_id,
                    'region_id' => $request->wilayah_id,
                    'description' => $request->deskripsi,
                    'review_status' => $statusListing,
                ]);

                $fotoDitulis = $this->simpanFoto($listing, $fotoBaru);
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete($fotoDitulis);

            throw $e;
        }

        $pesanSukses = $statusListing === 'DRAFT'
            ? 'Listing berhasil disimpan sebagai draf.'
            : 'Listing berhasil dibuat dan sedang menunggu verifikasi Hub.';

        return redirect()->route('listings.create')->with('success', $pesanSukses);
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

    /**
     * Decode dan re-encode setiap berkas (metadata lokasi/EXIF ikut terhapus) tanpa menulis apa pun.
     * Berkas yang lolos validasi tetapi tidak bisa didecode menjadi error validasi pada fotos.{n}.
     *
     * @param  array<int, UploadedFile>  $files
     * @return list<string> isi JPEG hasil olah
     *
     * @throws ValidationException
     */
    private function olahFoto(array $files): array
    {
        $manager = ImageManager::usingDriver(Driver::class);
        $hasil = [];

        foreach (array_values($files) as $index => $file) {
            try {
                $hasil[] = (string) $manager->decode($file)->encodeUsingFormat(Format::JPEG, quality: 90);
            } catch (Throwable) {
                throw ValidationException::withMessages([
                    "fotos.$index" => 'Foto ke-'.($index + 1).' tidak dapat diproses. Pastikan berkas adalah gambar JPEG/PNG yang valid.',
                ]);
            }
        }

        return $hasil;
    }

    /**
     * Tulis hasil olah ke disk dan catat di tabel foto.
     * Bila gagal di tengah jalan, berkas yang sudah tertulis dihapus sebelum error dilempar lagi.
     *
     * @param  list<string>  $hasilOlah
     * @return list<string> path yang ditulis (dipakai untuk membersihkan bila langkah setelahnya gagal)
     */
    private function simpanFoto(Listing $listing, array $hasilOlah): array
    {
        $paths = [];

        try {
            foreach ($hasilOlah as $index => $encoded) {
                $path = 'listings/'.Str::random(40).'.jpg';

                Storage::disk('public')->put($path, $encoded);
                $paths[] = $path;

                $listing->images()->create([
                    'path_foto' => $path,
                    'is_primary' => $index === 0,
                ]);
            }
        } catch (Throwable $e) {
            Storage::disk('public')->delete($paths);

            throw $e;
        }

        return $paths;
    }
}
