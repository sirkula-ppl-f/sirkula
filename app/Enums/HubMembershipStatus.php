<?php

namespace App\Enums;

enum HubMembershipStatus: string
{
    case Pending = 'PENDING';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';

    public function label(): string
    {
        return __('hub-membership.status.'.$this->value, [], 'id');
    }
}
