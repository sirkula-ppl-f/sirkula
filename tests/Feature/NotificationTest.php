<?php

namespace Tests\Feature;

use App\Enums\HubMembershipStatus;
use App\Enums\ListingType;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\HubMembership;
use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Notifications\ListingApprovedNotification;
use App\Services\CheckoutService;
use App\Services\HubService;
use App\Support\NotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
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

    public function test_halaman_notifikasi_tidak_memiliki_h1_ganda(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('<title>Notifikasi · Sirkula</title>', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_penugasan_pengelola_hub_mengirim_notifikasi(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->create();
        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $hub = Hub::create([
            'name' => 'Hub Telkom',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Telekomunikasi',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($admin);
        app(HubService::class)->assignManager($hub, $manager->id);

        $notification = $manager->notifications()->where('data->type', 'hub_manager_assigned')->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('Hub Telkom', $notification->data['message']);
    }

    public function test_pengajuan_listing_baru_mengirim_notifikasi_ke_pengelola_hub(): void
    {
        Storage::fake('public');

        $region = Region::create(['name' => 'Jawa Barat', 'code' => '32']);
        $hub = Hub::create([
            'name' => 'Hub Telkom',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Telekomunikasi',
            'status' => 'ACTIVE',
        ]);
        $manager = User::factory()->create();
        $seller = User::factory()->create();
        $category = Category::factory()->forTypes(ListingType::Preloved)->create();

        HubManager::create([
            'hub_id' => $hub->id,
            'user_id' => $manager->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        HubMembership::create([
            'hub_id' => $hub->id,
            'user_id' => $seller->id,
            'status' => HubMembershipStatus::Approved,
            'requested_at' => now(),
            'reviewed_at' => now(),
        ]);

        $this->actingAs($seller)
            ->post(route('listings.store'), [
                'tipe' => 'PRELOVED',
                'judul' => 'Meja Lipat Kayu',
                'kategori_id' => $category->id,
                'kondisi' => 'Baik',
                'harga' => 120000,
                'stok' => 1,
                'wilayah_id' => $region->id,
                'hub_id' => $hub->id,
                'deskripsi' => 'Kondisi kokoh.',
                'action' => 'submit',
                'fotos' => [UploadedFile::fake()->image('meja.jpg')],
            ])
            ->assertSessionHasNoErrors();

        $notification = $manager->notifications()->where('data->type', 'listing_submitted_for_review')->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('Meja Lipat Kayu', $notification->data['message']);
    }

    public function test_checkout_mengirim_notifikasi_pesanan_baru_ke_pembeli_dan_penjual(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::factory()->create([
            'user_id' => $seller->id,
            'listing_type' => ListingType::Preloved->value,
            'price' => 50000,
            'stock' => 3,
        ]);

        CartItem::query()->create([
            'user_id' => $buyer->id,
            'listing_id' => $listing->id,
            'quantity' => 1,
            'price_seen' => 50000,
        ]);

        $service = app(CheckoutService::class);
        $preview = $service->preview($buyer, $seller->id);
        $order = $service->checkout($buyer, $seller->id, 'notif-checkout-key-001', $preview['preview_hash']);

        $this->assertSame(1, $seller->notifications()->where('data->type', 'order_created')->count());
        $this->assertSame(1, $buyer->notifications()->where('data->type', 'order_created')->count());
        $this->assertStringContainsString(
            $order->order_number,
            $seller->notifications()->where('data->type', 'order_created')->first()->data['message']
        );
    }
}
