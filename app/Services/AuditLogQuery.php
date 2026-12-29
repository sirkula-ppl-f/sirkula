<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Bacaan halaman admin Log Audit (FR-021): daftar catatan aksi sensitif dengan pencarian dan filter.
 * Bersifat read-only; tidak ada operasi ubah atau hapus.
 */
class AuditLogQuery
{
    public const PER_PAGE = 20;

    /**
     * Daftar log audit terbaru di atas dengan relasi aktor (tanpa N+1).
     *
     * Tanggal filter dibaca sebagai tanggal WIB (Asia/Jakarta), sedangkan created_at tersimpan dalam UTC.
     *
     * @param  array{search?: ?string, action?: ?string, target?: ?string, result?: ?string, from?: ?string, until?: ?string}  $filters
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function paginateForAdmin(array $filters = []): LengthAwarePaginator
    {
        $query = AuditLog::query()->with(['user:id,name,email']);

        $this->applySearch($query, $filters['search'] ?? null);

        if (isset($filters['action'])) {
            $query->where($query->qualifyColumn('action'), $filters['action']);
        }

        if (isset($filters['target']) && isset(AuditLog::ENTITY_TARGETS[$filters['target']])) {
            $query->where($query->qualifyColumn('entity_type'), AuditLog::ENTITY_TARGETS[$filters['target']]['class']);
        }

        if (isset($filters['result'])) {
            $query->where($query->qualifyColumn('result'), $filters['result']);
        }

        if (isset($filters['from'])) {
            $query->where($query->qualifyColumn('created_at'), '>=', $this->startOfWibDayInUtc($filters['from']));
        }

        if (isset($filters['until'])) {
            $query->where($query->qualifyColumn('created_at'), '<', $this->startOfWibDayInUtc($filters['until'], 1));
        }

        return $query
            ->orderByDesc($query->qualifyColumn('created_at'))
            ->orderByDesc($query->qualifyColumn('id'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Pilihan dropdown filter halaman Log Audit.
     *
     * @return array{actions: array<string, string>, targets: array<string, string>, results: array<string, string>}
     */
    public function filterOptions(): array
    {
        $actions = AuditLog::ACTION_LABELS;

        $existingActions = AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        foreach ($existingActions as $action) {
            if (is_string($action) && $action !== '' && ! array_key_exists($action, $actions)) {
                $actions[$action] = $action;
            }
        }

        $targets = [];
        foreach (AuditLog::ENTITY_TARGETS as $key => $meta) {
            $targets[$key] = $meta['label'];
        }

        return [
            'actions' => $actions,
            'targets' => $targets,
            'results' => [
                AuditLog::RESULT_SUCCESS => 'Berhasil',
                AuditLog::RESULT_REJECTED => 'Ditolak',
            ],
        ];
    }

    /**
     * Cari berdasarkan alasan, request_id, aksi, nama/email aktor, atau entity_id (bila numerik).
     *
     * @param  Builder<AuditLog>  $query
     */
    private function applySearch(Builder $query, ?string $term): void
    {
        if ($term === null || $term === '') {
            return;
        }

        $matchingUsers = User::query()->select('id');
        $matchingUsers->where(function (Builder $q) use ($term) {
            $this->whereContains($q, 'name', $term);
            $this->orWhereContains($q, 'email', $term);
        });

        $query->where(function (Builder $q) use ($matchingUsers, $term) {
            $this->whereContains($q, 'reason', $term);
            $this->orWhereContains($q, 'request_id', $term);
            $this->orWhereContains($q, 'action', $term);
            $q->orWhereIn($q->qualifyColumn('user_id'), $matchingUsers);

            if (ctype_digit($term)) {
                $q->orWhere($q->qualifyColumn('entity_id'), (int) $term);
            }
        });
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function whereContains(Builder $query, string $column, string $term): void
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
        $wrapped = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));

        $query->whereRaw("{$wrapped} LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function orWhereContains(Builder $query, string $column, string $term): void
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
        $wrapped = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));

        $query->orWhereRaw("{$wrapped} LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
    }

    private function startOfWibDayInUtc(string $date, int $addDays = 0): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, ReferencePriceService::TIMEZONE)
            ->addDays($addDays)
            ->utc()
            ->toDateTimeString();
    }
}
