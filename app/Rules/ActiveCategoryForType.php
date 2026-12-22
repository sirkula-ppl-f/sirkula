<?php

namespace App\Rules;

use App\Enums\ListingType;
use App\Models\Category;
use App\Rules\Concerns\FindsActiveModel;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Tolak category_id yang tidak ada, kategori nonaktif, atau kategori yang tidak berlaku
 * untuk tipe listing yang diberikan.
 *
 * Contoh di FormRequest listing baru (PBI-07/08):
 *
 *     public function rules(): array
 *     {
 *         return [
 *             'category_id' => ['required', 'integer', new ActiveCategoryForType(ListingType::Preloved)],
 *             'material_id' => ['required', 'integer', new ActiveMaterial],
 *         ];
 *     }
 *
 * Bila tipe listing dipilih di form yang sama, validasi tipe dulu lalu buat rule dari
 * ListingType::tryFrom($this->input('listing_type')) (jangan from(), karena input bisa tidak valid).
 */
class ActiveCategoryForType implements ValidationRule
{
    use FindsActiveModel;

    private const MESSAGE_KEY = 'validation.active_category';

    public function __construct(private ListingType $type) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $category = $this->findActive(Category::class, $value, $fail);

        if ($category !== null && ! $category->listingTypes()->contains($this->type)) {
            $fail(self::MESSAGE_KEY.'.type')->translate(['type' => $this->type->label()]);
        }
    }
}
