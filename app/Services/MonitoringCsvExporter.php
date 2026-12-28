<?php

namespace App\Services;

use App\Models\Hub;
use App\Models\Region;

final class MonitoringCsvExporter
{
    /**
     * Karakter pembuka sel yang dapat dieksekusi sebagai formula oleh aplikasi spreadsheet.
     *
     * @var list<string>
     */
    private const CSV_FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r", "\n"];

    public function rows(array $data, string $periodLabel): array
    {
        $rows = $this->summary($data['filters'], $data['kpis'], $periodLabel);
        $this->appendSection($rows, 'Per Tipe Listing', ['label' => 'Tipe Listing'], $data['by_type']);
        $this->appendSection($rows, 'Tren Bulanan', ['label' => 'Bulan (WIB)'], $data['monthly_series'], 'total_amount');
        $this->appendSection($rows, 'Per Wilayah', ['region_name' => 'Wilayah'], $data['by_region']);
        $this->appendSection($rows, 'Per Wilayah & Hub', [
            'region_name' => 'Wilayah',
            'hub_name' => 'Hub Komunitas',
        ], $data['by_hub']);

        return $rows;
    }

    private function summary(array $filters, array $kpis, string $periodLabel): array
    {
        $regionLabel = $filters['region_id'] !== null
            ? (Region::query()->whereKey($filters['region_id'])->value('name') ?? 'Semua Wilayah')
            : 'Semua Wilayah';
        $hubLabel = $filters['hub_id'] !== null
            ? (Hub::query()->whereKey($filters['hub_id'])->value('name') ?? 'Semua Hub')
            : 'Semua Hub';

        $rows = [];

        // Bagian 1: Ringkasan Platform & Filter Aktif
        $rows[] = self::sanitizeCsvRow([
            'Bagian',
            'Metrik',
            'Nilai',
            'Keterangan',
        ]);
        $rows[] = self::sanitizeCsvRow(['Filter', 'Periode', $periodLabel, 'Zona waktu WIB (Asia/Jakarta)']);
        $rows[] = self::sanitizeCsvRow(['Filter', 'Wilayah', $regionLabel, '']);
        $rows[] = self::sanitizeCsvRow(['Filter', 'Hub Komunitas', $hubLabel, '']);
        $rows[] = self::sanitizeCsvRow(['Ringkasan', 'Listing Aktif', $kpis['active_listings_count'], 'Memenuhi syarat tayang katalog']);
        $rows[] = self::sanitizeCsvRow(['Ringkasan', 'Pengguna Aktif', $kpis['active_users_count'], 'Status akun ACTIVE']);
        $rows[] = self::sanitizeCsvRow(['Ringkasan', 'Total Pesanan Lunas', $kpis['total_paid_orders'], 'Pesanan berstatus PAID, tidak dihitung ganda']);
        $rows[] = self::sanitizeCsvRow(['Ringkasan', 'Total Barang / Lot', $kpis['total_items_quantity'], 'Total unit/lot dari pesanan lunas']);
        $rows[] = self::sanitizeCsvRow(['Ringkasan', 'Total Nilai Transaksi (Rp)', $kpis['total_amount'], 'Rupiah bulat']);
        $rows[] = self::sanitizeCsvRow([
            'Ringkasan',
            'Estimasi Berat Tercatat (kg)',
            $kpis['known_weight_kg'] !== null ? $this->formatCsvWeight($kpis['known_weight_kg']) : 'Tidak diketahui',
            $kpis['items_without_weight_count'] > 0
                ? "{$kpis['items_without_weight_count']} item tanpa data berat (tidak dianggap 0 kg)"
                : 'Estimasi dari data transaksi lunas',
        ]);

        return $rows;
    }

    /** @param array<string, string> $columns Nama kolom data dan judulnya di CSV. */
    private function appendSection(array &$rows, string $title, array $columns, array $items, string $amountKey = 'subtotal_amount'): void
    {
        $rows[] = [];
        $rows[] = self::sanitizeCsvRow([
            'Bagian', ...array_values($columns), 'Pesanan Lunas', 'Jumlah Unit/Lot',
            'Nilai Transaksi (Rp)', 'Estimasi Berat (kg)', 'Item Tanpa Berat',
        ]);

        foreach ($items as $item) {
            $labels = array_map(fn (string $key) => $item[$key], array_keys($columns));
            $rows[] = self::sanitizeCsvRow([
                $title, ...$labels, $item['orders_count'], $item['quantity_total'], $item[$amountKey],
                $item['known_weight_kg'] !== null ? $this->formatCsvWeight($item['known_weight_kg']) : 'Tidak diketahui',
                $item['items_without_weight_count'],
            ]);
        }
    }

    /**
     * Format angka berat kg untuk sel CSV tanpa nol berlebih di belakang koma.
     */
    private function formatCsvWeight(float $weightKg): string
    {
        return rtrim(rtrim(number_format($weightKg, 2, '.', ''), '0'), '.');
    }

    /**
     * Netralkan nilai sel CSV agar tidak dieksekusi sebagai formula spreadsheet (FR-022 / NFR-009).
     *
     * - Nilai numerik (int/float) dipertahankan apa adanya.
     * - String yang diawali karakter formula (=, +, -, @, tab, CR, LF) baik langsung maupun
     *   setelah spasi awal diberi prefix apostrof (').
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            $numericText = (string) $value;

            return $value < 0 ? "'".$numericText : $numericText;
        }

        $text = (string) $value;

        if ($text === '') {
            return '';
        }

        // Hapus spasi Unicode, karakter kontrol (\t, \r, \n, \v, \f, \0), dan UTF-8 BOM di awal
        $trimmedLeft = preg_replace('/^[\p{Z}\p{C}\x{FEFF}]+/u', '', $text)
            ?? ltrim($text, " \t\r\n\0\x0B\x0C");

        foreach (self::CSV_FORMULA_PREFIXES as $prefix) {
            if (str_starts_with($text, $prefix) || ($trimmedLeft !== '' && str_starts_with($trimmedLeft, $prefix))) {
                return "'".$text;
            }
        }

        return $text;
    }

    /**
     * Netralkan satu baris CSV.
     *
     * @param  iterable<mixed>  $row
     * @return list<string>
     */
    public static function sanitizeCsvRow(iterable $row): array
    {
        $sanitized = [];

        foreach ($row as $cell) {
            $sanitized[] = self::sanitizeCsvCell($cell);
        }

        return $sanitized;
    }
}
