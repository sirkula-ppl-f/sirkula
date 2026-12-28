<?php

namespace App\Notifications;

use App\Models\Hub;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class HubMembershipApprovedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Hub $hub,
        public ?string $reason = null,
        public ?string $dedupeSuffix = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $suffix = $this->dedupeSuffix !== null ? ":{$this->dedupeSuffix}" : '';
        $message = "Kamu sekarang anggota {$this->hub->name}.";

        if (filled($this->reason)) {
            $message .= " Catatan: {$this->reason}";
        }

        return [
            'type' => 'hub_membership_approved',
            'dedupe_key' => "hub_member_approved:{$this->hub->id}{$suffix}",
            'title' => 'Keanggotaan hub disetujui',
            'message' => $message,
            'url' => route('hub-memberships.index'),
        ];
    }
}
