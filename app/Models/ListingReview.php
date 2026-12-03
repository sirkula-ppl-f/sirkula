<?php

namespace App\Models;

use App\Enums\ListingVerificationAction;
use App\Exceptions\ListingReviewImmutableException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['listing_id', 'action', 'reason', 'manager_id', 'previous_status'])]
class ListingReview extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw ListingReviewImmutableException::update());
        static::deleting(fn () => throw ListingReviewImmutableException::delete());
    }

    protected function casts(): array
    {
        return [
            'action' => ListingVerificationAction::class,
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
