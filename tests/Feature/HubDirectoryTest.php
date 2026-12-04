<?php

namespace Tests\Feature;

use App\Models\Hub;
use App\Models\HubManager;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HubDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private Region $region;

    protected function setUp(): void
    {
        parent::setUp();

        $this->region = Region::create([
            'name' => 'Kota Bandung',
            'code' => 'BDG',
        ]);
    }

    public function test_guest_dapat_melihat_hanya_hub_aktif_dan_informasi_publiknya(): void
    {
        $activeHub = $this->createHub('Hub Aktif', 'ACTIVE', 'Jl. Aktif No. 1');
        $this->createHub('Hub Arsip', 'ARCHIVED', 'Jl. Arsip No. 2');
        $manager = User::factory()->create(['email' => 'pengelola-rahasia@example.test']);

        HubManager::create([
            'hub_id' => $activeHub->id,
            'user_id' => $manager->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $this->get(route('hubs.index'))
            ->assertOk()
            ->assertSee('Hub Aktif')
            ->assertSee('Kota Bandung')
            ->assertSee('Jl. Aktif No. 1')
            ->assertDontSee('Hub Arsip')
            ->assertDontSee('Jl. Arsip No. 2')
            ->assertDontSee('Deskripsi internal tidak ditampilkan di direktori.')
            ->assertDontSee('pengelola-rahasia@example.test');
    }

    public function test_warga_dan_admin_dapat_melihat_direktori_hub(): void
    {
        $this->createHub('Hub Bersama', 'ACTIVE', 'Jl. Bersama No. 3');

        $this->actingAs(User::factory()->create())
            ->get(route('hubs.index'))
            ->assertOk()
            ->assertSee('Hub Bersama');

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('hubs.index'))
            ->assertOk()
            ->assertSee('Hub Bersama');
    }

    public function test_navigasi_guest_dan_pengguna_memuat_tautan_direktori_hub(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Direktori Hub')
            ->assertSee('href="'.route('hubs.index').'"', false);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Direktori Hub')
            ->assertSee('href="'.route('hubs.index').'"', false);
    }

    public function test_halaman_admin_hub_tidak_memiliki_heading_h1_ganda(): void
    {
        $hub = $this->createHub('Hub Heading', 'ACTIVE', 'Jl. Heading No. 4');
        $admin = User::factory()->admin()->create();

        $indexHtml = $this->actingAs($admin)
            ->get(route('admin.hubs.index'))
            ->assertOk()
            ->getContent();

        $showHtml = $this->actingAs($admin)
            ->get(route('admin.hubs.show', $hub))
            ->assertOk()
            ->assertSee('Hub Heading')
            ->getContent();

        $this->assertSame(1, substr_count($indexHtml, '<h1'));
        $this->assertSame(1, substr_count($showHtml, '<h1'));
    }

    private function createHub(string $name, string $status, string $address): Hub
    {
        return Hub::create([
            'name' => $name,
            'type' => 'BANK_SAMPAH',
            'region_id' => $this->region->id,
            'public_address' => $address,
            'description' => 'Deskripsi internal tidak ditampilkan di direktori.',
            'status' => $status,
        ]);
    }
}
