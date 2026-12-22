<?php

namespace App\Rules;

use App\Models\Material;
use App\Rules\Concerns\FindsActiveModel;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Tolak material_id yang tidak ada atau material nonaktif.
 *
 * Contoh di FormRequest listing baru (PBI-07/08):
 *
 *     'material_id' => ['required', 'integer', new ActiveMaterial],
 */
class ActiveMaterial implements ValidationRule
{
    use FindsActiveModel;

    private const MESSAGE_KEY = 'validation.active_material';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $this->findActive(Material::class, $value, $fail);
    }
}
