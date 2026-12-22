<?php

namespace App\Services;

use App\Enums\ListingModerationAction;
use App\Enums\ListingModerationStatus;
use App\Enums\ListingType;
use App\Models\Category;
use App\Models\Hub;
use App\Models\Listing;
use App\Models\ListingModeration;
use App\Models\OrderItem;
use App\Models\Region;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Bacaan halaman admin moderasi listing (PBI-06, FR-020/FR-021): daftar listing, detail, riwayat, dan
 * pilihan filter. Hanya membaca; aksi moderasi ada di ListingModerationService.
 */
class ListingModerationQuery
{
    /**
     * Daftar listing untuk halaman admin: semua listing kecuali DRAFT, terbaru di atas. Relasi yang dipakai
     * tabel (termasuk isPurchasable()) dimuat sekaligus, jadi jumlah query tidak bergantung pada jumlah baris.
     *
     * @param  array{search?: ?string, type?: ?ListingType, category?: ?int, hub?: ?int, province?: ?int, review?: ?string, moderation?: ?ListingModerationStatus}  $filters
     * @return LengthAwarePaginator<int, Listing>
     */
    public function paginateForAdmin(array $filters = []): LengthAwarePaginator
    {
        $query = $this->moderatable()->with(['seller', 'hub', 'region', 'category', 'material']);

        $this->applyListingSearch($query, $filters['search'] ?? null);
        $this->whereEquals($query, 'listing_type', ($filters['type'] ?? null)?->value);
        $this->whereEquals($query, 'category_id', $filters['category'] ?? null);
        $this->whereEquals($query, 'hub_id', $filters['hub'] ?? null);
        $this->applyProvince($query, $filters['province'] ?? null);
        $this->whereEquals($query, 'review_status', $filters['review'] ?? null);
        $this->whereEquals($query, 'moderation_status', ($filters['moderation'] ?? null)?->value);

        return $query->orderByDesc($query->qualifyColumn('id'))
            ->paginate(ListingModerationService::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Muat relasi untuk halaman detail admin. Listing DRAFT dianggap tidak ada (404).
     *
     * @throws ModelNotFoundException
     */
    public function loadForAdmin(Listing $listing): Listing
    {
        if ($listing->review_status === Listing::REVIEW_DRAFT) {
            throw (new ModelNotFoundException)->setModel(Listing::class, [$listing->getKey()]);
        }

        return $listing->load(['seller', 'hub', 'region', 'category', 'material', 'images']);
    }

    /**
     * Riwayat moderasi satu listing beserta admin pelakunya, terbaru di atas.
     *
     * @return EloquentCollection<int, ListingModeration>
     */
    public function moderationHistory(Listing $listing): EloquentCollection
    {
        return $listing->moderations()->with('admin')->get();
    }

    /**
     * Jumlah pesanan (bukan item) yang memuat listing ini, dihitung dari order_items.listing_id. Informatif saja.
     */
    public function orderCount(Listing $listing): int
    {
        return OrderItem::query()
            ->where('listing_id', $listing->getKey())
            ->distinct()
            ->count('order_id');
    }

    /**
     * Semua riwayat moderasi untuk halaman admin, terbaru di atas.
     *
     * Tanggal filter dibaca sebagai tanggal WIB: dari pukul 00.00 WIB tanggal $from sampai sebelum
     * pukul 00.00 WIB hari setelah $until. created_at tersimpan dalam UTC.
     *
     * @param  array{action?: ?ListingModerationAction, search?: ?string, from?: ?string, until?: ?string}  $filters  tanggal 'Y-m-d'
     * @return LengthAwarePaginator<int, ListingModeration>
     */
    public function paginateModerations(array $filters = []): LengthAwarePaginator
    {
        $query = ListingModeration::query()->with(['listing', 'admin']);

        $this->whereEquals($query, 'action', ($filters['action'] ?? null)?->value);
        $this->applyModerationSearch($query, $filters['search'] ?? null);

        if (isset($filters['from'])) {
            $query->where($query->qualifyColumn('created_at'), '>=', $this->startOfWibDayInUtc($filters['from']));
        }

        if (isset($filters['until'])) {
            $query->where($query->qualifyColumn('created_at'), '<', $this->startOfWibDayInUtc($filters['until'], 1));
        }

        return $query->orderByDesc($query->qualifyColumn('created_at'))
            ->orderByDesc($query->qualifyColumn('id'))
            ->paginate(ListingModerationService::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Pilihan filter halaman daftar listing. Kategori nonaktif dan hub yang diarsipkan diberi tanda.
     *
     * @return array{categories: array<int, string>, hubs: array<int, string>, provinces: array<int, string>}
     */
    public function filterOptions(): array
    {
        return [
            'categories' => $this->labelledOptions(
                Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'is_active']),
                fn (Category $category) => $category->is_active,
                'listing-moderation.admin.inactive_category_option',
            ),
            'hubs' => $this->labelledOptions(
                Hub::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'status']),
                fn (Hub $hub) => $hub->status === 'ACTIVE',
                'listing-moderation.admin.archived_hub_option',
            ),
            'provinces' => Region::query()->whereNull('parent_id')->orderBy('name')->orderBy('id')->pluck('name', 'id')->all(),
        ];
    }

    /**
     * Listing yang boleh dimoderasi dan tampil di halaman admin: semua kecuali DRAFT.
     *
     * @return Builder<Listing>
     */
    private function moderatable(): Builder
    {
        $query = Listing::query();

        return $query->where($query->qualifyColumn('review_status'), '!=', Listing::REVIEW_DRAFT);
    }

    /**
     * $column = $value. Filter yang tidak diisi (null) dilewati.
     */
    private function whereEquals(Builder $query, string $column, mixed $value): void
    {
        if ($value !== null) {
            $query->where($query->qualifyColumn($column), $value);
        }
    }

    /**
     * Judul memuat $term, atau ID listing sama dengan $term bila berupa angka. Kosong dilewati.
     */
    private function applyListingSearch(Builder $query, ?string $term): void
    {
        if ($term === null || $term === '') {
            return;
        }

        $query->where(function (Builder $q) use ($term) {
            $this->whereContains($q, 'title', $term);

            // Kata kunci berupa angka juga dicocokkan ke ID listing.
            if (ctype_digit($term)) {
                $q->orWhere($q->qualifyColumn('id'), (int) $term);
            }
        });
    }

    /**
     * Provinsi itu sendiri atau wilayah di bawahnya (kab/kota). null dilewati.
     */
    private function applyProvince(Builder $query, ?int $province): void
    {
        if ($province === null) {
            return;
        }

        $query->where(function (Builder $q) use ($province) {
            $q->where($q->qualifyColumn('region_id'), $province)
                ->orWhereIn($q->qualifyColumn('region_id'), Region::query()->select('id')->where('parent_id', $province));
        });
    }

    /**
     * Riwayat untuk listing yang judulnya memuat $term, atau ID listing sama dengan $term bila berupa angka.
     * Kosong dilewati.
     */
    private function applyModerationSearch(Builder $query, ?string $term): void
    {
        if ($term === null || $term === '') {
            return;
        }

        $matchingListings = Listing::query()->select('id');
        $this->whereContains($matchingListings, 'title', $term);

        $query->where(function (Builder $q) use ($matchingListings, $term) {
            $q->whereIn($q->qualifyColumn('listing_id'), $matchingListings);

            if (ctype_digit($term)) {
                $q->orWhere($q->qualifyColumn('listing_id'), (int) $term);
            }
        });
    }

    /**
     * id => nama. Data yang tidak aktif menurut $isActive diberi label lang $inactiveKey.
     *
     * @param  EloquentCollection<int, Category>|EloquentCollection<int, Hub>  $models
     * @param  Closure(Category|Hub): bool  $isActive
     * @return array<int, string>
     */
    private function labelledOptions(EloquentCollection $models, Closure $isActive, string $inactiveKey): array
    {
        return $models
            ->mapWithKeys(fn (Category|Hub $model) => [
                $model->id => $isActive($model) ? $model->name : __($inactiveKey, ['name' => $model->name]),
            ])
            ->all();
    }

    /**
     * $column memuat $term. Karakter %, _, dan ! di-escape supaya dicari sebagai huruf biasa.
     *
     * Disalin dari HandlesMasterData::searchName() (PBI-04), yang kolomnya terkunci ke "name".
     * ESCAPE '!' ditulis langsung di SQL karena backslash berperilaku beda di MySQL dan SQLite.
     */
    private function whereContains(Builder $query, string $column, string $term): void
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
        $wrapped = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));

        $query->whereRaw("{$wrapped} LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
    }

    /**
     * Awal hari $date ('Y-m-d') menurut WIB, ditambah $addDays hari, dalam UTC ('Y-m-d H:i:s').
     * Zona waktu WIB diambil dari ReferencePriceService::TIMEZONE (PBI-05), sama dengan IndonesianFormat.
     */
    private function startOfWibDayInUtc(string $date, int $addDays = 0): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, ReferencePriceService::TIMEZONE)
            ->addDays($addDays)
            ->utc()
            ->toDateTimeString();
    }
}
