<?php

namespace App\Services;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class MonitoringMonthlySeries
{
    public function build(QueryBuilder $items, int $months, bool $hasDimensionFilter): array
    {
        $months = max(1, min(12, $months));

        $currentMonthWib = CarbonImmutable::now(AdminMonitoringService::TIMEZONE)->startOfMonth();
        $startMonthWib = $currentMonthWib->subMonths($months - 1);
        $endMonthWib = $currentMonthWib->endOfMonth();

        $buckets = $this->emptyMonths($startMonthWib, $months);
        $range = [$startMonthWib->utc(), $endMonthWib->utc()];
        $rows = $items->whereBetween('orders.paid_at', $range)
            ->select([
                'order_items.order_id',
                'order_items.quantity',
                'order_items.subtotal',
                'order_items.weight_per_unit_snapshot',
                'orders.total as order_total',
                'orders.paid_at',
            ])
            ->cursor();

        $this->addItems($buckets, $rows, $hasDimensionFilter);
        if (! $hasDimensionFilter) {
            $this->addOrdersWithoutItems($buckets, $range);
        }

        return $this->toSeries($buckets);
    }

    private function emptyMonths(CarbonImmutable $startMonthWib, int $months): array
    {
        $buckets = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $startMonthWib->addMonths($i);
            $monthKey = $month->format('Y-m');

            $buckets[$monthKey] = [
                'month_key' => $monthKey,
                'label' => $month->locale('id')->translatedFormat('M Y'),
                'order_ids' => [],
                'quantity_total' => 0,
                'total_amount' => 0,
                'weight_sum' => 0.0,
                'items_with_weight_count' => 0,
                'items_without_weight_count' => 0,
            ];
        }

        return $buckets;
    }

    private function addItems(array &$buckets, iterable $rows, bool $hasDimensionFilter): void
    {
        foreach ($rows as $row) {
            if ($row->paid_at === null) {
                continue;
            }

            $monthKey = CarbonImmutable::parse($row->paid_at, 'UTC')
                ->setTimezone(AdminMonitoringService::TIMEZONE)
                ->format('Y-m');

            if (! array_key_exists($monthKey, $buckets)) {
                continue;
            }

            $orderId = (int) $row->order_id;
            $isNewOrderInBucket = ! isset($buckets[$monthKey]['order_ids'][$orderId]);

            if ($isNewOrderInBucket) {
                $buckets[$monthKey]['order_ids'][$orderId] = true;

                if (! $hasDimensionFilter) {
                    $buckets[$monthKey]['total_amount'] += (int) $row->order_total;
                }
            }

            if ($hasDimensionFilter) {
                $buckets[$monthKey]['total_amount'] += (int) $row->subtotal;
            }

            $buckets[$monthKey]['quantity_total'] += (int) $row->quantity;

            if ($row->weight_per_unit_snapshot !== null) {
                $buckets[$monthKey]['items_with_weight_count']++;
                $buckets[$monthKey]['weight_sum'] += (float) $row->weight_per_unit_snapshot * (int) $row->quantity;
            } else {
                $buckets[$monthKey]['items_without_weight_count']++;
            }
        }
    }

    private function addOrdersWithoutItems(array &$buckets, array $range): void
    {
        $ordersWithoutItems = Order::query()
            ->where('orders.status', Order::STATUS_PAID)
            ->whereBetween('orders.paid_at', $range)
            ->whereNotExists(function (QueryBuilder $sub) {
                $sub->selectRaw('1')
                    ->from('order_items')
                    ->whereColumn('order_items.order_id', 'orders.id');
            })
            ->select(['orders.id', 'orders.total', 'orders.paid_at'])
            ->cursor();

        foreach ($ordersWithoutItems as $order) {
            if ($order->paid_at === null) {
                continue;
            }

            $monthKey = CarbonImmutable::instance($order->paid_at)
                ->setTimezone(AdminMonitoringService::TIMEZONE)
                ->format('Y-m');

            if (! array_key_exists($monthKey, $buckets)) {
                continue;
            }

            $orderId = (int) $order->id;

            if (! isset($buckets[$monthKey]['order_ids'][$orderId])) {
                $buckets[$monthKey]['order_ids'][$orderId] = true;
                $buckets[$monthKey]['total_amount'] += (int) $order->total;
            }
        }
    }

    private function toSeries(array $buckets): array
    {
        $counts = array_values(array_map(fn (array $bucket) => count($bucket['order_ids']), $buckets));
        $maxOrders = max(1, ...$counts);

        $series = [];
        foreach ($buckets as $bucket) {
            $ordersCount = count($bucket['order_ids']);
            $withWeight = $bucket['items_with_weight_count'];

            $series[] = [
                'month_key' => $bucket['month_key'],
                'label' => $bucket['label'],
                'orders_count' => $ordersCount,
                'quantity_total' => $bucket['quantity_total'],
                'total_amount' => $bucket['total_amount'],
                'known_weight_kg' => $withWeight > 0 ? round($bucket['weight_sum'], 2) : null,
                'items_with_weight_count' => $withWeight,
                'items_without_weight_count' => $bucket['items_without_weight_count'],
                'height_percent' => $ordersCount > 0
                    ? max(8, (int) round(($ordersCount / $maxOrders) * 100))
                    : 0,
            ];
        }

        return $series;
    }
}
