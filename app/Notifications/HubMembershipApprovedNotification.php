<?php

namespace App\Notifications;

use App\Models\Hub;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class HubMembershipApprovedNotification extends Notification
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
            'type' => 'hub_membership_approved',
            'dedupe_key' => "hub_member_approved:{$this->hub->id}",
            'title' => 'Keanggotaan hub disetujui',
            'message' => "Kamu sekarang anggota {$this->hub->name}.",
            'url' => route('notifications.index'),
        ];
    }
}
