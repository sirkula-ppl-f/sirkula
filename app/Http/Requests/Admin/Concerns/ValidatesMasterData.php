<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Rules\UniqueCaseInsensitive;
use Illuminate\Support\Str;

/**
 * Bagian yang sama di form tambah/ubah data master (kategori dan material).
 */
trait ValidatesMasterData
{
    /**
     * Akses sudah dijaga middleware role:ADMIN di route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rapikan nama: spasi di awal/akhir dibuang dan spasi ganda dijadikan satu.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    /**
     * Aturan name (unik tanpa membedakan huruf besar/kecil di $table) dan description.
     *
     * Di route ubah, parameter $routeParameter berisi data yang sedang diubah, jadi namanya sendiri tidak
     * dianggap duplikat. Di route tambah parameter itu tidak ada (null).
     *
     * @return array<string, mixed>
     */
    protected function nameAndDescriptionRules(string $table, string $routeParameter): array
    {
        return [
            'name' => ['required', 'string', 'max:100', new UniqueCaseInsensitive($table, 'name', $this->route($routeParameter)?->id)],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
