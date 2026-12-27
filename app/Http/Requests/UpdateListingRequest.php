<?php

namespace App\Http\Requests;

use App\Models\Listing;
use Illuminate\Validation\Rule;

class UpdateListingRequest extends StoreListingRequest
{
    /**
     * Hanya pemilik listing yang boleh mengubahnya. Dicek sebelum validasi
     * agar bukan pemilik langsung mendapat 403, bukan pesan validasi.
     */
    public function authorize(): bool
    {
        /** @var Listing $listing */
        $listing = $this->route('listing');

        return $this->user() !== null && $listing->user_id === $this->user()->id;
    }

    public function rules(): array
    {
        /** @var Listing $listing */
        $listing = $this->route('listing');

        return array_merge(parent::rules(), [
            // Tipe listing tidak bisa diganti setelah dibuat.
            'tipe' => ['required', Rule::in([$listing->listing_type])],
            'fotos' => 'nullable|array|max:5',
        ]);
    }
}
