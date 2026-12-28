<?php

namespace App\Notifications;

use App\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ListingApprovedNotification extends Notification
{
    use Queueable;

    public function __construct(public Listing $listing, public ?int $reviewId = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $suffix = $this->reviewId !== null
            ? "review:{$this->reviewId}"
            : (string) ($this->listing->updated_at?->timestamp ?? 0);

        return [
            'type' => 'listing_approved',
            'dedupe_key' => "listing_approved:{$this->listing->id}:{$suffix}",
            'title' => 'Listing disetujui',
            'message' => "{$this->listing->title} sudah tayang di katalog.",
            'url' => route('catalog.show', $this->listing),
        ];
    }
}
