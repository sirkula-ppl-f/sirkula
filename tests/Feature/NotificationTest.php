<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Notifications\ListingApprovedNotification;
use App\Support\NotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifikasi_terkirim_dan_tampil_di_halaman_milik_sendiri(): void
    {
        $user = User::factory()->create();
        $listing = Listing::factory()->create();

        NotificationSender::send($user, new ListingApprovedNotification($listing));

        $this->assertSame(1, $user->notifications()->count());

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Listing disetujui');
    }

    public function test_notifikasi_yang_sama_tidak_dobel(): void
    {
        $user = User::factory()->create();
        $listing = Listing::factory()->create();

        foreach (range(1, 5) as $_) {
            NotificationSender::send($user, new ListingApprovedNotification($listing));
        }

        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_kegagalan_notifikasi_tidak_melempar_error(): void
    {
        $user = User::factory()->create();

        $rusak = new class extends Notification
        {
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            public function toArray(object $notifiable): array
            {
                throw new \RuntimeException('simulasi gagal kirim');
            }
        };

        NotificationSender::send($user, $rusak);

        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_user_tidak_bisa_membuka_notifikasi_milik_orang_lain(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        NotificationSender::send($owner, new ListingApprovedNotification(Listing::factory()->create()));
        $notification = $owner->notifications()->firstOrFail();

        $this->actingAs($other)
            ->get(route('notifications.read', $notification->id))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }
}
