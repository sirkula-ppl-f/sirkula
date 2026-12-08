<?php

namespace App\Http\Requests;

class UpdateListingRequest extends StoreListingRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), ['fotos' => 'nullable|array|max:5']);
    }
}
