<?php

namespace App\Http\Requests;

use App\Enums\ListingVerificationAction;
use App\Services\ListingVerificationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VerifyListingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(ListingVerificationAction::class)],
            'revision_token' => ['required', 'string'],
            'reason' => [
                Rule::requiredIf($this->input('action') === ListingVerificationAction::Reject->value),
                'nullable',
                'string',
                'min:'.ListingVerificationService::REASON_MIN,
                'max:'.ListingVerificationService::REASON_MAX,
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'action' => 'keputusan verifikasi',
            'revision_token' => 'penanda revisi',
            'reason' => 'alasan penolakan',
        ];
    }
}
