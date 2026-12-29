<?php

namespace App\Exceptions;

use LogicException;

/**
 * Log audit bersifat append-only (FR-021): entri yang sudah tercatat tidak boleh diubah atau dihapus melalui aplikasi.
 */
class AuditLogImmutableException extends LogicException
{
    public static function update(): self
    {
        return new self('Log audit bersifat tetap dan tidak dapat diubah.');
    }

    public static function delete(): self
    {
        return new self('Log audit bersifat tetap dan tidak dapat dihapus.');
    }
}
