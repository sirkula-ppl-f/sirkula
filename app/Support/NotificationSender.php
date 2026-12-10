<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

class NotificationSender
{
    public static function send(?User $user, Notification $notification): void
    {
        if ($user === null) {
            return;
        }

        DB::afterCommit(function () use ($user, $notification) {
            try {
                $key = $notification->toArray($user)['dedupe_key'] ?? null;

                if ($key !== null && $user->notifications()->where('data->dedupe_key', $key)->exists()) {
                    return;
                }

                $user->notify($notification);
            } catch (Throwable $e) {
                // Gagal kirim notifikasi hanya dicatat, tidak boleh membatalkan pembayaran.
                report($e);
            }
        });
    }
}
