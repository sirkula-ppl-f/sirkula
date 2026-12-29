<?php

namespace App\Notifications;

use App\Models\Hub;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class HubManagerAssignedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Hub $hub,
        public ?string $dedupeSuffix = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $suffix = $this->dedupeSuffix ?? (string) now()->timestamp;

        return [
            'type' => 'hub_manager_assigned',
            'dedupe_key' => "hub_manager_assigned:{$this->hub->id}:{$notifiable->id}:{$suffix}",
            'title' => 'Ditugaskan sebagai Pengelola Hub',
            'message' => "Kamu ditugaskan sebagai pengelola {$this->hub->name}. Kamu dapat meninjau pengajuan keanggotaan dan verifikasi listing di hub ini.",
            'url' => route('manager.hub-memberships.index'),
        ];
    }
}
