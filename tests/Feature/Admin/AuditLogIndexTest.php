<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Hub;
use App\Models\Listing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_warga_dan_admin_ditangguhkan_tidak_bisa_mengakses_log_audit(): void
    {
        $this->get(route('admin.audit-logs.index'))
            ->assertRedirect(route('login'));

        $warga = User::factory()->create();
        $this->actingAs($warga)
            ->get(route('admin.audit-logs.index'))
            ->assertForbidden();

        $suspendedAdmin = User::factory()->admin()->suspended()->create();
        $this->actingAs($suspendedAdmin)
            ->get(route('admin.audit-logs.index'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_dapat_melihat_mencari_dan_memfilter_log_audit(): void
    {
        $adminSatu = User::factory()->admin()->create(['name' => 'Admin Raka', 'email' => 'raka@sirkula.test']);
        $adminDua = User::factory()->admin()->create(['name' => 'Admin Sinta', 'email' => 'sinta@sirkula.test']);

        $logSuspend = AuditLog::create([
            'user_id' => $adminSatu->id,
            'action' => 'USER_SUSPENDED',
            'entity_type' => User::class,
            'entity_id' => 42,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => 'req-audit-alpha-01',
            'reason' => 'Spam 100% terkonfirmasi oleh tim.',
            'created_at' => CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta')->utc(),
        ]);

        $logModerationRejected = AuditLog::create([
            'user_id' => $adminDua->id,
            'action' => 'LISTING_DEACTIVATED',
            'entity_type' => Listing::class,
            'entity_id' => 77,
            'result' => AuditLog::RESULT_REJECTED,
            'request_id' => 'req-audit-beta-02',
            'reason' => 'Listing 1000 sudah dinonaktifkan sebelumnya.',
            'created_at' => CarbonImmutable::parse('2026-12-22 23:30:00', 'Asia/Jakarta')->utc(),
        ]);

        $logHub = AuditLog::create([
            'user_id' => $adminSatu->id,
            'action' => 'HUB_CREATED',
            'entity_type' => Hub::class,
            'entity_id' => 15,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => 'req-audit-gamma-03',
            'reason' => 'Menambahkan hub Bank Sampah Melati.',
            'created_at' => CarbonImmutable::parse('2026-12-23 00:15:00', 'Asia/Jakarta')->utc(),
        ]);

        // Tanpa filter: semua tampil
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('Log Audit Aktivitas')
            ->assertSee('Admin Raka')
            ->assertSee('Admin Sinta')
            ->assertSee('req-audit-al')
            ->assertSee('req-audit-be')
            ->assertSee('req-audit-ga');

        // Filter hasil REJECTED
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['hasil' => AuditLog::RESULT_REJECTED]))
            ->assertOk()
            ->assertSee('Listing 1000 sudah dinonaktifkan')
            ->assertDontSee('Spam 100% terkonfirmasi')
            ->assertDontSee('Menambahkan hub Bank Sampah Melati');

        // Filter aksi HUB_CREATED
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['aksi' => 'HUB_CREATED']))
            ->assertOk()
            ->assertSee('Menambahkan hub Bank Sampah Melati')
            ->assertDontSee('Spam 100% terkonfirmasi');

        // Filter target listing
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['target' => 'listing']))
            ->assertOk()
            ->assertSee('#77')
            ->assertDontSee('#42');

        // Pencarian request_id
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['cari' => 'req-audit-gamma-03']))
            ->assertOk()
            ->assertSee('Menambahkan hub Bank Sampah Melati')
            ->assertDontSee('Spam 100% terkonfirmasi');

        // Pencarian wildcard LIKE '%' harus dicocokkan literal (100% tidak cocok dengan 1000)
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['cari' => '100%']))
            ->assertOk()
            ->assertSee('Spam 100% terkonfirmasi')
            ->assertDontSee('Listing 1000 sudah dinonaktifkan');

        // Pencarian berdasarkan nama aktor
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['cari' => 'Sinta']))
            ->assertOk()
            ->assertSee('Admin Sinta')
            ->assertDontSee('Spam 100% terkonfirmasi');

        // Pencarian berdasarkan ID target
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['cari' => (string) $logSuspend->entity_id]))
            ->assertOk()
            ->assertSee('#42')
            ->assertDontSee('#77');

        // Filter rentang tanggal WIB: 2026-12-22 23:30 WIB harus masuk 2026-12-22,
        // sedangkan 2026-12-23 00:15 WIB (yang masih 2026-12-22 17:15 UTC) tidak boleh ikut!
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['dari' => '2026-12-22', 'sampai' => '2026-12-22']))
            ->assertOk()
            ->assertSee('Listing 1000 sudah dinonaktifkan')
            ->assertDontSee('Menambahkan hub Bank Sampah Melati')
            ->assertDontSee('Spam 100% terkonfirmasi');

        // Tanggal terbalik otomatis dinormalisasi tanpa error
        $this->actingAs($adminSatu)
            ->get(route('admin.audit-logs.index', ['dari' => '2026-12-23', 'sampai' => '2026-12-22']))
            ->assertOk()
            ->assertSee('Listing 1000 sudah dinonaktifkan')
            ->assertSee('Menambahkan hub Bank Sampah Melati')
            ->assertDontSee('Spam 100% terkonfirmasi');

        $this->assertNotNull($logModerationRejected->id);
        $this->assertNotNull($logHub->id);
    }

    public function test_parameter_tidak_valid_diabaikan_dan_halaman_kosong_diarahkan_ke_halaman_terakhir(): void
    {
        $admin = User::factory()->admin()->create();
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'USER_SUSPENDED',
            'entity_type' => User::class,
            'entity_id' => 10,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => 'req-safe-0001',
            'reason' => 'Catatan uji aman.',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', [
                'cari' => ['a', 'b'],
                'aksi' => 'TIDAK_ADA',
                'target' => 'bukan_entitas',
                'hasil' => 'INVALID',
                'dari' => '2026-99-99',
                'sampai' => ['invalid'],
            ]))
            ->assertOk()
            ->assertSee('Catatan uji aman.');

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['page' => 99]))
            ->assertRedirect(route('admin.audit-logs.index', ['page' => 1]));
    }

    public function test_daftar_log_audit_tidak_memicu_n_plus_1_query(): void
    {
        $admin = User::factory()->admin()->create();
        $actors = User::factory()->admin()->count(5)->create();

        foreach ($actors as $i => $actor) {
            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'USER_SUSPENDED',
                'entity_type' => User::class,
                'entity_id' => $i + 1,
                'result' => AuditLog::RESULT_SUCCESS,
                'request_id' => "req-nplus1-000{$i}",
                'reason' => "Catatan audit ke-{$i}.",
                'created_at' => now()->subMinutes($i),
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk();

        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Maksimal query konstan (session/user/distinct actions/count/logs/eager users/unread notifications)
        $this->assertLessThanOrEqual(8, $queryCount, "Terlalu banyak query ({$queryCount}) pada halaman log audit.");
    }
}
