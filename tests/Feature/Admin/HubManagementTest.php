<?php

namespace Tests\Feature\Admin;

use App\Enums\HubMembershipStatus;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\HubMembership;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HubManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Region $region;

    private Hub $hub;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();

        $this->region = Region::create([
            'name' => 'Bandung',
            'code' => 'BDG',
        ]);

        $this->hub = Hub::create([
            'name' => 'Hub Bandung',
            'type' => 'BANK_SAMPAH',
            'region_id' => $this->region->id,
            'public_address' => 'Jl. Bandung No. 1',
            'description' => 'Hub pengelolaan sampah',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($this->admin);
    }

    public function test_admin_dapat_melihat_daftar_hub(): void
    {
        $this->get(route('admin.hubs.index'))
            ->assertOk()
            ->assertSee('Hub Bandung');
    }

    public function test_admin_dapat_membuka_form_tambah_hub(): void
    {
        $this->get(route('admin.hubs.create'))
            ->assertOk()
            ->assertSee('Nama Hub');
    }

    public function test_admin_dapat_menambahkan_hub(): void
    {
        $response = $this->post(route('admin.hubs.store'), [
            'name' => 'Hub Cimahi',
            'type' => 'RW',
            'region_id' => $this->region->id,
            'public_address' => 'Jl. Cimahi No. 2',
            'description' => 'Hub baru',
        ]);

        $hub = Hub::where('name', 'Hub Cimahi')->first();

        $this->assertNotNull($hub);
        $this->assertSame('ACTIVE', $hub->status);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'HUB_CREATED',
            'entity_type' => Hub::class,
            'entity_id' => $hub->id,
            'result' => 'SUCCESS',
        ]);

        $response->assertRedirect(route('admin.hubs.show', $hub));
    }

    public function test_admin_dapat_melihat_detail_hub(): void
    {
        $this->get(route('admin.hubs.show', $this->hub))
            ->assertOk()
            ->assertSee('Hub Bandung');
    }

    public function test_admin_dapat_membuka_form_edit_hub(): void
    {
        $this->get(route('admin.hubs.edit', $this->hub))
            ->assertOk()
            ->assertSee('Hub Bandung')
            ->assertSee('Perbarui Hub');
    }

    public function test_admin_dapat_memperbarui_hub(): void
    {
        $response = $this->put(
            route('admin.hubs.update', $this->hub),
            [
                'name' => 'Hub Bandung Baru',
                'type' => 'KOMUNITAS',
                'region_id' => $this->region->id,
                'public_address' => 'Jl. Baru No. 5',
                'description' => 'Deskripsi diperbarui',
            ]
        );

        $this->assertDatabaseHas('hubs', [
            'id' => $this->hub->id,
            'name' => 'Hub Bandung Baru',
            'type' => 'KOMUNITAS',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'HUB_UPDATED',
            'entity_type' => Hub::class,
            'entity_id' => $this->hub->id,
            'result' => 'SUCCESS',
        ]);

        $response->assertRedirect(
            route('admin.hubs.show', $this->hub)
        );
    }

    public function test_admin_dapat_mengarsipkan_hub(): void
    {
        $response = $this->patch(
            route('admin.hubs.archive', $this->hub)
        );

        $this->assertDatabaseHas('hubs', [
            'id' => $this->hub->id,
            'status' => 'ARCHIVED',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'HUB_ARCHIVED',
            'entity_type' => Hub::class,
            'entity_id' => $this->hub->id,
            'result' => 'SUCCESS',
        ]);

        $response->assertRedirect(route('admin.hubs.index'));
    }

    public function test_admin_dapat_menugaskan_pengelola_hub(): void
    {
        $user = User::factory()->create();

        $response = $this->post(
            route('admin.hubs.managers.store', $this->hub),
            ['user_id' => $user->id]
        );

        $this->assertDatabaseHas('hub_managers', [
            'hub_id' => $this->hub->id,
            'user_id' => $user->id,
            'assignment_status' => 'ACTIVE',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'HUB_MANAGER_ASSIGNED',
            'entity_type' => HubManager::class,
            'result' => 'SUCCESS',
        ]);

        $response->assertRedirect(
            route('admin.hubs.show', $this->hub)
        );
    }

    public function test_warga_tidak_dapat_mengakses_pengelolaan_hub(): void
    {
        $warga = User::factory()->create();

        $this->actingAs($warga);

        $routes = [
            ['GET', route('admin.hubs.index')],
            ['GET', route('admin.hubs.create')],
            ['POST', route('admin.hubs.store')],
            ['GET', route('admin.hubs.show', $this->hub)],
            ['GET', route('admin.hubs.edit', $this->hub)],
            ['PUT', route('admin.hubs.update', $this->hub)],
            ['PATCH', route('admin.hubs.archive', $this->hub)],
            ['POST', route('admin.hubs.managers.store', $this->hub)],
        ];

        foreach ($routes as [$method, $url]) {
            $this->call($method, $url)->assertForbidden();
        }
    }

    public function test_archive_hub_menonaktifkan_semua_pengelola_aktif(): void
    {
        $user = User::factory()->create();

        $manager = HubManager::create([
            'hub_id' => $this->hub->id,
            'user_id' => $user->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $this->patch(route('admin.hubs.archive', $this->hub))
            ->assertRedirect(route('admin.hubs.index'));

        $this->assertDatabaseHas('hub_managers', [
            'id' => $manager->id,
            'assignment_status' => 'INACTIVE',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'HUB_ARCHIVED',
            'entity_type' => Hub::class,
            'entity_id' => $this->hub->id,
            'result' => 'SUCCESS',
        ]);

        $manager->refresh();

        $this->assertNotNull($manager->deactivated_at);
    }

    public function test_admin_dapat_menonaktifkan_pengelola_hub(): void
    {
        $user = User::factory()->create();

        $manager = HubManager::create([
            'hub_id' => $this->hub->id,
            'user_id' => $user->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $this->patch(
            route('admin.hubs.managers.deactivate', [
                $this->hub,
                $manager,
            ])
        )->assertRedirect(route('admin.hubs.show', $this->hub));

        $this->assertDatabaseHas('hub_managers', [
            'id' => $manager->id,
            'assignment_status' => 'INACTIVE',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'HUB_MANAGER_DEACTIVATED',
            'entity_type' => HubManager::class,
            'entity_id' => $manager->id,
            'result' => 'SUCCESS',
        ]);

        $this->assertNotNull($manager->fresh()->deactivated_at);
    }

    public function test_admin_tidak_dapat_menugaskan_pengelola_pada_hub_arsip(): void
    {
        $this->hub->update([
            'status' => 'ARCHIVED',
        ]);

        $user = User::factory()->create();

        $this->post(
            route('admin.hubs.managers.store', $this->hub),
            ['user_id' => $user->id]
        )->assertSessionHasErrors('hub');

        $this->assertDatabaseMissing('hub_managers', [
            'hub_id' => $this->hub->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_admin_tidak_dapat_menambahkan_hub_dengan_data_tidak_valid(): void
    {
        $this->from(route('admin.hubs.create'))
            ->post(route('admin.hubs.store'), [
                'name' => '',
                'type' => 'INVALID_TYPE',
                'region_id' => 999999,
                'public_address' => '',
            ])
            ->assertRedirect(route('admin.hubs.create'))
            ->assertSessionHasErrors([
                'name',
                'type',
                'region_id',
                'public_address',
            ]);

        $this->assertDatabaseMissing('hubs', [
            'name' => '',
        ]);
    }

    public function test_admin_tidak_dapat_menonaktifkan_pengelola_milik_hub_lain(): void
    {
        $user = User::factory()->create();

        $manager = HubManager::create([
            'hub_id' => $this->hub->id,
            'user_id' => $user->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $anotherHub = Hub::create([
            'name' => 'Hub Cimahi',
            'type' => 'RW',
            'region_id' => $this->region->id,
            'public_address' => 'Jl. Cimahi No. 2',
            'description' => 'Hub lain',
            'status' => 'ACTIVE',
        ]);

        $this->patch(
            route('admin.hubs.managers.deactivate', [
                $anotherHub,
                $manager,
            ])
        )->assertNotFound();

        $this->assertDatabaseHas('hub_managers', [
            'id' => $manager->id,
            'assignment_status' => 'ACTIVE',
        ]);
    }

    public function test_admin_tidak_dapat_ditugaskan_sebagai_pengelola_hub(): void
    {
        $otherAdmin = User::factory()->admin()->create(['name' => 'Admin Cadangan']);

        $this->get(route('admin.hubs.show', $this->hub))
            ->assertOk()
            ->assertDontSee('Admin Cadangan');

        $this->post(
            route('admin.hubs.managers.store', $this->hub),
            ['user_id' => $otherAdmin->id]
        )->assertSessionHasErrors('user_id');

        $this->assertDatabaseMissing('hub_managers', [
            'hub_id' => $this->hub->id,
            'user_id' => $otherAdmin->id,
        ]);
    }

    public function test_hub_arsip_tidak_dapat_diubah_dan_form_hub_tidak_memiliki_h1_ganda(): void
    {
        $createHtml = $this->get(route('admin.hubs.create'))->assertOk()->getContent();
        $editHtml = $this->get(route('admin.hubs.edit', $this->hub))->assertOk()->getContent();

        $this->assertSame(1, substr_count($createHtml, '<h1'));
        $this->assertSame(1, substr_count($editHtml, '<h1'));

        $this->hub->update(['status' => 'ARCHIVED']);

        $this->get(route('admin.hubs.edit', $this->hub))
            ->assertRedirect(route('admin.hubs.show', $this->hub))
            ->assertSessionHas('error');

        $this->put(route('admin.hubs.update', $this->hub), [
            'name' => 'Hub Arsip Diubah',
            'type' => 'RW',
            'region_id' => $this->region->id,
            'public_address' => 'Jl. Baru',
        ])->assertSessionHasErrors('hub');

        $this->assertSame('Hub Bandung', $this->hub->fresh()->name);
    }

    public function test_detail_hub_menampilkan_info_peninjauan_pengelola_dan_jumlah_pengajuan_menunggu(): void
    {
        HubMembership::create([
            'hub_id' => $this->hub->id,
            'user_id' => User::factory()->create()->id,
            'status' => HubMembershipStatus::Pending,
            'requested_at' => now(),
        ]);

        $this->get(route('admin.hubs.show', $this->hub))
            ->assertOk()
            ->assertSee('Pengajuan Anggota')
            ->assertSee('Saat ini terdapat 1 pengajuan keanggotaan menunggu persetujuan Pengelola Hub.');
    }
}
