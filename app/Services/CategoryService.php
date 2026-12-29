<?php

namespace App\Services;

use App\Enums\ListingType;
use App\Exceptions\MasterDataInUseException;
use App\Models\AuditLog;
use App\Models\Category;
use App\Services\Concerns\HandlesMasterData;
use App\Services\Concerns\RecordsAuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    use HandlesMasterData, RecordsAuditLog;

    public const PER_PAGE = 15;

    /**
     * Daftar kategori untuk halaman admin, beserta tipe listing dan status dipakai (tanpa N+1).
     *
     * @param  array{search?: ?string, active?: ?bool, type?: ?ListingType}  $filters
     * @return LengthAwarePaginator<int, Category>
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $query = Category::query()->withInUse()->with('categoryListingTypes');

        $this->searchName($query, $filters['search'] ?? null);

        if (isset($filters['active'])) {
            $query->where($query->qualifyColumn('is_active'), $filters['active']);
        }

        if (isset($filters['type'])) {
            $query->forListingType($filters['type']);
        }

        return $query->orderBy($query->qualifyColumn('name'))
            ->orderBy($query->qualifyColumn('id'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * @param  array{name: string, description?: ?string, listing_types: array<int, ListingType|string>}  $data
     */
    public function create(array $data): Category
    {
        $types = $this->toListingTypes($data['listing_types']);

        return DB::transaction(function () use ($data, $types) {
            $category = Category::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug(Category::query(), $data['name'], 'kategori'),
                'description' => $data['description'] ?? null,
            ]);

            $this->addListingTypes($category, $types);

            $this->audit('CATEGORY_CREATED', $category, __('master-data.categories.created', ['name' => $category->name]));

            return $category;
        });
    }

    /**
     * Ubah nama, deskripsi, dan tipe listing. Slug tidak pernah berubah.
     *
     * Tipe listing yang masih dipakai listing dengan kategori ini tidak boleh dihapus.
     *
     * @param  array{name: string, description?: ?string, listing_types: array<int, ListingType|string>}  $data
     *
     * @throws ValidationException
     */
    public function update(Category $category, array $data): Category
    {
        $types = $this->toListingTypes($data['listing_types']);

        return DB::transaction(function () use ($category, $data, $types) {
            $current = $category->listingTypes();
            $removed = $current->reject(fn (ListingType $type) => $types->contains($type));
            $added = $types->reject(fn (ListingType $type) => $current->contains($type));

            $this->ensureTypesRemovable($category, $removed);

            $category->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
            ]);

            $this->syncListingTypes($category, $removed, $added);

            $this->audit('CATEGORY_UPDATED', $category, __('master-data.categories.updated', ['name' => $category->name]));

            return $category->unsetRelation('categoryListingTypes');
        });
    }

    /**
     * Nonaktifkan kategori. Listing lama tetap menunjuk kategori ini; data lain tidak diubah.
     */
    public function deactivate(Category $category): void
    {
        $this->changeActive($category, false, 'CATEGORY_DEACTIVATED', 'master-data.categories.deactivated');
    }

    public function activate(Category $category): void
    {
        $this->changeActive($category, true, 'CATEGORY_ACTIVATED', 'master-data.categories.activated');
    }

    /**
     * Hapus kategori yang belum dipakai.
     *
     * Bila database menolak karena foreign key dari tabel lain (misalnya listing dibuat tepat
     * sebelum dihapus), penolakan itu juga dilaporkan sebagai "sudah dipakai".
     *
     * @throws MasterDataInUseException
     */
    public function delete(Category $category): void
    {
        if ($category->isInUse()) {
            throw $this->deletionRejected($category);
        }

        $deleted = false;

        try {
            DB::transaction(function () use ($category, &$deleted) {
                $category->categoryListingTypes()->delete();
                $category->delete();
                $deleted = true;

                $this->audit('CATEGORY_DELETED', $category, __('master-data.categories.deleted', ['name' => $category->name]));
            });
        } catch (QueryException $e) {
            // Setelah kategori terhapus, error 23000 berasal dari penulisan audit, bukan dari data yang dipakai.
            if ($deleted || $e->getCode() !== '23000') {
                throw $e;
            }

            throw $this->deletionRejected($category, $e);
        }
    }

    /**
     * Ubah is_active dengan baris terkunci (pola HubService::archive()). Bila statusnya sudah sesuai,
     * tidak ada yang diubah atau dicatat. $category ikut memuat status terbaru dari database.
     */
    private function changeActive(Category $category, bool $active, string $action, string $messageKey): void
    {
        $attributes = DB::transaction(function () use ($category, $active, $action, $messageKey) {
            $locked = Category::query()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->is_active !== $active) {
                $locked->update(['is_active' => $active]);

                $this->audit($action, $locked, __($messageKey, ['name' => $locked->name]));
            }

            return $locked->getAttributes();
        });

        $category->setRawAttributes($attributes, true);
    }

    /**
     * Catat penghapusan yang ditolak sebagai REJECTED, lalu kembalikan exception-nya untuk dilempar.
     * Dipanggil di luar transaksi (sebelum dimulai atau setelah di-rollback) supaya catatan tetap ada.
     */
    private function deletionRejected(Category $category, ?QueryException $previous = null): MasterDataInUseException
    {
        $message = __('master-data.categories.in_use');

        $this->audit('CATEGORY_DELETED', $category, $message, AuditLog::RESULT_REJECTED);

        return new MasterDataInUseException($message, 0, $previous);
    }

    /**
     * @param  array<int, ListingType|string>  $values
     * @return Collection<int, ListingType>
     */
    private function toListingTypes(array $values): Collection
    {
        return collect($values)
            ->map(fn (ListingType|string $value) => $value instanceof ListingType ? $value : ListingType::from($value))
            ->unique(fn (ListingType $type) => $type->value)
            ->values();
    }

    /**
     * Tolak penghapusan tipe listing yang masih dipakai listing dengan kategori ini.
     *
     * @param  Collection<int, ListingType>  $removed
     *
     * @throws ValidationException
     */
    private function ensureTypesRemovable(Category $category, Collection $removed): void
    {
        $blocked = $category->listingTypesInUse()->filter(fn (ListingType $type) => $removed->contains($type));

        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages([
                'listing_types' => __('master-data.categories.type_in_use', [
                    'types' => $blocked->map(fn (ListingType $type) => $type->label())->join(', ', ' dan '),
                ]),
            ]);
        }
    }

    /**
     * Hapus tipe $removed, tambah tipe $added, dan perbarui updated_at kategori bila ada perubahan.
     *
     * @param  Collection<int, ListingType>  $removed
     * @param  Collection<int, ListingType>  $added
     */
    private function syncListingTypes(Category $category, Collection $removed, Collection $added): void
    {
        if ($removed->isNotEmpty()) {
            $category->categoryListingTypes()
                ->whereIn('listing_type', $removed->map(fn (ListingType $type) => $type->value))
                ->delete();
        }

        $this->addListingTypes($category, $added);

        if ($removed->isNotEmpty() || $added->isNotEmpty()) {
            $category->touch();
        }
    }

    /**
     * @param  Collection<int, ListingType>  $types
     */
    private function addListingTypes(Category $category, Collection $types): void
    {
        $category->categoryListingTypes()->createMany(
            $types->map(fn (ListingType $type) => ['listing_type' => $type])->all()
        );
    }
}
