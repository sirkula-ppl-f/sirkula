<?php

namespace App\Enums;

enum ListingVerificationAction: string
{
    case Approve = 'APPROVED';
    case Reject = 'REJECTED';

    public function label(): string
    {
        return __('listing-verification.action.'.$this->value, [], 'id');
    }
}
