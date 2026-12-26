<?php

namespace App\Notifications;

use App\Models\Hub;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class HubMembershipRejectedNotification extends Notification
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
        $message = "Permintaan bergabung ke {$this->hub->name} belum disetujui.";

        if (filled($this->reason)) {
            $message .= " Alasan: {$this->reason}";
        }

        return [
            'type' => 'hub_membership_rejected',
            'dedupe_key' => "hub_member_rejected:{$this->hub->id}{$suffix}",
            'title' => 'Keanggotaan hub ditolak',
            'message' => $message,
            'url' => route('hub-memberships.index'),
        ];
    }
}
