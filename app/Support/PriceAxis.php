<?php

namespace App\Support;

/**
 * Sumbu harga grafik tren (TrendChart): batas bawah, batas atas, dan 3–5 nilai label bulat yang rapi.
 *
 * Bila harga terkecil sama dengan terbesar (termasuk satu titik), rentang dibuat simetris di sekitar harga
 * itu sehingga garis datar tepat di tengah, tanpa pembagian nol.
 */
final class PriceAxis
{
    private const MIN_TICKS = 3;

    private const MAX_TICKS = 5;

    /**
     * @param  list<int>  $ticks  nilai label, dari kecil ke besar
     */
    private function __construct(
        public readonly int $low,
        public readonly int $high,
        public readonly array $ticks,
    ) {}

    public static function for(int $min, int $max): self
    {
        return $min === $max ? self::flat($min) : self::spread($min, $max);
    }

    /**
     * Rentang simetris di sekitar $price supaya garis datar berada tepat di tengah.
     */
    private static function flat(int $price): self
    {
        $step = self::niceStep(max(1, $price / 10));
        $half = $price - 2 * $step >= 0 ? 2 * $step : $price;
        $low = $price - $half;
        $high = $price + $half;

        $ticks = [];
        for ($value = (int) ceil($low / $step) * $step; $value <= $high; $value += $step) {
            $ticks[] = $value;
        }

        return new self($low, $high, $ticks);
    }

    /**
     * Langkah rapi terkecil yang membuat [$min, $max] cukup dengan paling banyak MAX_TICKS label, lalu
     * batas atas dilebarkan sampai ada minimal MIN_TICKS label.
     */
    private static function spread(int $min, int $max): self
    {
        $step = self::niceStep(($max - $min) / (self::MAX_TICKS - 1));

        while (true) {
            $low = intdiv($min, $step) * $step;
            $high = (int) ceil($max / $step) * $step;

            if (($high - $low) / $step + 1 <= self::MAX_TICKS) {
                break;
            }

            $step = self::niceStep($step + 1);
        }

        while (($high - $low) / $step + 1 < self::MIN_TICKS) {
            $high += $step;
        }

        return new self($low, $high, range($low, $high, $step));
    }

    /**
     * Langkah bulat terkecil dari deret 1, 2, 2,5, 5 × 10^n yang >= $atLeast.
     */
    private static function niceStep(float $atLeast): int
    {
        for ($magnitude = 1; ; $magnitude *= 10) {
            foreach ([1, 2, 2.5, 5] as $factor) {
                $step = (float) ($factor * $magnitude);

                // 2,5 hanya dipakai bila hasilnya bulat (25, 250, ...).
                if ($step === floor($step) && $step >= $atLeast) {
                    return (int) $step;
                }
            }
        }
    }
}
