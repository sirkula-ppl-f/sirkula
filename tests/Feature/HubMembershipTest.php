<?php

namespace Tests\Feature;

use App\Enums\HubMembershipStatus;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\HubMembership;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HubMembershipTest extends TestCase
{
    use RefreshDatabase;

    private Region $region;

    private User $resident;

    private Hub $hub;

    protected function setUp(): void
    {
        parent::setUp();

        $this->region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $this->resident = User::factory()->create(['region_id' => $this->region->id]);
        $this->hub = $this->createHub($this->region, 'Hub Bandung');
    }

    public function test_warga_bebas_melihat_dan_memfilter_semua_hub_aktif_lintas_wilayah(): void
    {
        $otherRegion = Region::create(['name' => 'Garut', 'code' => 'GRT']);
        $otherHub = $this->createHub($otherRegion, 'Hub Garut');
        $this->createHub($this->region, 'Hub Arsip', 'ARCHIVED');

        $noRegionUser = User::factory()->create(['region_id' => null]);

        $this->actingAs($noRegionUser)
            ->get(route('hub-memberships.index'))
            ->assertOk()
            ->assertSee('Hub Bandung')
            ->assertSee('Hub Garut')
            ->assertDontSee('Hub Arsip');

        $this->actingAs($this->resident)
            ->get(route('hub-memberships.index', ['region_id' => $otherRegion->id]))
            ->assertOk()
            ->assertSee('Hub Garut')
            ->assertDontSee('Hub Bandung');

        // Keanggotaan yang sudah ada tetap tampil meski user pindah wilayah atau Hub diarsipkan.
        $this->createMembership($otherHub, $this->resident);
        $otherHub->update(['status' => 'ARCHIVED']);
        $this->resident->update(['region_id' => null]);

        $this->actingAs($this->resident)
            ->get(route('hub-memberships.index'))
            ->assertOk()
            ->assertSee('Hub Garut')
            ->assertSee(__('hub-membership.hub_archived_note', [], 'id'));
    }

    public function test_warga_dapat_mengajukan_keanggotaan_lintas_wilayah_dan_tidak_dapat_menduplikasi(): void
    {
        $otherRegion = Region::create(['name' => 'Garut', 'code' => 'GRT']);
        $otherHub = $this->createHub($otherRegion, 'Hub Garut');

        $this->actingAs($this->resident)
            ->post(route('hub-memberships.store', $otherHub))
            ->assertRedirect(route('hub-memberships.index'))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hub_memberships', [
            'hub_id' => $otherHub->id,
            'user_id' => $this->resident->id,
            'status' => HubMembershipStatus::Pending->value,
        ]);

        $this->actingAs($this->resident)
            ->post(route('hub-memberships.store', $otherHub))
            ->assertSessionHasErrors('hub');

        $this->assertDatabaseCount('hub_memberships', 1);
    }

    public function test_warga_tidak_dapat_mengajukan_ke_hub_arsip(): void
    {
        $archivedHub = $this->createHub($this->region, 'Hub Arsip', 'ARCHIVED');

        $this->actingAs($this->resident)
            ->post(route('hub-memberships.store', $archivedHub))
            ->assertSessionHasErrors('hub');

        $this->assertDatabaseCount('hub_memberships', 0);
    }

    public function test_pengelola_hanya_melihat_dan_memproses_pengajuan_hub_yang_dikelola(): void
    {
        $manager = User::factory()->create(['region_id' => $this->region->id]);
        $otherHub = $this->createHub($this->region, 'Hub Lain');
        $ownMembership = $this->createMembership($this->hub, $this->resident);
        $otherMembership = $this->createMembership($otherHub, User::factory()->create([
            'region_id' => $this->region->id,
        ]));

        HubManager::create([
            'hub_id' => $this->hub->id,
            'user_id' => $manager->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $this->actingAs($manager)
            ->get(route('manager.hub-memberships.index'))
            ->assertOk()
            ->assertSee($this->resident->name)
            ->assertDontSee($otherMembership->user->name);

        $this->actingAs($manager)
            ->patch(route('manager.hub-memberships.update', $ownMembership), [
                'decision' => HubMembershipStatus::Approved->value,
                'reason' => 'Domisili terjangkau pengantaran Hub.',
            ])
            ->assertRedirect(route('manager.hub-memberships.index'))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        $this->assertSame(HubMembershipStatus::Approved, $ownMembership->fresh()->status);
        $this->assertSame('Domisili terjangkau pengantaran Hub.', $ownMembership->fresh()->review_reason);
        $this->assertSame('hub_membership_approved', $this->resident->notifications()->sole()->data['type']);

        $this->actingAs($manager)
            ->get(route('manager.hub-memberships.index'))
            ->assertOk()
            ->assertSee('Domisili terjangkau pengantaran Hub.');

        $this->actingAs($manager)
            ->patch(route('manager.hub-memberships.update', $otherMembership), [
                'decision' => HubMembershipStatus::Approved->value,
            ])
            ->assertForbidden();

        $this->assertSame(HubMembershipStatus::Pending, $otherMembership->fresh()->status);
    }

    public function test_penolakan_memerlukan_alasan_dan_dapat_diajukan_ulang(): void
    {
        $manager = User::factory()->create(['region_id' => $this->region->id]);
        $membership = $this->createMembership($this->hub, $this->resident);

        HubManager::create([
            'hub_id' => $this->hub->id,
            'user_id' => $manager->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $this->actingAs($manager)
            ->patch(route('manager.hub-memberships.update', $membership), [
                'decision' => HubMembershipStatus::Rejected->value,
            ])
            ->assertSessionHasErrors([
                'reason' => 'Alasan penolakan wajib diisi.',
            ]);

        $this->actingAs($manager)
            ->patch(route('manager.hub-memberships.update', $membership), [
                'decision' => HubMembershipStatus::Rejected->value,
                'reason' => 'Data wilayah perlu diperbarui.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(HubMembershipStatus::Rejected, $membership->fresh()->status);
        $this->assertSame(1, $this->resident->notifications()->count());
        $this->assertStringContainsString('Data wilayah perlu diperbarui.', $this->resident->notifications()->first()->data['message']);

        $this->actingAs($this->resident)
            ->post(route('hub-memberships.store', $this->hub))
            ->assertSessionHasNoErrors();

        $membership->refresh();
        $this->assertSame(HubMembershipStatus::Pending, $membership->status);
        $this->assertNull($membership->reviewed_by);
        $this->assertNull($membership->review_reason);
        $this->assertDatabaseCount('hub_memberships', 1);

        // Penolakan kedua pada pengajuan ulang tetap mengirim notifikasi baru (tidak tertelan dedupe_key).
        $this->actingAs($manager)
            ->patch(route('manager.hub-memberships.update', $membership), [
                'decision' => HubMembershipStatus::Rejected->value,
                'reason' => 'Masih di luar jangkauan.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $this->resident->notifications()->count());
    }

    public function test_pengelola_tidak_dapat_meninjau_pengajuan_keanggotaannya_sendiri(): void
    {
        $manager = User::factory()->create(['region_id' => $this->region->id]);
        $managerMembership = $this->createMembership($this->hub, $manager);
        $residentMembership = $this->createMembership($this->hub, $this->resident);

        HubManager::create([
            'hub_id' => $this->hub->id,
            'user_id' => $manager->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $this->actingAs($manager)
            ->get(route('manager.hub-memberships.index'))
            ->assertOk()
            ->assertViewHas('memberships', fn ($memberships) => $memberships->pluck('id')->all() === [$residentMembership->id]);

        $this->actingAs($manager)
            ->patch(route('manager.hub-memberships.update', $managerMembership), [
                'decision' => HubMembershipStatus::Approved->value,
            ])
            ->assertForbidden();

        $this->actingAs($manager)
            ->patch(route('manager.hub-memberships.update', $managerMembership), [
                'decision' => HubMembershipStatus::Rejected->value,
                'reason' => 'Mencoba menolak pengajuan sendiri.',
            ])
            ->assertForbidden();

        $managerMembership->refresh();
        $this->assertSame(HubMembershipStatus::Pending, $managerMembership->status);
        $this->assertNull($managerMembership->reviewed_by);
        $this->assertNull($managerMembership->reviewed_at);
    }

    public function test_non_pengelola_admin_dan_tamu_tidak_dapat_mengakses_alur_review(): void
    {
        $membership = $this->createMembership($this->hub, $this->resident);

        $this->actingAs(User::factory()->create())
            ->get(route('manager.hub-memberships.index'))
            ->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('hub-memberships.index'))
            ->assertForbidden();
        $this->actingAs($admin)
            ->patch(route('manager.hub-memberships.update', $membership), [
                'decision' => HubMembershipStatus::Approved->value,
            ])
            ->assertForbidden();

        auth()->logout();
        $this->get(route('hub-memberships.index'))->assertRedirect();
    }

    private function createHub(Region $region, string $name, string $status = 'ACTIVE'): Hub
    {
        return Hub::create([
            'name' => $name,
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Jl. Contoh No. 1',
            'description' => 'Hub pengelolaan sampah',
            'status' => $status,
        ]);
    }

    private function createMembership(Hub $hub, User $user): HubMembership
    {
        return HubMembership::create([
            'hub_id' => $hub->id,
            'user_id' => $user->id,
            'status' => HubMembershipStatus::Pending,
            'requested_at' => now(),
        ]);
    }
}
