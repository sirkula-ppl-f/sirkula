<?php

namespace App\Http\Requests;

use App\Enums\HubMembershipStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewHubMembershipRequest extends FormRequest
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
            'decision' => [
                'required',
                Rule::in([
                    HubMembershipStatus::Approved->value,
                    HubMembershipStatus::Rejected->value,
                ]),
            ],
            'reason' => [
                Rule::requiredIf($this->input('decision') === HubMembershipStatus::Rejected->value),
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'decision' => 'keputusan',
            'reason' => 'alasan penolakan',
        ];
    }
}
