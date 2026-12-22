<?php

namespace App\Services;

use App\Models\Material;
use App\Models\ReferencePrice;
use App\Models\Region;
use App\Support\TrendChart;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Bacaan harga acuan (PBI-05, FR-008) untuk halaman admin dan publik: riwayat, harga terbaru per pasangan,
 * data grafik tren, dan pilihan form/filter. Hanya membaca.
 *
 * "Hari ini" (WIB) dan harga terbaru satu pasangan tetap ditentukan ReferencePriceService (today(), latestFor()).
 */
class ReferencePriceQuery
{
    public const PER_PAGE = 15;

    public function __construct(private ReferencePriceService $prices) {}

    /**
     * Riwayat semua entri untuk halaman admin, terbaru di atas, termasuk entri terjadwal dan
     * entri material nonaktif. Atribut current_id ikut dimuat untuk label Berlaku/Riwayat.
     *
     * @param  array{material?: ?int, region?: ?int, from?: ?string, until?: ?string}  $filters  tanggal 'Y-m-d'
     * @return LengthAwarePaginator<int, ReferencePrice>
     */
    public function paginateHistory(array $filters = []): LengthAwarePaginator
    {
        $query = ReferencePrice::query()
            ->with(['material', 'region', 'publisher'])
            ->withCurrentId($this->prices->today()->toDateString());

        if (isset($filters['material'])) {
            $query->where($query->qualifyColumn('material_id'), $filters['material']);
        }

        if (isset($filters['region'])) {
            $query->where($query->qualifyColumn('region_id'), $filters['region']);
        }

        if (isset($filters['from'])) {
            $query->where($query->qualifyColumn('effective_date'), '>=', $filters['from']);
        }

        if (isset($filters['until'])) {
            $query->where($query->qualifyColumn('effective_date'), '<=', $filters['until']);
        }

        return $query->newestFirst()
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Harga terbaru per pasangan material + provinsi untuk halaman publik, urut nama material lalu
     * nama provinsi. Hanya material aktif, region provinsi, dan entri yang sudah berlaku hari ini (WIB).
     * Relasi material dan region dimuat sekaligus, jadi jumlah query tidak bergantung pada jumlah baris.
     *
     * @param  array{material?: ?int, region?: ?int}  $filters
     * @return LengthAwarePaginator<int, ReferencePrice>
     */
    public function paginateLatest(array $filters = []): LengthAwarePaginator
    {
        $table = (new ReferencePrice)->getTable();

        $query = ReferencePrice::query()
            ->select($table.'.*')
            ->join('materials', 'materials.id', '=', $table.'.material_id')
            ->join('regions', 'regions.id', '=', $table.'.region_id')
            ->where('materials.is_active', true)
            ->whereNull('regions.parent_id')
            ->latestPerPair($this->prices->today()->toDateString())
            ->with(['material', 'region']);

        if (isset($filters['material'])) {
            $query->where($table.'.material_id', $filters['material']);
        }

        if (isset($filters['region'])) {
            $query->where($table.'.region_id', $filters['region']);
        }

        return $query->orderBy('materials.name')
            ->orderBy('materials.id')
            ->orderBy('regions.name')
            ->orderBy('regions.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Harga terbaru untuk halaman publik. null bila material nonaktif, region bukan provinsi,
     * atau pasangan ini belum punya entri yang sudah berlaku (entri terjadwal tidak dihitung).
     */
    public function publicLatestFor(Material $material, Region $region): ?ReferencePrice
    {
        if (! $material->is_active || $region->parent_id !== null) {
            return null;
        }

        return $this->prices->latestFor($material, $region);
    }

    /**
     * Riwayat publik satu pasangan material + provinsi: semua entri yang sudah berlaku (termasuk koreksi
     * bertanggal sama), terbaru di atas. Atribut current_id ikut dimuat untuk label Berlaku/Riwayat.
     *
     * @return LengthAwarePaginator<int, ReferencePrice>
     */
    public function paginatePairHistory(Material $material, Region $region): LengthAwarePaginator
    {
        $today = $this->prices->today()->toDateString();
        $query = ReferencePrice::query();

        return $query->where($query->qualifyColumn('material_id'), $material->getKey())
            ->where($query->qualifyColumn('region_id'), $region->getKey())
            ->effectiveOn($today)
            ->withCurrentId($today)
            ->newestFirst()
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Data grafik tren satu pasangan: satu entri per tanggal berlaku (id terbesar di tanggal itu, sama
     * dengan aturan harga terbaru), paling banyak TrendChart::MAX_POINTS tanggal terakhir yang sudah
     * berlaku, urut kronologis (lama ke baru).
     *
     * @return EloquentCollection<int, ReferencePrice>
     */
    public function trendFor(Material $material, Region $region): EloquentCollection
    {
        $table = (new ReferencePrice)->getTable();
        $today = $this->prices->today()->toDateString();

        return ReferencePrice::query()
            ->whereIn('id', fn (QueryBuilder $latestPerDate) => $latestPerDate->from($table)
                ->selectRaw('max(id)')
                ->where('material_id', $material->getKey())
                ->where('region_id', $region->getKey())
                ->where('effective_date', '<=', $today)
                ->groupBy('effective_date'))
            ->orderByDesc('effective_date')
            ->limit(TrendChart::MAX_POINTS)
            ->get(['id', 'price_per_kg', 'effective_date'])
            ->reverse()
            ->values();
    }

    /**
     * Pilihan provinsi (region dengan parent_id null), urut nama.
     *
     * @return array<int, string> id => nama
     */
    public function provinceOptions(): array
    {
        return Region::query()->whereNull('parent_id')->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
    }

    /**
     * Pilihan material untuk form terbitkan: hanya material aktif.
     *
     * @return array<int, string> id => nama
     */
    public function activeMaterialOptions(): array
    {
        return Material::active()->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
    }

    /**
     * Pilihan material untuk filter riwayat admin: semua material, yang nonaktif diberi tanda.
     *
     * @return array<int, string> id => nama
     */
    public function materialFilterOptions(): array
    {
        return Material::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'is_active'])
            ->mapWithKeys(fn (Material $material) => [
                $material->id => $material->is_active
                    ? $material->name
                    : __('reference-prices.admin.inactive_material_option', ['name' => $material->name]),
            ])
            ->all();
    }

    /**
     * Harga yang sedang berlaku untuk pilihan di form terbitkan (misalnya old input setelah validasi gagal).
     * null bila material atau provinsi tidak dipilih atau tidak valid.
     *
     * @return array{material: Material, region: Region, price: ?ReferencePrice}|null
     */
    public function currentForSelection(mixed $materialId, mixed $regionId): ?array
    {
        if (! $this->isId($materialId) || ! $this->isId($regionId)) {
            return null;
        }

        $material = Material::query()->find((int) $materialId);
        $region = Region::query()->whereNull('parent_id')->find((int) $regionId);

        if ($material === null || $region === null) {
            return null;
        }

        return [
            'material' => $material,
            'region' => $region,
            'price' => $this->prices->latestFor($material, $region),
        ];
    }

    /**
     * Bilangan bulat positif (int, atau string berisi angka saja).
     */
    private function isId(mixed $value): bool
    {
        return (is_int($value) && $value > 0) || (is_string($value) && ctype_digit($value) && (int) $value > 0);
    }
}
