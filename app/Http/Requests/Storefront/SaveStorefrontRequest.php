<?php

namespace App\Http\Requests\Storefront;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validasi buat dan ubah etalase (FR-009). Dipakai bersama karena aturannya sama;
 * pada ubah, slug milik etalase sendiri dikecualikan dari aturan unik.
 */
class SaveStorefrontRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->slug)) {
            $this->merge(['slug' => Str::lower(trim($this->slug))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'min:3', 'max:100'],
            'slug' => [
                'required',
                'string',
                'min:3',
                'max:60',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('storefronts', 'slug')->ignore($this->user()?->storefront?->id),
            ],
            'cerita' => ['required', 'string', 'min:10', 'max:1000'],
            'wilayah_id' => ['required', 'exists:regions,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Alamat etalase hanya boleh berisi huruf kecil, angka, dan tanda hubung (contoh: kriya-lembang).',
            'slug.unique' => 'Alamat etalase ini sudah dipakai. Coba alamat lain.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama' => 'nama toko',
            'slug' => 'alamat etalase',
            'cerita' => 'cerita usaha',
            'wilayah_id' => 'wilayah asal',
        ];
    }
}
