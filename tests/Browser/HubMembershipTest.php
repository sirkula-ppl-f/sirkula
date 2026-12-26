<?php

namespace Tests\Browser;

use App\Enums\HubMembershipStatus;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\HubMembership;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class HubMembershipTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_warga_dapat_memfilter_dan_mengajukan_keanggotaan_lintas_wilayah(): void
    {
        $bandung = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $garut = Region::create(['name' => 'Garut', 'code' => 'GRT']);

        $hubBandung = $this->createHub($bandung, 'Hub Bandung');
        $hubGarut = $this->createHub($garut, 'Hub Garut');

        $resident = User::factory()->create(['region_id' => $bandung->id]);

        $this->browse(function (Browser $browser) use ($resident, $garut, $hubBandung, $hubGarut) {
            $browser->loginAs($resident)
                ->visit('/keanggotaan-hub')
                ->assertSee($hubBandung->name)
                ->assertSee($hubGarut->name)
                ->select('select[name="region_id"]', (string) $garut->id)
                ->click('form[action="'.route('hub-memberships.index').'"] button[type="submit"]')
                ->waitForText($hubGarut->name)
                ->assertDontSee($hubBandung->name)
                ->click('form[action="'.route('hub-memberships.store', $hubGarut).'"] button[type="submit"]')
                ->waitForText('Pengajuan keanggotaan berhasil dikirim.')
                ->assertSee('Status Keanggotaan Saya')
                ->assertSee('Menunggu');
        });

        $this->assertDatabaseHas('hub_memberships', [
            'hub_id' => $hubGarut->id,
            'user_id' => $resident->id,
            'status' => HubMembershipStatus::Pending->value,
        ]);
    }

    public function test_pengelola_hub_memproses_pengajuan_dan_warga_menerima_notifikasi(): void
    {
        $bandung = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $hub = $this->createHub($bandung, 'Hub Bandung');

        $manager = User::factory()->create(['region_id' => $bandung->id]);
        HubManager::create([
            'hub_id' => $hub->id,
            'user_id' => $manager->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $wargaTolak = User::factory()->create(['name' => 'Warga Ditolak', 'region_id' => $bandung->id]);
        $wargaTerima = User::factory()->create(['name' => 'Warga Diterima', 'region_id' => $bandung->id]);

        $mTolak = HubMembership::create([
            'hub_id' => $hub->id,
            'user_id' => $wargaTolak->id,
            'status' => HubMembershipStatus::Pending,
            'requested_at' => now(),
        ]);
        $mTerima = HubMembership::create([
            'hub_id' => $hub->id,
            'user_id' => $wargaTerima->id,
            'status' => HubMembershipStatus::Pending,
            'requested_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($manager, $wargaTolak, $mTolak, $mTerima) {
            // Tolak tanpa alasan menampilkan kotak error.
            $browser->loginAs($manager)
                ->visit('/pengelola/keanggotaan-hub')
                ->assertSee($wargaTolak->name)
                ->click('form[action="'.route('manager.hub-memberships.update', $mTolak).'"] button[value="REJECTED"]')
                ->waitFor('[role="alert"]')
                ->assertSee($wargaTolak->name);

            // Tolak dengan alasan dan setujui pengajuan kedua.
            $browser->type('#reason-'.$mTolak->id, 'Wilayah terlalu jauh dari lokasi hub.')
                ->click('form[action="'.route('manager.hub-memberships.update', $mTolak).'"] button[value="REJECTED"]')
                ->waitForText('Pengajuan keanggotaan berhasil diperbarui menjadi Ditolak.')
                ->assertSee('Riwayat Keputusan Terbaru')
                ->assertSee('Wilayah terlalu jauh dari lokasi hub.')
                ->type('#reason-'.$mTerima->id, 'Selamat bergabung di hub.')
                ->click('form[action="'.route('manager.hub-memberships.update', $mTerima).'"] button[value="APPROVED"]')
                ->waitForText('Pengajuan keanggotaan berhasil diperbarui menjadi Disetujui.')
                ->assertSee('Selamat bergabung di hub.');

            // Warga menerima notifikasi in-app.
            $browser->loginAs($wargaTolak)
                ->visit('/notifikasi')
                ->assertSee('Keanggotaan hub ditolak')
                ->assertSee('Wilayah terlalu jauh dari lokasi hub.');
        });
    }

    private function createHub(Region $region, string $name): Hub
    {
        return Hub::create([
            'name' => $name,
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Contoh No. 1',
            'description' => 'Hub contoh',
            'status' => 'ACTIVE',
        ]);
    }
}
