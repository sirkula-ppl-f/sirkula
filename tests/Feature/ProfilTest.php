<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\Hub;
use App\Models\HubMembership;
use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('profil.edit'));

        $response->assertRedirect(route('login'));
    }

    public function test_profile_page_can_be_rendered_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('profil.edit'));

        $response->assertStatus(200);
        $response->assertViewIs('profil.edit');
        $response->assertSee('<title>Edit Profil Publik · Sirkula</title>', false);
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        $response->assertDontSee('▾');
    }

    public function test_user_can_update_name_and_region(): void
    {
        $user = User::factory()->create();

        $region = Region::create([
            'name' => 'Jawa Timur',
            'code' => '35',
        ]);

        $response = $this->actingAs($user)->patch(route('profil.update'), [
            'name' => 'Putri Tania',
            'region_id' => $region->id,
        ]);

        $response->assertRedirect(route('profil.edit'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Putri Tania',
            'region_id' => $region->id,
        ]);
    }

    public function test_validation_fails_if_name_or_region_is_missing_or_invalid(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patch(route('profil.update'), [
            'name' => '',
            'region_id' => 99999,
        ]);

        $response->assertSessionHasErrors(['name', 'region_id']);
    }

    public function test_guest_can_view_public_profile_with_approved_hubs_and_active_listings_only(): void
    {
        $user = User::factory()->create([
            'name' => 'Warga Sirkula',
            'email' => 'rahasia@example.com',
            'status' => UserStatus::Active,
        ]);

        $region = Region::create([
            'name' => 'Jawa Timur',
            'code' => '35',
        ]);

        $approvedHub = Hub::create([
            'name' => 'Hub Aktif',
            'type' => 'BANK_SAMPAH',
            'region_id' => $region->id,
            'public_address' => 'Nganjuk',
            'status' => 'ACTIVE',
        ]);

        $pendingHub = Hub::create([
            'name' => 'Hub Pending',
            'type' => 'RW',
            'region_id' => $region->id,
            'public_address' => 'Nganjuk',
            'status' => 'ACTIVE',
        ]);

        $inactiveHub = Hub::create([
            'name' => 'Hub Nonaktif',
            'type' => 'KOMUNITAS',
            'region_id' => $region->id,
            'public_address' => 'Nganjuk',
            'status' => 'ARCHIVED',
        ]);

        HubMembership::create([
            'user_id' => $user->id,
            'hub_id' => $approvedHub->id,
            'status' => 'APPROVED',
        ]);

        HubMembership::create([
            'user_id' => $user->id,
            'hub_id' => $pendingHub->id,
            'status' => 'PENDING',
        ]);

        HubMembership::create([
            'user_id' => $user->id,
            'hub_id' => $inactiveHub->id,
            'status' => 'APPROVED',
        ]);

        $activeListing = Listing::factory()->create([
            'user_id' => $user->id,
            'title' => 'Barang Tayang',
        ]);

        $hiddenListing = Listing::factory()
            ->dinonaktifkanAdmin()
            ->create([
                'user_id' => $user->id,
                'title' => 'Barang Disembunyikan',
            ]);

        $response = $this->get(route('profil.show', $user));

        $response->assertOk();
        $response->assertSee('Warga Sirkula');
        $response->assertDontSee('rahasia@example.com');

        $response->assertSee('Hub Aktif');
        $response->assertDontSee('Hub Pending');
        $response->assertDontSee('Hub Nonaktif');

        $response->assertSee('Barang Tayang');
        $response->assertDontSee('Barang Disembunyikan');
    }
}
