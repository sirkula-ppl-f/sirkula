<?php

namespace App\Support;

use App\Models\User;

/**
 * Pelaku satu aksi moderasi listing (PBI-06): admin, alasan, dan request ID (RequestId::for()).
 *
 * Alasan dirapikan dengan trim(), sama dengan yang disimpan sebelumnya. Pemeriksaan peran admin dan
 * panjang request ID tetap dilakukan ListingModerationService saat aksi dijalankan.
 */
final readonly class ModerationContext
{
    public string $reason;

    public function __construct(
        public User $admin,
        string $reason,
        public string $requestId,
    ) {
        $this->reason = trim($reason);
    }

    /**
     * Kolom pelaku di listing_moderations.
     *
     * @return array{reason: string, admin_id: int, request_id: string}
     */
    public function moderationAttributes(): array
    {
        return [
            'reason' => $this->reason,
            'admin_id' => $this->admin->getKey(),
            'request_id' => $this->requestId,
        ];
    }
}
