<?php

namespace App\Services;

use App\Enums\ListingType;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Agregasi item pesanan lunas yang sudah difilter menurut periode dan lokasi. */
final class MonitoringItemAggregator
{
    public const UNKNOWN_REGION_LABEL = 'Wilayah Belum Tercatat';

    public const UNKNOWN_HUB_LABEL = 'Tanpa Hub / Belum Terkait';

    // Wilayah listing didahulukan, diikuti hub dan penjual. Filter dan agregasi memakai aturan yang sama.
    public const REGION_EXPRESSION = 'COALESCE(listings.region_id, hubs.region_id, sellers.region_id)';

    public function __construct(private readonly Builder $items) {}

    public function byType(): array
    {
        $rows = $this->totalsQuery()
            ->selectRaw('order_items.type_snapshot as type_snapshot')
            ->groupBy('order_items.type_snapshot')
            ->get()
            ->keyBy('type_snapshot');

        $result = [];
        foreach (ListingType::cases() as $type) {
            $result[$type->value] = [
                'type' => $type,
                'label' => $type->label(),
                ...$this->metrics($rows->get($type->value)),
            ];
        }

        return $result;
    }

    public function byRegion(bool $includeHub): array
    {
        $region = self::REGION_EXPRESSION;
        $query = $this->totalsQuery()
            ->leftJoin('regions as effective_regions', 'effective_regions.id', '=', DB::raw($region))
            ->selectRaw("{$region} as resolved_region_id, effective_regions.name as region_name")
            ->groupByRaw("{$region}, effective_regions.name")
            ->orderByDesc('orders_count')
            ->orderByDesc('subtotal_amount')
            ->orderBy('effective_regions.name');

        if ($includeHub) {
            $query->selectRaw('hubs.id as resolved_hub_id, hubs.name as hub_name')
                ->groupBy('hubs.id', 'hubs.name')
                ->orderBy('hubs.name');
        }

        return $query->get()->map(fn (object $row) => [
            ...$this->location($row, $includeHub),
            ...$this->metrics($row),
        ])->all();
    }

    private function totalsQuery(): Builder
    {
        return (clone $this->items)
            ->selectRaw('COUNT(DISTINCT order_items.order_id) as orders_count')
            ->selectRaw('COALESCE(SUM(order_items.quantity), 0) as quantity_total')
            ->selectRaw('COALESCE(SUM(order_items.subtotal), 0) as subtotal_amount')
            ->selectRaw('SUM(CASE WHEN order_items.weight_per_unit_snapshot IS NOT NULL THEN order_items.quantity * order_items.weight_per_unit_snapshot ELSE 0 END) as known_weight_sum')
            ->selectRaw('SUM(CASE WHEN order_items.weight_per_unit_snapshot IS NOT NULL THEN 1 ELSE 0 END) as with_weight_count')
            ->selectRaw('SUM(CASE WHEN order_items.weight_per_unit_snapshot IS NULL THEN 1 ELSE 0 END) as without_weight_count');
    }

    private function location(object $row, bool $includeHub): array
    {
        $location = [
            'region_id' => $row->resolved_region_id !== null ? (int) $row->resolved_region_id : null,
            'region_name' => $row->region_name ?? self::UNKNOWN_REGION_LABEL,
        ];

        if ($includeHub) {
            $location['hub_id'] = $row->resolved_hub_id !== null ? (int) $row->resolved_hub_id : null;
            $location['hub_name'] = $row->hub_name ?? self::UNKNOWN_HUB_LABEL;
        }

        return $location;
    }

    /** Tipe tanpa transaksi tetap ditampilkan. Berat yang belum tercatat tetap null. */
    private function metrics(?object $row): array
    {
        $withWeight = (int) ($row->with_weight_count ?? 0);

        return [
            'orders_count' => (int) ($row->orders_count ?? 0),
            'quantity_total' => (int) ($row->quantity_total ?? 0),
            'subtotal_amount' => (int) ($row->subtotal_amount ?? 0),
            'known_weight_kg' => $withWeight > 0 ? round((float) $row->known_weight_sum, 2) : null,
            'items_with_weight_count' => $withWeight,
            'items_without_weight_count' => (int) ($row->without_weight_count ?? 0),
        ];
    }
}
