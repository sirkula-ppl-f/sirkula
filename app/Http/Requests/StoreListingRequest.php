<?php

namespace App\Http\Requests;

use App\Enums\HubMembershipStatus;
use App\Enums\ItemCondition;
use App\Enums\ListingType;
use App\Models\Category;
use App\Models\HubMembership;
use App\Rules\ActiveMaterial;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreListingRequest extends FormRequest
{
    /**
     * Tipe listing yang sudah bisa dibuat warga.
     * PRELOVED (PBI-07) dan RECYCLABLE (PBI-08). UPCYCLE menyusul di PBI-09.
     *
     * @return list<ListingType>
     */
    public static function tipeTersedia(): array
    {
        return [ListingType::Preloved, ListingType::Recyclable, ListingType::Upcycle];
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function tipeListing(): ListingType
    {
        return ListingType::tryFrom((string) $this->input('tipe')) ?? ListingType::Preloved;
    }

    public function rules(): array
    {
        $tipe = $this->tipeListing();

        return [
            'tipe' => ['required', Rule::in(array_map(fn (ListingType $t) => $t->value, static::tipeTersedia()))],
            'kondisi' => ['required', Rule::enum(ItemCondition::class)],
            'stok' => 'required|integer|min:1',

            'judul' => 'required|string|max:255',
            'kategori_id' => [
                'required',
                Rule::exists('categories', 'id')->where('is_active', true),
                function (string $attribute, mixed $value, Closure $fail) use ($tipe): void {
                    $berlaku = Category::query()
                        ->forListingType($tipe)
                        ->whereKey($value)
                        ->exists();

                    if (! $berlaku) {
                        $fail('Kategori tidak berlaku untuk '.strtolower($tipe->label()).'.');
                    }
                },
            ],
            'harga' => ['required', 'integer', 'min:0'],
            'wilayah_id' => 'required|exists:regions,id',
            'hub_id' => [
                'required',
                Rule::exists('hubs', 'id')
                    ->where('region_id', $this->wilayah_id)
                    ->where('status', 'ACTIVE'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $approved = HubMembership::query()
                        ->where('hub_id', $value)
                        ->where('user_id', $this->user()?->id)
                        ->where('status', HubMembershipStatus::Approved->value)
                        ->exists();

                    if (! $approved) {
                        $fail(__('hub-membership.validation.approved_required', [], 'id'));
                    }
                },
            ],
            'deskripsi' => 'required|string',

            // Khusus Material Daur Ulang (FR-010): dijual per lot, jenis material dan berat wajib.
            // Untuk tipe lain kedua field ini diabaikan (tidak ikut tersimpan).
            'material_id' => ['exclude_unless:tipe,'.ListingType::Recyclable->value, 'required', new ActiveMaterial],
            'berat_per_lot' => ['exclude_unless:tipe,'.ListingType::Recyclable->value, 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],

            'storefront_id' => [
                'exclude_unless:tipe,'.ListingType::Upcycle->value,
                'required',
                Rule::exists('storefronts', 'id')->where('user_id', $this->user()?->id),
            ],

            'fotos' => 'required|array|min:1|max:5',
            'fotos.*' => 'image|mimes:jpeg,png,jpg|max:2048',
        ];
    }

    public function messages(): array
    {
        return [
            'material_id.required' => 'Jenis material wajib dipilih untuk tipe Material Daur Ulang.',
            'berat_per_lot.required' => 'Berat per lot wajib diisi untuk tipe Material Daur Ulang.',
            'berat_per_lot.numeric' => 'Berat per lot harus berupa angka.',
            'berat_per_lot.decimal' => 'Berat per lot maksimal 2 angka di belakang koma.',
            'berat_per_lot.min' => 'Berat per lot harus lebih dari 0 kg.',
            'berat_per_lot.max' => 'Berat per lot terlalu besar.',
            'fotos.max' => 'Maksimal foto yang dapat diunggah adalah 5 foto.',
            'fotos.*.max' => 'Ukuran setiap foto maksimal adalah 2 MB.',
            'fotos.*.mimes' => 'Format foto harus berupa JPEG atau PNG.',
            'fotos.*.image' => 'File yang diunggah harus berupa gambar.',
            'storefront_id.required' => 'Etalase wajib dipilih untuk produk upcycle.',
            'storefront_id.exists' => 'Etalase tidak valid. Pilih etalase milikmu.',
        ];
    }

    public function attributes(): array
    {
        return [
            'tipe' => 'jenis listing',
            'judul' => 'judul listing',
            'kategori_id' => 'kategori',
            'kondisi' => 'kondisi',
            'harga' => 'harga',
            'stok' => 'stok',
            'wilayah_id' => 'wilayah',
            'hub_id' => 'hub komunitas',
            'deskripsi' => 'deskripsi',
            'material_id' => 'jenis material',
            'berat_per_lot' => 'berat per lot',
            'storefront_id' => 'etalase',
            'fotos' => 'foto produk',
            'fotos.*' => 'foto produk',
        ];
    }
}
