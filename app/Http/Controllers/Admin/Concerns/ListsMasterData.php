<?php

namespace App\Http\Controllers\Admin\Concerns;

use DateTimeImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Helper halaman daftar (data master, harga acuan, moderasi listing, dan halaman lain yang memakainya):
 * membaca filter dari query string dan mengarahkan ulang halaman yang kosong.
 */
trait ListsMasterData
{
    /**
     * Nilai teks dari query string. Array (dari URL yang diubah manual) dan teks kosong dianggap tidak diisi.
     */
    protected function queryText(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Id dari query string. Selain bilangan bulat positif dianggap tidak diisi.
     */
    protected function queryId(Request $request, string $key): ?int
    {
        return $this->positiveInt($this->queryText($request, $key));
    }

    /**
     * Tanggal 'Y-m-d' dari query string. Tanggal yang tidak valid dianggap tidak diisi.
     */
    protected function queryDate(Request $request, string $key): ?string
    {
        $value = $this->queryText($request, $key);

        if ($value === null) {
            return null;
        }

        // Tanggal yang meluap (misalnya 2026-13-45) ikut ditolak karena hasil format-nya berbeda.
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * Filter halaman (key = nama parameter query string) dengan key yang dipakai service.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, string>  $keys  key halaman => key service, urutannya dipertahankan
     * @return array<string, mixed>
     */
    protected function serviceFilters(array $filters, array $keys): array
    {
        $mapped = [];

        foreach ($keys as $pageKey => $serviceKey) {
            $mapped[$serviceKey] = $filters[$pageKey];
        }

        return $mapped;
    }

    /**
     * Bilangan bulat positif dari teks berisi angka saja, selain itu null.
     */
    protected function positiveInt(mixed $value): ?int
    {
        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * Filter status dari query string: "aktif", "nonaktif", atau null untuk semua.
     */
    protected function statusFilter(Request $request): ?string
    {
        $status = $this->queryText($request, 'status');

        return in_array($status, ['aktif', 'nonaktif'], true) ? $status : null;
    }

    /**
     * Bila halaman yang diminta kosong (misalnya setelah data terakhir di halaman itu dihapus atau
     * dinonaktifkan), arahkan ke halaman terakhir yang berisi dengan filter yang sama. Flash dipertahankan.
     */
    protected function redirectIfPageEmpty(Request $request, LengthAwarePaginator $page): ?RedirectResponse
    {
        if ($page->isNotEmpty() || $page->currentPage() === 1) {
            return null;
        }

        $request->session()->reflash();

        return redirect($page->url(max($page->lastPage(), 1)));
    }
}
