<?php

namespace App\Notifications;

use App\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ListingApprovedNotification extends Notification
{
    use Queueable;

    public function __construct(public Listing $listing) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'listing_approved',
            'title' => 'Listing disetujui',
            'message' => "{$this->listing->title} sudah tayang di katalog.",
            'url' => route('catalog.show', $this->listing),
        ];
    }
}
