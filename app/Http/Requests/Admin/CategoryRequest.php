<?php

namespace App\Http\Requests\Admin;

use App\Enums\ListingType;
use App\Http\Requests\Admin\Concerns\ValidatesMasterData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah dan ubah kategori. Saat mengubah, nama kategori itu sendiri tidak dianggap duplikat.
 */
class CategoryRequest extends FormRequest
{
    use ValidatesMasterData;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->nameAndDescriptionRules('categories', 'category'),
            'listing_types' => ['required', 'array', 'min:1'],
            'listing_types.*' => [Rule::enum(ListingType::class)],
        ];
    }
}
