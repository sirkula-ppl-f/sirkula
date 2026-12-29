<?php

namespace App\Services;

final readonly class ActivityFilters
{
    public function __construct(public string $period, public string $role) {}
}
