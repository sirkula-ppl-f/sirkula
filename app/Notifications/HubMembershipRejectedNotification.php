<?php

namespace App\Notifications;

use App\Models\Hub;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class HubMembershipRejectedNotification extends Notification
{
    use Queueable;

    public function __construct(public Hub $hub) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'hub_membership_rejected',
            'dedupe_key' => "hub_member_rejected:{$this->hub->id}",
            'title' => 'Keanggotaan hub ditolak',
            'message' => "Permintaan bergabung ke {$this->hub->name} belum disetujui.",
            'url' => route('notifications.index'),
        ];
    }
}
