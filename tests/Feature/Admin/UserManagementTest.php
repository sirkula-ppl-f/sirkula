<?php

namespace Tests\Feature\Admin;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use App\Support\RequestId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_dan_warga_tidak_bisa_mengakses_pengelolaan_pengguna(): void
    {
        $target = User::factory()->create();

        // Tamu diarahkan ke halaman login
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
        $this->post(route('admin.users.suspend', $target), ['reason' => 'Pelanggaran aturan'])->assertRedirect(route('login'));
        $this->post(route('admin.users.activate', $target), ['reason' => 'Banding diterima'])->assertRedirect(route('login'));

        // Warga mendapat 403 Forbidden
        $warga = User::factory()->create();

        $this->actingAs($warga)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($warga)->post(route('admin.users.suspend', $target), ['reason' => 'Pelanggaran aturan'])->assertForbidden();
        $this->actingAs($warga)->post(route('admin.users.activate', $target), ['reason' => 'Banding diterima'])->assertForbidden();
    }

    public function test_admin_dapat_melihat_daftar_pengguna_serta_mencari_dan_memfilter_status(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Utama']);
        $wargaAktif = User::factory()->create(['name' => 'Dewi Anggraini', 'email' => 'dewi@sirkula.test']);
        $wargaDitangguhkan = User::factory()->suspended()->create(['name' => 'Budi Hartono', 'email' => 'budi@sirkula.test']);

        // Tanpa filter: semua tampil
        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Dewi Anggraini')
            ->assertSee('Budi Hartono');

        // Filter status ACTIVE
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['status' => UserStatus::Active->value]))
            ->assertOk()
            ->assertSee('Dewi Anggraini')
            ->assertDontSee('budi@sirkula.test');

        // Filter status SUSPENDED
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['status' => UserStatus::Suspended->value]))
            ->assertOk()
            ->assertSee('Budi Hartono')
            ->assertDontSee('dewi@sirkula.test');

        // Pencarian nama atau email
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['search' => 'dewi@sirkula']))
            ->assertOk()
            ->assertSee('Dewi Anggraini')
            ->assertDontSee('Budi Hartono');

        // Filter tidak valid atau search berupa array di URL diabaikan tanpa error 500
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['status' => 'TIDAK_VALID', 'search' => ['a', 'b']]))
            ->assertOk()
            ->assertSee('Dewi Anggraini')
            ->assertSee('Budi Hartono');
    }

    public function test_admin_berhasil_menangguhkan_akun_warga_mencabut_sesi_dan_mencatat_audit_log(): void
    {
        $admin = User::factory()->admin()->create();
        $warga = User::factory()->create([
            'name' => 'Agus Pratama',
            'remember_token' => 'token-lama',
        ]);

        // Simulasikan sesi aktif milik warga di tabel sessions
        DB::table(config('session.table', 'sessions'))->insert([
            'id' => 'sesi-warga-123',
            'user_id' => $warga->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'payload',
            'last_activity' => now()->timestamp,
        ]);

        $response = $this->actingAs($admin)
            ->withHeader(RequestId::HEADER, 'req-suspend-0001')
            ->from(route('admin.users.index'))
            ->post(route('admin.users.suspend', $warga), [
                'reason' => 'Terbukti melakukan spam listing berulang kali.',
            ]);

        $response->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', "Akun pengguna {$warga->name} berhasil ditangguhkan.");

        $warga->refresh();
        $this->assertSame(UserStatus::Suspended, $warga->status);
        $this->assertNotSame('token-lama', $warga->remember_token);

        // Sesi warga di database harus terhapus
        $this->assertDatabaseMissing(config('session.table', 'sessions'), [
            'id' => 'sesi-warga-123',
        ]);

        // Audit log harus tercatat lengkap beserta request_id (FR-021)
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'USER_SUSPENDED',
            'entity_type' => User::class,
            'entity_id' => $warga->id,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => 'req-suspend-0001',
            'reason' => 'Terbukti melakukan spam listing berulang kali.',
        ]);
    }

    public function test_validasi_alasan_penangguhan_dan_pengaktifan_wajib_diisi(): void
    {
        $admin = User::factory()->admin()->create();
        $wargaAktif = User::factory()->create();
        $wargaSuspended = User::factory()->suspended()->create();

        // Alasan kosong saat suspend
        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $wargaAktif), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        // Alasan kurang dari 5 karakter saat suspend
        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $wargaAktif), ['reason' => 'abc'])
            ->assertSessionHasErrors('reason');

        $this->assertSame(UserStatus::Active, $wargaAktif->fresh()->status);

        // Alasan kosong saat activate
        $this->actingAs($admin)
            ->post(route('admin.users.activate', $wargaSuspended), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertSame(UserStatus::Suspended, $wargaSuspended->fresh()->status);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_admin_tidak_bisa_menangguhkan_dirinya_sendiri(): void
    {
        $admin1 = User::factory()->admin()->create();
        User::factory()->admin()->create(); // admin aktif kedua

        $this->actingAs($admin1)
            ->withHeader(RequestId::HEADER, 'req-self-suspend-01')
            ->from(route('admin.users.index'))
            ->post(route('admin.users.suspend', $admin1), [
                'reason' => 'Mencoba menangguhkan diri sendiri.',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error', 'Anda tidak dapat menangguhkan akun Anda sendiri.');

        $this->assertSame(UserStatus::Active, $admin1->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin1->id,
            'action' => 'USER_SUSPENDED',
            'entity_type' => User::class,
            'entity_id' => $admin1->id,
            'result' => AuditLog::RESULT_REJECTED,
            'request_id' => 'req-self-suspend-01',
            'reason' => 'Anda tidak dapat menangguhkan akun Anda sendiri.',
        ]);
    }

    public function test_admin_aktif_terakhir_tidak_bisa_ditangguhkan_tetapi_bisa_bila_ada_admin_aktif_lain(): void
    {
        $admin1 = User::factory()->admin()->create();
        $admin2 = User::factory()->admin()->create();

        // Ada 2 admin aktif -> admin1 boleh menangguhkan admin2
        $this->actingAs($admin1)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.suspend', $admin2), [
                'reason' => 'Penonaktifan akun admin kedua untuk pemeriksaan.',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertSame(UserStatus::Suspended, $admin2->fresh()->status);

        // Uji guard last-admin jika suatu kondisi membuat admin mencoba men-suspend satu-satunya admin aktif
        $admin2 = $admin2->fresh();
        $admin2->forceFill(['status' => UserStatus::Active])->save();
        User::whereKey($admin1->id)->update(['status' => UserStatus::Suspended->value]);

        // Kini hanya ada 1 admin aktif di database (admin2), sementara admin1 di memori masih berstatus Active agar lolos middleware
        $this->actingAs($admin1)
            ->withHeader(RequestId::HEADER, 'req-last-admin-01')
            ->from(route('admin.users.index'))
            ->post(route('admin.users.suspend', $admin2), [
                'reason' => 'Mencoba menangguhkan admin aktif terakhir.',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error', 'Tidak dapat menangguhkan admin aktif terakhir di sistem.');

        $this->assertSame(UserStatus::Active, $admin2->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin1->id,
            'action' => 'USER_SUSPENDED',
            'entity_type' => User::class,
            'entity_id' => $admin2->id,
            'result' => AuditLog::RESULT_REJECTED,
            'request_id' => 'req-last-admin-01',
            'reason' => 'Tidak dapat menangguhkan admin aktif terakhir di sistem.',
        ]);
    }

    public function test_admin_berhasil_mengaktifkan_kembali_akun_yang_ditangguhkan_dan_mencatat_audit_log(): void
    {
        $admin = User::factory()->admin()->create();
        $warga = User::factory()->suspended()->create(['name' => 'Budi Hartono']);

        $this->actingAs($admin)
            ->withHeader(RequestId::HEADER, 'req-activate-0001')
            ->from(route('admin.users.index'))
            ->post(route('admin.users.activate', $warga), [
                'reason' => 'Klarifikasi diterima dan pengguna berjanji mematuhi aturan.',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', "Akun pengguna {$warga->name} berhasil diaktifkan kembali.");

        $this->assertSame(UserStatus::Active, $warga->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'USER_ACTIVATED',
            'entity_type' => User::class,
            'entity_id' => $warga->id,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => 'req-activate-0001',
            'reason' => 'Klarifikasi diterima dan pengguna berjanji mematuhi aturan.',
        ]);
    }

    public function test_menangguhkan_akun_yang_sudah_ditangguhkan_atau_mengaktifkan_akun_aktif_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $wargaAktif = User::factory()->create();
        $wargaSuspended = User::factory()->suspended()->create();

        $this->actingAs($admin)
            ->withHeader(RequestId::HEADER, 'req-double-suspend-01')
            ->from(route('admin.users.index'))
            ->post(route('admin.users.suspend', $wargaSuspended), [
                'reason' => 'Sudah ditangguhkan sebelumnya.',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error', 'Akun pengguna ini sudah dalam status ditangguhkan.');

        $this->actingAs($admin)
            ->withHeader(RequestId::HEADER, 'req-double-activate-01')
            ->from(route('admin.users.index'))
            ->post(route('admin.users.activate', $wargaAktif), [
                'reason' => 'Sudah aktif sebelumnya.',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error', 'Akun pengguna ini sudah berstatus aktif.');

        $this->assertSame(2, AuditLog::count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'USER_SUSPENDED',
            'entity_id' => $wargaSuspended->id,
            'result' => AuditLog::RESULT_REJECTED,
            'request_id' => 'req-double-suspend-01',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'USER_ACTIVATED',
            'entity_id' => $wargaAktif->id,
            'result' => AuditLog::RESULT_REJECTED,
            'request_id' => 'req-double-activate-01',
        ]);
    }

    public function test_batas_panjang_alasan_4_5_500_dan_501_karakter(): void
    {
        $admin = User::factory()->admin()->create();
        $warga = User::factory()->create();

        // 4 karakter -> ditolak
        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $warga), ['reason' => str_repeat('a', 4)])
            ->assertSessionHasErrors('reason');
        $this->assertSame(UserStatus::Active, $warga->fresh()->status);

        // 501 karakter -> ditolak
        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $warga), ['reason' => str_repeat('a', 501)])
            ->assertSessionHasErrors('reason');
        $this->assertSame(UserStatus::Active, $warga->fresh()->status);

        // Tepat 5 karakter -> diterima
        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $warga), ['reason' => str_repeat('a', 5)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame(UserStatus::Suspended, $warga->fresh()->status);

        // Tepat 500 karakter saat activate -> diterima
        $this->actingAs($admin)
            ->post(route('admin.users.activate', $warga), ['reason' => str_repeat('b', 500)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame(UserStatus::Active, $warga->fresh()->status);
    }

    public function test_admin_ditangguhkan_tidak_bisa_mengakses_pengelolaan_pengguna(): void
    {
        $suspendedAdmin = User::factory()->admin()->suspended()->create();
        $target = User::factory()->create();

        $this->actingAs($suspendedAdmin)
            ->get(route('admin.users.index'))
            ->assertRedirect(route('login'));

        $this->actingAs($suspendedAdmin)
            ->post(route('admin.users.suspend', $target), ['reason' => 'Percobaan admin suspended'])
            ->assertRedirect(route('login'));
    }

    public function test_pencarian_mengescape_wildcard_like_dan_halaman_kosong_diarahkan_ke_halaman_terakhir(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Utama']);
        User::factory()->create(['name' => 'Toko 100% Hijau', 'email' => 'toko100@sirkula.test']);
        User::factory()->create(['name' => 'Toko 1000 Hijau', 'email' => 'toko1000@sirkula.test']);

        // Wildcard '%' harus dicocokkan literal, bukan mencocokkan '1000'
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['search' => '100%']))
            ->assertOk()
            ->assertSee('Toko 100% Hijau')
            ->assertDontSee('Toko 1000 Hijau');

        // Halaman di luar jangkauan diarahkan ke halaman terakhir yang berisi
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['page' => 99]))
            ->assertRedirect(route('admin.users.index', ['page' => 1]));
    }

    public function test_akun_yang_ditangguhkan_ditolak_membuat_listing_dan_checkout_sementara_riwayat_pesanan_tetap_utuh(): void
    {
        $admin = User::factory()->admin()->create();
        $warga = User::factory()->create();
        $penjual = User::factory()->create();
        $listing = Listing::factory()->create(['user_id' => $penjual->id, 'price' => 50000, 'stock' => 3]);

        $order = Order::factory()->paid()->create([
            'buyer_id' => $warga->id,
            'seller_id' => $penjual->id,
            'total' => 50000,
        ]);

        $orderItem = OrderItem::factory()->create([
            'order_id' => $order->id,
            'listing_id' => $listing->id,
            'title_snapshot' => $listing->title,
            'unit_price' => 50000,
            'quantity' => 1,
            'subtotal' => 50000,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'provider_ref' => $order->order_number,
            'gross_amount' => 50000,
            'status' => 'PAID',
        ]);

        // Admin menangguhkan akun warga
        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $warga), [
                'reason' => 'Pelanggaran aturan transaksi berulang.',
            ])
            ->assertSessionHas('success');

        $warga->refresh();
        $this->assertSame(UserStatus::Suspended, $warga->status);

        // Akun ditangguhkan ditolak saat membuat listing baru dan checkout baru (FR-004)
        $this->actingAs($warga)
            ->post(route('listings.store'), ['judul' => 'Barang Uji'])
            ->assertRedirect(route('login'));

        $this->actingAs($warga)
            ->post(route('checkout.store', $penjual->id), [
                'checkout_key' => 'key-suspended-1',
                'preview_hash' => 'hash-suspended-1',
            ])
            ->assertRedirect(route('login'));

        // Riwayat pesanan dan pembayaran lama tetap utuh di database (FR-004)
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'buyer_id' => $warga->id,
            'status' => Order::STATUS_PAID,
        ]);
        $this->assertDatabaseHas('order_items', [
            'id' => $orderItem->id,
            'order_id' => $order->id,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'order_id' => $order->id,
            'status' => 'PAID',
        ]);
    }
}
