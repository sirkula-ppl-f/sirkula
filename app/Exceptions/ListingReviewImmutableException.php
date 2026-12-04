<?php

namespace App\Exceptions;

use LogicException;

class ListingReviewImmutableException extends LogicException
{
    public static function update(): self
    {
        return new self(__('listing-verification.immutable.update', [], 'id'));
    }

    public static function delete(): self
    {
        return new self(__('listing-verification.immutable.delete', [], 'id'));
    }
}
