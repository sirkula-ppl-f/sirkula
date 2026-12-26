<?php

namespace App\Notifications;

use App\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ListingRejectedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Listing $listing,
        public ?string $reason = null,
        public ?int $reviewId = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $message = "{$this->listing->title} belum disetujui oleh pengelola Hub.";

        if (filled($this->reason)) {
            $message .= " Alasan: {$this->reason}";
        }

        $suffix = $this->reviewId !== null
            ? "review:{$this->reviewId}"
            : (string) ($this->listing->updated_at?->timestamp ?? 0);

        return [
            'type' => 'listing_rejected',
            'dedupe_key' => "listing_rejected:{$this->listing->id}:{$suffix}",
            'title' => 'Listing ditolak',
            'message' => $message,
            'url' => route('listings.index', ['status' => 'ditolak']),
        ];
    }
}
