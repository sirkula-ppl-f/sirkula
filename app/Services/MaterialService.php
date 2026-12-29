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
        DB::transaction(function () use ($material) {
            $material->update(['is_active' => false]);

            $this->audit('MATERIAL_DEACTIVATED', $material, __('master-data.materials.deactivated', ['name' => $material->name]));
        });
    }

    public function activate(Material $material): void
    {
        DB::transaction(function () use ($material) {
            $material->update(['is_active' => true]);

            $this->audit('MATERIAL_ACTIVATED', $material, __('master-data.materials.activated', ['name' => $material->name]));
        });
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

        try {
            DB::transaction(function () use ($material) {
                $material->delete();

                $this->audit('MATERIAL_DELETED', $material, __('master-data.materials.deleted', ['name' => $material->name]));
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            throw $this->deletionRejected($material, $e);
        }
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
