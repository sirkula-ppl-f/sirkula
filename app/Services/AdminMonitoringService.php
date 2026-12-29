<?php

namespace App\Services;

use App\Enums\ListingType;
use App\Enums\UserStatus;
use App\Models\Hub;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Layanan perhitungan Dashboard Monitoring Admin dan Ekspor CSV (PBI-21 / FR-022).
 *
 * Seluruh metrik transaksi dihitung hanya dari pesanan berstatus PAID (Lunas),
 * tanpa penghitungan ganda pesanan, berat yang tidak diketahui tidak dianggap 0 kg,
 * dan sel CSV dinetralkan dari karakter pemicu formula spreadsheet.
 */
class AdminMonitoringService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const DEFAULT_MONTHS = 6;

    public const PERIOD_ALL = 'all';

    public const PERIOD_THIS_MONTH = 'this_month';

    public const PERIOD_LAST_3_MONTHS = 'last_3_months';

    public const PERIOD_THIS_YEAR = 'this_year';

    public const UNKNOWN_REGION_LABEL = MonitoringItemAggregator::UNKNOWN_REGION_LABEL;

    public const UNKNOWN_HUB_LABEL = MonitoringItemAggregator::UNKNOWN_HUB_LABEL;

    /**
     * Daftar opsi filter periode yang didukung.
     *
     * @return array<string, string>
     */
    public function periodOptions(): array
    {
        return [
            self::PERIOD_ALL => 'Semua Waktu',
            self::PERIOD_THIS_MONTH => 'Bulan Ini',
            self::PERIOD_LAST_3_MONTHS => '3 Bulan Terakhir',
            self::PERIOD_THIS_YEAR => 'Tahun Ini',
        ];
    }

    /**
     * Daftar opsi filter wilayah (urut nama).
     *
     * @return array<int, string>
     */
    public function regionOptions(): array
    {
        return Region::query()
            ->orderBy('name')
            ->orderBy('id')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Daftar opsi filter hub komunitas (urut nama).
     *
     * @return array<int, string>
     */
    public function hubOptions(): array
    {
        return Hub::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'status'])
            ->mapWithKeys(fn (Hub $hub) => [
                $hub->id => $hub->status === 'ACTIVE'
                    ? $hub->name
                    : "{$hub->name} (diarsipkan)",
            ])
            ->all();
    }

    public function normalizePeriod(?string $period): string
    {
        return array_key_exists((string) $period, $this->periodOptions())
            ? (string) $period
            : self::PERIOD_ALL;
    }

    public function normalizeRegionId(mixed $regionId): ?int
    {
        if (! $this->isPositiveInt($regionId)) {
            return null;
        }

        $id = (int) $regionId;

        return Region::query()->whereKey($id)->exists() ? $id : null;
    }

    public function normalizeHubId(mixed $hubId): ?int
    {
        if (! $this->isPositiveInt($hubId)) {
            return null;
        }

        $id = (int) $hubId;

        return Hub::query()->whereKey($id)->exists() ? $id : null;
    }

    /**
     * Normalisasi seluruh filter input query string sekaligus.
     *
     * @param  array{period?: mixed, periode?: mixed, region_id?: mixed, hub_id?: mixed}  $raw
     * @return array{period: string, region_id: int|null, hub_id: int|null}
     */
    public function normalizeFilters(array $raw = []): array
    {
        $rawPeriod = $raw['period'] ?? $raw['periode'] ?? null;

        return [
            'period' => $this->normalizePeriod(is_string($rawPeriod) ? $rawPeriod : null),
            'region_id' => $this->normalizeRegionId($raw['region_id'] ?? null),
            'hub_id' => $this->normalizeHubId($raw['hub_id'] ?? null),
        ];
    }

    /**
     * Seluruh data monitoring platform untuk Dashboard Admin (FR-022).
     *
     * @param  array{period?: mixed, periode?: mixed, region_id?: mixed, hub_id?: mixed}  $rawFilters
     * @return array{
     *     filters: array{period: string, region_id: int|null, hub_id: int|null},
     *     kpis: array{
     *         active_listings_count: int,
     *         active_users_count: int,
     *         total_paid_orders: int,
     *         total_items_quantity: int,
     *         total_amount: int,
     *         known_weight_kg: float|null,
     *         items_with_weight_count: int,
     *         items_without_weight_count: int
     *     },
     *     by_type: array<string, array{
     *         type: ListingType,
     *         label: string,
     *         orders_count: int,
     *         quantity_total: int,
     *         subtotal_amount: int,
     *         known_weight_kg: float|null,
     *         items_with_weight_count: int,
     *         items_without_weight_count: int
     *     }>,
     *     monthly_series: list<array{
     *         month_key: string,
     *         label: string,
     *         orders_count: int,
     *         quantity_total: int,
     *         total_amount: int,
     *         known_weight_kg: float|null,
     *         items_with_weight_count: int,
     *         items_without_weight_count: int,
     *         height_percent: int
     *     }>,
     *     by_region: list<array{
     *         region_id: int|null,
     *         region_name: string,
     *         orders_count: int,
     *         quantity_total: int,
     *         subtotal_amount: int,
     *         known_weight_kg: float|null,
     *         items_with_weight_count: int,
     *         items_without_weight_count: int
     *     }>,
     *     by_hub: list<array{
     *         region_id: int|null,
     *         region_name: string,
     *         hub_id: int|null,
     *         hub_name: string,
     *         orders_count: int,
     *         quantity_total: int,
     *         subtotal_amount: int,
     *         known_weight_kg: float|null,
     *         items_with_weight_count: int,
     *         items_without_weight_count: int
     *     }>
     * }
     */
    public function getDashboardData(array $rawFilters = []): array
    {
        $filters = $this->normalizeFilters($rawFilters);
        $byType = $this->aggregateByType($filters);

        $totalItemsQuantity = array_sum(array_column($byType, 'quantity_total'));
        $totalWithWeight = array_sum(array_column($byType, 'items_with_weight_count'));
        $totalWithoutWeight = array_sum(array_column($byType, 'items_without_weight_count'));
        $totalKnownWeight = array_sum(array_column($byType, 'known_weight_kg'));

        $orderTotals = $this->summarizePaidOrders($filters);

        return [
            'filters' => $filters,
            'kpis' => [
                'active_listings_count' => $this->countActiveListings($filters['region_id'], $filters['hub_id']),
                'active_users_count' => $this->countActiveUsers($filters['region_id']),
                'total_paid_orders' => $orderTotals['total_paid_orders'],
                'total_items_quantity' => $totalItemsQuantity,
                'total_amount' => $orderTotals['total_amount'],
                // Berat yang tidak diketahui tidak dianggap 0 kg (FR-022).
                'known_weight_kg' => $totalWithWeight > 0 ? round($totalKnownWeight, 2) : null,
                'items_with_weight_count' => $totalWithWeight,
                'items_without_weight_count' => $totalWithoutWeight,
            ],
            'by_type' => $byType,
            'monthly_series' => $this->monthlySeries($filters, self::DEFAULT_MONTHS),
            'by_region' => $this->aggregateByRegion($filters),
            'by_hub' => $this->aggregateByRegionAndHub($filters),
        ];
    }

    /**
     * Jumlah listing aktif (memenuhi syarat tayang katalog: APPROVED, ACTIVE, stok > 0, penjual & hub aktif).
     */
    public function countActiveListings(?int $regionId = null, ?int $hubId = null): int
    {
        $query = Listing::purchasable();

        if ($regionId !== null) {
            $regionIds = $this->matchingRegionIds($regionId);

            $query->where(function (Builder $q) use ($regionIds) {
                $q->whereIn('listings.region_id', $regionIds)
                    ->orWhere(function (Builder $fallbackHub) use ($regionIds) {
                        $fallbackHub->whereNull('listings.region_id')
                            ->whereHas('hub', fn (Builder $hub) => $hub->whereIn('region_id', $regionIds));
                    })
                    ->orWhere(function (Builder $fallbackSeller) use ($regionIds) {
                        $fallbackSeller->whereNull('listings.region_id')
                            ->whereDoesntHave('hub', fn (Builder $hub) => $hub->whereNotNull('region_id'))
                            ->whereHas('seller', fn (Builder $seller) => $seller->whereIn('region_id', $regionIds));
                    });
            });
        }

        if ($hubId !== null) {
            $query->where('listings.hub_id', $hubId);
        }

        return $query->count();
    }

    /**
     * Jumlah pengguna berstatus ACTIVE (FR-004, FR-022).
     */
    public function countActiveUsers(?int $regionId = null): int
    {
        $query = User::query()->where('status', UserStatus::Active);

        if ($regionId !== null) {
            $query->whereIn('region_id', $this->matchingRegionIds($regionId));
        }

        return $query->count();
    }

    /**
     * Agregat pesanan lunas unik dan total nilai transaksi tanpa penghitungan ganda.
     *
     * @param  array{period: string, region_id: int|null, hub_id: int|null}  $filters
     * @return array{total_paid_orders: int, total_amount: int}
     */
    protected function summarizePaidOrders(array $filters): array
    {
        if ($filters['region_id'] === null && $filters['hub_id'] === null) {
            // Tanpa filter lokasi, pesanan tanpa item tetap masuk total platform.
            $query = Order::query()->where('orders.status', Order::STATUS_PAID);
            $this->applyPeriodFilter($query, $filters['period'], 'orders');
            $query->selectRaw('COUNT(*) as total_paid_orders, COALESCE(SUM(total), 0) as total_amount');
        } else {
            $query = $this->basePaidOrderItemsQuery($filters)
                ->selectRaw('COUNT(DISTINCT order_items.order_id) as total_paid_orders')
                ->selectRaw('COALESCE(SUM(order_items.subtotal), 0) as total_amount');
        }

        $row = $query->firstOrFail();

        return [
            'total_paid_orders' => (int) $row->total_paid_orders,
            'total_amount' => (int) $row->total_amount,
        ];
    }

    /**
     * Agregat transaksi lunas per tipe listing (PRELOVED, RECYCLABLE, UPCYCLE).
     *
     * @param  array{period: string, region_id: int|null, hub_id: int|null}  $filters
     * @return array<string, array{
     *     type: ListingType,
     *     label: string,
     *     orders_count: int,
     *     quantity_total: int,
     *     subtotal_amount: int,
     *     known_weight_kg: float|null,
     *     items_with_weight_count: int,
     *     items_without_weight_count: int
     * }>
     */
    public function aggregateByType(array $filters): array
    {
        return $this->itemAggregator($filters)->byType();
    }

    /**
     * Deret grafik transaksi lunas bulanan dalam N bulan terakhir (urut lama ke baru, WIB).
     *
     * Pengelompokan bulan dilakukan di PHP berdasarkan orders.paid_at dalam WIB agar
     * konsisten di MySQL maupun SQLite tanpa ketergantungan tabel timezone database.
     *
     * @param  array{period: string, region_id: int|null, hub_id: int|null}  $filters
     * @return list<array{
     *     month_key: string,
     *     label: string,
     *     orders_count: int,
     *     quantity_total: int,
     *     total_amount: int,
     *     known_weight_kg: float|null,
     *     items_with_weight_count: int,
     *     items_without_weight_count: int,
     *     height_percent: int
     * }>
     */
    public function monthlySeries(array $filters, int $months = self::DEFAULT_MONTHS): array
    {
        $hasDimensionFilter = $filters['region_id'] !== null || $filters['hub_id'] !== null;
        $items = $this->basePaidOrderItemsQuery(array_replace($filters, ['period' => self::PERIOD_ALL]));

        return (new MonitoringMonthlySeries)->build($items, $months, $hasDimensionFilter);
    }

    /**
     * Agregat transaksi lunas berdasarkan wilayah.
     *
     * Resolusi wilayah mengikuti prioritas: listings.region_id -> hubs.region_id -> sellers.region_id.
     *
     * @param  array{period: string, region_id: int|null, hub_id: int|null}  $filters
     * @return list<array{
     *     region_id: int|null,
     *     region_name: string,
     *     orders_count: int,
     *     quantity_total: int,
     *     subtotal_amount: int,
     *     known_weight_kg: float|null,
     *     items_with_weight_count: int,
     *     items_without_weight_count: int
     * }>
     */
    public function aggregateByRegion(array $filters): array
    {
        return $this->itemAggregator($filters)->byRegion(includeHub: false);
    }

    /**
     * Agregat transaksi lunas berdasarkan kombinasi wilayah dan hub komunitas.
     *
     * @param  array{period: string, region_id: int|null, hub_id: int|null}  $filters
     * @return list<array{
     *     region_id: int|null,
     *     region_name: string,
     *     hub_id: int|null,
     *     hub_name: string,
     *     orders_count: int,
     *     quantity_total: int,
     *     subtotal_amount: int,
     *     known_weight_kg: float|null,
     *     items_with_weight_count: int,
     *     items_without_weight_count: int
     * }>
     */
    public function aggregateByRegionAndHub(array $filters): array
    {
        return $this->itemAggregator($filters)->byRegion(includeHub: true);
    }

    private function itemAggregator(array $filters): MonitoringItemAggregator
    {
        return new MonitoringItemAggregator($this->basePaidOrderItemsQuery($filters));
    }

    /**
     * Bangun seluruh baris laporan CSV monitoring platform (FR-022).
     *
     * - Hanya memuat data agregat (tanpa PII: tidak ada nama, email, telepon, alamat pribadi).
     * - Berat yang tidak diketahui ditulis "Tidak diketahui", tidak dianggap 0.
     * - Setiap sel melewati sanitizeCsvRow() agar aman dari CSV Formula Injection.
     *
     * @param  array{period?: mixed, periode?: mixed, region_id?: mixed, hub_id?: mixed}  $rawFilters
     * @return list<list<string>>
     */
    public function buildCsvRows(array $rawFilters = []): array
    {
        $data = $this->getDashboardData($rawFilters);
        $filters = $data['filters'];

        $periodLabel = $this->periodOptions()[$filters['period']] ?? 'Semua Waktu';

        return (new MonitoringCsvExporter)->rows($data, $periodLabel);
    }

    public static function sanitizeCsvCell(mixed $value): string
    {
        return MonitoringCsvExporter::sanitizeCsvCell($value);
    }

    public static function sanitizeCsvRow(iterable $row): array
    {
        return MonitoringCsvExporter::sanitizeCsvRow($row);
    }

    /**
     * Query dasar order_items dari pesanan berstatus PAID beserta relasi listing, hub, dan penjual.
     *
     * @param  array{period: string, region_id: int|null, hub_id: int|null}  $filters
     */
    protected function basePaidOrderItemsQuery(array $filters): QueryBuilder
    {
        $query = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('listings', 'listings.id', '=', 'order_items.listing_id')
            ->leftJoin('hubs', 'hubs.id', '=', 'listings.hub_id')
            ->leftJoin('users as sellers', 'sellers.id', '=', 'orders.seller_id')
            ->where('orders.status', Order::STATUS_PAID);

        $this->applyPeriodFilter($query, $filters['period'], 'orders');

        if ($filters['region_id'] !== null) {
            $regionIds = $this->matchingRegionIds($filters['region_id']);
            $placeholders = implode(', ', array_fill(0, count($regionIds), '?'));
            $query->whereRaw(MonitoringItemAggregator::REGION_EXPRESSION." IN ({$placeholders})", $regionIds);
        }

        if ($filters['hub_id'] !== null) {
            $query->where('listings.hub_id', $filters['hub_id']);
        }

        return $query;
    }

    /**
     * Terapkan filter rentang tanggal lunas (paid_at) dalam UTC berbasis WIB.
     *
     * @param  Builder<Order>|QueryBuilder  $query
     */
    protected function applyPeriodFilter(Builder|QueryBuilder $query, string $period, string $ordersTable): void
    {
        $range = $this->periodRange($period);

        if ($range !== null) {
            $query->whereBetween("{$ordersTable}.paid_at", $range);
        }
    }

    /**
     * Daftar ID wilayah yang cocok: wilayah itu sendiri beserta seluruh wilayah anak (parent_id),
     * konsisten dengan filter wilayah hierarkis pada PBI-05 dan PBI-06.
     *
     * @return list<int>
     */
    protected function matchingRegionIds(int $regionId): array
    {
        $childIds = Region::query()
            ->where('parent_id', $regionId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique([$regionId, ...$childIds]));
    }

    /**
     * Rentang waktu UTC berdasarkan batas bulan/tahun di WIB (Asia/Jakarta).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    protected function periodRange(string $period): ?array
    {
        $nowWib = CarbonImmutable::now(self::TIMEZONE);

        return match ($period) {
            self::PERIOD_THIS_MONTH => [
                $nowWib->startOfMonth()->utc(),
                $nowWib->endOfMonth()->utc(),
            ],
            self::PERIOD_LAST_3_MONTHS => [
                $nowWib->startOfMonth()->subMonths(2)->utc(),
                $nowWib->endOfMonth()->utc(),
            ],
            self::PERIOD_THIS_YEAR => [
                $nowWib->startOfYear()->utc(),
                $nowWib->endOfYear()->utc(),
            ],
            default => null,
        };
    }

    private function isPositiveInt(mixed $value): bool
    {
        return (is_int($value) && $value > 0)
            || (is_string($value) && ctype_digit($value) && (int) $value > 0);
    }
}
