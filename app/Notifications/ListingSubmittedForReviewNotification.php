<?php

namespace App\Notifications;

use App\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ListingSubmittedForReviewNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Listing $listing,
        public ?string $dedupeSuffix = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $suffix = $this->dedupeSuffix ?? (string) ($this->listing->updated_at?->timestamp ?? now()->timestamp);

        return [
            'type' => 'listing_submitted_for_review',
            'dedupe_key' => "listing_submitted:{$this->listing->id}:{$notifiable->id}:{$suffix}",
            'title' => 'Listing baru menunggu verifikasi',
            'message' => "Listing \"{$this->listing->title}\" diajukan dan menunggu verifikasi pengelola hub.",
            'url' => route('manager.listing-verification.show', $this->listing),
        ];
    }
}
