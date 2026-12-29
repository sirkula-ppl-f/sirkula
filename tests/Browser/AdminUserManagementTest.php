<?php

namespace Tests\Browser;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AdminUserManagementTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_admin_menangguhkan_dan_mengaktifkan_kembali_akun_pengguna_lewat_dialog(): void
    {
        $admin = User::factory()->admin()->create([
            'name' => 'Admin Sirkula',
            'email' => 'admin@sirkula.test',
        ]);

        $warga = User::factory()->create([
            'name' => 'Dewi Anggraini',
            'email' => 'dewi@sirkula.test',
        ]);

        $this->browse(function (Browser $browser) use ($admin, $warga) {
            $browser->resize(1280, 800)
                ->loginAs($admin)
                ->visit(route('admin.users.index'))
                ->assertSee('Kelola Status Akun')
                ->assertSee('Dewi Anggraini')
                ->click("@select-user-{$warga->id}")
                ->assertAttribute("@select-user-{$warga->id}", 'aria-current', 'true')
                ->assertSeeIn('@panel-user-name', 'Dewi Anggraini')
                ->assertSeeIn('@panel-user-status', 'Aktif')
                ->type('@reason-input', 'Pelanggaran ketentuan komunitas berulang.')
                ->click('@panel-action-button')
                ->waitFor('@confirm-status-dialog')
                ->assertSeeIn('@confirm-status-dialog', 'Tangguhkan akun “Dewi Anggraini”?')
                ->click('@dialog-cancel-button')
                ->waitUntilMissing('@confirm-status-dialog')
                ->assertSeeIn('@panel-user-status', 'Aktif')
                ->click('@panel-action-button')
                ->waitFor('@confirm-status-dialog')
                ->click('@dialog-confirm-button')
                ->waitFor('@alert')
                ->assertSeeIn('@alert', 'Akun pengguna Dewi Anggraini berhasil ditangguhkan.')
                ->assertSeeIn('@panel-user-status', 'Ditangguhkan');

            $this->assertSame(UserStatus::Suspended, $warga->fresh()->status);

            // Aktifkan kembali akun yang baru ditangguhkan
            $browser->type('@reason-input', 'Pengguna telah melakukan klarifikasi ke admin.')
                ->click('@panel-action-button')
                ->waitFor('@confirm-status-dialog')
                ->assertSeeIn('@confirm-status-dialog', 'Aktifkan kembali akun “Dewi Anggraini”?')
                ->click('@dialog-confirm-button')
                ->waitFor('@alert')
                ->assertSeeIn('@alert', 'Akun pengguna Dewi Anggraini berhasil diaktifkan kembali.')
                ->assertSeeIn('@panel-user-status', 'Aktif');

            $this->assertSame(UserStatus::Active, $warga->fresh()->status);
        });
    }

    public function test_filter_chip_dan_pencarian_berfungsi_serta_responsif_di_lebar_360px(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Utama']);
        User::factory()->create(['name' => 'Rina Sari', 'email' => 'rina@sirkula.test']);
        User::factory()->suspended()->create(['name' => 'Budi Hartono', 'email' => 'budi@sirkula.test']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->resize(1280, 800)
                ->loginAs($admin)
                ->visit(route('admin.users.index'))
                ->click('@filter-suspended')
                ->waitForLocation('/admin/users')
                ->assertSee('Budi Hartono')
                ->assertDontSee('rina@sirkula.test')
                ->click('@filter-all')
                ->waitForLocation('/admin/users')
                ->type('@search-input', 'Rina')
                ->click('@search-submit')
                ->waitForLocation('/admin/users')
                ->assertSee('Rina Sari')
                ->assertDontSee('Budi Hartono');

            // Cek responsivitas 360px tanpa geser horizontal (NFR-002)
            $devTools = new ChromeDevToolsDriver($browser->driver);
            $devTools->execute('Emulation.setDeviceMetricsOverride', [
                'width' => 360,
                'height' => 740,
                'deviceScaleFactor' => 1,
                'mobile' => true,
            ]);

            try {
                $browser->visit(route('admin.users.index'))
                    ->assertVisible('@nav-toggle')
                    ->assertAttribute('@nav-toggle', 'aria-expanded', 'false')
                    ->click('@nav-toggle')
                    ->assertAttribute('@nav-toggle', 'aria-expanded', 'true')
                    ->assertVisible('@nav-users');

                [$scrollWidth, $innerWidth] = $browser->script(
                    'return [document.documentElement.scrollWidth, window.innerWidth];'
                )[0];

                $this->assertLessThanOrEqual($innerWidth, $scrollWidth);

                // Tutup kembali menu seluler
                $browser->click('@nav-toggle')
                    ->assertAttribute('@nav-toggle', 'aria-expanded', 'false');

                // Pilih pengguna dan buka dialog konfirmasi di layar 360px
                $target = User::where('email', 'rina@sirkula.test')->sole();
                $browser->click("@select-user-{$target->id}")
                    ->type('@reason-input', 'Pengujian responsivitas dialog pada layar seluler.')
                    ->click('@panel-action-button')
                    ->waitFor('@confirm-status-dialog');

                [$kiri, $atas, $kanan, $bawah, $lebar, $tinggi] = $browser->script(
                    'const r = document.getElementById("confirm-status-dialog").getBoundingClientRect();'
                    .'return [r.left, r.top, r.right, r.bottom, document.documentElement.clientWidth, window.innerHeight];'
                )[0];

                $this->assertGreaterThanOrEqual(0, $kiri);
                $this->assertGreaterThanOrEqual(0, $atas);
                $this->assertLessThanOrEqual($lebar, $kanan);
                $this->assertLessThanOrEqual($tinggi, $bawah);

                $browser->click('@dialog-cancel-button')
                    ->waitUntilMissing('@confirm-status-dialog');
            } finally {
                $devTools->execute('Emulation.clearDeviceMetricsOverride');
            }
        });
    }

    public function test_admin_dapat_menelusuri_dan_memfilter_log_audit_aktivitas(): void
    {
        $admin = User::factory()->admin()->create([
            'name' => 'Admin Auditor',
            'email' => 'auditor@sirkula.test',
        ]);
        $warga = User::factory()->create([
            'name' => 'Citra Lestari',
            'email' => 'citra@sirkula.test',
        ]);

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'USER_SUSPENDED',
            'entity_type' => User::class,
            'entity_id' => $warga->id,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => 'req-dusk-success-01',
            'reason' => 'Penangguhan terverifikasi oleh auditor.',
            'created_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'USER_SUSPENDED',
            'entity_type' => User::class,
            'entity_id' => $admin->id,
            'result' => AuditLog::RESULT_REJECTED,
            'request_id' => 'req-dusk-reject-02',
            'reason' => 'Anda tidak dapat menangguhkan akun Anda sendiri.',
            'created_at' => now()->subMinute(),
        ]);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->resize(1280, 800)
                ->loginAs($admin)
                ->visit(route('admin.users.index'))
                ->click('@view-audit-logs')
                ->waitForLocation('/admin/log-audit')
                ->assertSee('Log Audit Aktivitas')
                ->assertSee('Penangguhan terverifikasi oleh auditor.')
                ->assertSee('Anda tidak dapat menangguhkan akun Anda sendiri.')
                ->select('@audit-result-filter', AuditLog::RESULT_REJECTED)
                ->click('@audit-filter-submit')
                ->waitForLocation('/admin/log-audit')
                ->assertSee('Anda tidak dapat menangguhkan akun Anda sendiri.')
                ->assertDontSee('Penangguhan terverifikasi oleh auditor.')
                ->click('@audit-filter-reset')
                ->waitForLocation('/admin/log-audit')
                ->type('@audit-search-input', 'req-dusk-success-01')
                ->click('@audit-filter-submit')
                ->waitForLocation('/admin/log-audit')
                ->assertSee('Penangguhan terverifikasi oleh auditor.')
                ->assertDontSee('Anda tidak dapat menangguhkan akun Anda sendiri.');

            $devTools = new ChromeDevToolsDriver($browser->driver);
            $devTools->execute('Emulation.setDeviceMetricsOverride', [
                'width' => 360,
                'height' => 740,
                'deviceScaleFactor' => 1,
                'mobile' => true,
            ]);

            try {
                $browser->visit(route('admin.audit-logs.index'))
                    ->assertVisible('@audit-table-region');

                [$scrollWidth, $innerWidth] = $browser->script(
                    'return [document.documentElement.scrollWidth, window.innerWidth];'
                )[0];

                $this->assertLessThanOrEqual($innerWidth, $scrollWidth);
            } finally {
                $devTools->execute('Emulation.clearDeviceMetricsOverride');
            }
        });
    }
}
