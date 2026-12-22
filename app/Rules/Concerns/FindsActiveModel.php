<?php

namespace App\Rules\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Cari data master aktif (kategori, material) dari nilai input untuk rule validasi.
 *
 * Class pemakai mendefinisikan MESSAGE_KEY, awalan kunci lang pesan gagal, misalnya
 * 'validation.active_material' untuk 'validation.active_material.missing' dan '.inactive'.
 */
trait FindsActiveModel
{
    /**
     * Model aktif dengan id $value. Bila tidak ada, $fail dipanggil dengan pesan "missing"; bila
     * nonaktif, dengan pesan "inactive". Keduanya mengembalikan null.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return TModel|null
     */
    private function findActive(string $model, mixed $value, Closure $fail): ?Model
    {
        // Nilai yang bukan bilangan bulat positif dianggap tidak ditemukan.
        $isId = is_int($value) || (is_string($value) && ctype_digit($value));
        $found = $isId ? $model::query()->find((int) $value) : null;

        if ($found === null) {
            $fail(self::MESSAGE_KEY.'.missing')->translate();

            return null;
        }

        if (! $found->is_active) {
            $fail(self::MESSAGE_KEY.'.inactive')->translate();

            return null;
        }

        return $found;
    }
}
