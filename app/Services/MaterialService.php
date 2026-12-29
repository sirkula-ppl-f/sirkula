<?php

namespace App\Services;

use App\Exceptions\MasterDataInUseException;
use App\Models\AuditLog;
use App\Models\Material;
use App\Services\Concerns\HandlesMasterData;
use App\Services\Concerns\RecordsAuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class MaterialService
{
    use HandlesMasterData, RecordsAuditLog;

    public const PER_PAGE = 15;

    /**
     * Daftar material untuk halaman admin, beserta status dipakai (tanpa N+1).
     *
     * @param  array{search?: ?string, active?: ?bool}  $filters
     * @return LengthAwarePaginator<int, Material>
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $query = Material::query()->withInUse();

        $this->searchName($query, $filters['search'] ?? null);

        if (isset($filters['active'])) {
            $query->where($query->qualifyColumn('is_active'), $filters['active']);
        }

        return $query->orderBy($query->qualifyColumn('name'))
            ->orderBy($query->qualifyColumn('id'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * @param  array{name: string, description?: ?string}  $data
     */
    public function create(array $data): Material
    {
        return DB::transaction(function () use ($data) {
            $material = Material::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug(Material::query(), $data['name'], 'material'),
                'description' => $data['description'] ?? null,
            ]);

            $this->audit('MATERIAL_CREATED', $material, __('master-data.materials.created', ['name' => $material->name]));

            return $material;
        });
    }

    /**
     * Ubah nama dan deskripsi. Slug tidak pernah berubah.
     *
     * @param  array{name: string, description?: ?string}  $data
     */
    public function update(Material $material, array $data): Material
    {
        return DB::transaction(function () use ($material, $data) {
            $material->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
            ]);

            $this->audit('MATERIAL_UPDATED', $material, __('master-data.materials.updated', ['name' => $material->name]));

            return $material;
        });
    }

    /**
     * Nonaktifkan material. Listing dan harga acuan lama tetap menunjuk material ini; data lain tidak diubah.
     */
    public function deactivate(Material $material): void
    {
        $this->changeActive($material, false, 'MATERIAL_DEACTIVATED', 'master-data.materials.deactivated');
    }

    public function activate(Material $material): void
    {
        $this->changeActive($material, true, 'MATERIAL_ACTIVATED', 'master-data.materials.activated');
    }

    /**
     * Hapus material yang belum dipakai.
     *
     * Bila database menolak karena foreign key dari tabel lain (misalnya listing atau harga acuan
     * dibuat tepat sebelum dihapus), penolakan itu juga dilaporkan sebagai "sudah dipakai".
     *
     * @throws MasterDataInUseException
     */
    public function delete(Material $material): void
    {
        if ($material->isInUse()) {
            throw $this->deletionRejected($material);
        }

        $deleted = false;

        try {
            DB::transaction(function () use ($material, &$deleted) {
                $material->delete();
                $deleted = true;

                $this->audit('MATERIAL_DELETED', $material, __('master-data.materials.deleted', ['name' => $material->name]));
            });
        } catch (QueryException $e) {
            // Setelah material terhapus, error 23000 berasal dari penulisan audit, bukan dari data yang dipakai.
            if ($deleted || $e->getCode() !== '23000') {
                throw $e;
            }

            throw $this->deletionRejected($material, $e);
        }
    }

    /**
     * Ubah is_active dengan baris terkunci (pola HubService::archive()). Bila statusnya sudah sesuai,
     * tidak ada yang diubah atau dicatat. $material ikut memuat status terbaru dari database.
     */
    private function changeActive(Material $material, bool $active, string $action, string $messageKey): void
    {
        $attributes = DB::transaction(function () use ($material, $active, $action, $messageKey) {
            $locked = Material::query()->whereKey($material->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->is_active !== $active) {
                $locked->update(['is_active' => $active]);

                $this->audit($action, $locked, __($messageKey, ['name' => $locked->name]));
            }

            return $locked->getAttributes();
        });

        $material->setRawAttributes($attributes, true);
    }

    /**
     * Catat penghapusan yang ditolak sebagai REJECTED, lalu kembalikan exception-nya untuk dilempar.
     * Dipanggil di luar transaksi (sebelum dimulai atau setelah di-rollback) supaya catatan tetap ada.
     */
    private function deletionRejected(Material $material, ?QueryException $previous = null): MasterDataInUseException
    {
        $message = __('master-data.materials.in_use');

        $this->audit('MATERIAL_DELETED', $material, $message, AuditLog::RESULT_REJECTED);

        return new MasterDataInUseException($message, 0, $previous);
    }
}
