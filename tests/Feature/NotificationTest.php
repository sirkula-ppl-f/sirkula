<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Notifications\ListingApprovedNotification;
use App\Support\NotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Tests\Support\InteractsWithMidtrans;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use InteractsWithMidtrans;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMidtrans();
    }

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

        NotificationSender::send(
            $owner,
            new ListingApprovedNotification(Listing::factory()->create())
        );

        $notification = $owner->notifications()->firstOrFail();

        $this->actingAs($other)
            ->get(route('notifications.read', $notification->id))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_filter_hanya_menampilkan_notifikasi_belum_dibaca(): void
    {
        $user = User::factory()->create();

        NotificationSender::send(
            $user,
            new ListingApprovedNotification(Listing::factory()->create())
        );

        NotificationSender::send(
            $user,
            new ListingApprovedNotification(Listing::factory()->create())
        );

        $notifications = $user->notifications()->get();

        $this->assertCount(2, $notifications);

        $notifications->first()->markAsRead();

        $this->actingAs($user)
            ->get(route('notifications.index', ['filter' => 'unread']))
            ->assertOk()
            ->assertSee('Belum dibaca (1)');
    }

    public function test_user_dapat_membaca_notifikasi(): void
    {
        $user = User::factory()->create();

        NotificationSender::send(
            $user,
            new ListingApprovedNotification(Listing::factory()->create())
        );

        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->get(route('notifications.read', $notification->id))
            ->assertRedirect($notification->data['url'] ?? route('notifications.index'));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_user_dapat_menandai_semua_notifikasi_sebagai_dibaca(): void
    {
        $user = User::factory()->create();

        NotificationSender::send(
            $user,
            new ListingApprovedNotification(Listing::factory()->create())
        );

        NotificationSender::send(
            $user,
            new ListingApprovedNotification(Listing::factory()->create())
        );

        $this->assertSame(2, $user->unreadNotifications()->count());

        $this->actingAs($user)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_badge_menampilkan_jumlah_notifikasi_belum_dibaca(): void
    {
        $user = User::factory()->create();

        NotificationSender::send(
            $user,
            new ListingApprovedNotification(Listing::factory()->create())
        );

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Belum dibaca (1)');
    }

    public function test_pembayaran_berhasil_mengirim_notifikasi_ke_pembeli_dan_penjual(): void
    {
        $order = $this->orderDenganPayment();

        $payload = $this->notification($order);

        $this->postJson(route('payments.webhook'), $payload)
            ->assertOk()
            ->assertJson(['status' => 'accepted']);

        $this->assertSame(
            1,
            $order->buyer->notifications()
                ->where('data->type', 'payment_paid')
                ->count()
        );

        $this->assertSame(
            1,
            $order->seller->notifications()
                ->where('data->type', 'payment_paid')
                ->count()
        );

        $this->postJson(route('payments.webhook'), $payload)
            ->assertOk()
            ->assertJson(['status' => 'duplicate']);

        $this->assertSame(
            1,
            $order->buyer->notifications()
                ->where('data->type', 'payment_paid')
                ->count()
        );

        $this->assertSame(
            1,
            $order->seller->notifications()
                ->where('data->type', 'payment_paid')
                ->count()
        );
    }
}
