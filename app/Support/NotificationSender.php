<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

class NotificationSender
{
    public static function send(?User $user, Notification $notification, string $dedupeKey): void
    {
        if ($user === null) {
            return;
        }

        DB::afterCommit(function () use ($user, $notification, $dedupeKey) {
            try {
                $exists = $user->notifications()
                    ->where('data->dedupe_key', $dedupeKey)
                    ->exists();

                if (! $exists) {
                    $user->notify($notification);
                }
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
