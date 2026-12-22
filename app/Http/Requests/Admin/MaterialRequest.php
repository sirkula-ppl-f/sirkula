<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesMasterData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah dan ubah material. Saat mengubah, nama material itu sendiri tidak dianggap duplikat.
 */
class MaterialRequest extends FormRequest
{
    use ValidatesMasterData;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->nameAndDescriptionRules('materials', 'material');
    }
}
