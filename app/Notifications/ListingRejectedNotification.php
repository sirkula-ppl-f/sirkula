<?php

namespace App\Notifications;

use App\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ListingRejectedNotification extends Notification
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
            'type' => 'listing_rejected',
            'dedupe_key' => "listing_rejected:{$this->listing->id}:{$this->listing->updated_at->timestamp}",
            'title' => 'Listing ditolak',
            'message' => "{$this->listing->title} belum disetujui oleh pengelola Hub.",
            'url' => route('notifications.index'),
        ];
    }
}
