<?php

namespace Tests\Browser;

use App\Enums\HubMembershipStatus;
use App\Enums\ListingType;
use App\Models\Category;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\HubMembership;
use App\Models\Listing;
use App\Models\Material;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class ListingVerificationTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_pengelola_hub_dapat_menyetujui_listing_dan_langsung_tayang_di_katalog(): void
    {
        $region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $hub = $this->createHub($region, 'Hub Bandung');
        $category = Category::factory()->forTypes(ListingType::Preloved)->create();

        $manager = User::factory()->create(['region_id' => $region->id]);
        HubManager::create([
            'hub_id' => $hub->id,
            'user_id' => $manager->id,
            'assignment_status' => 'ACTIVE',
            'assigned_at' => now(),
        ]);

        $seller = User::factory()->create(['region_id' => $region->id]);
        HubMembership::create([
            'hub_id' => $hub->id,
            'user_id' => $seller->id,
            'status' => HubMembershipStatus::Approved,
            'requested_at' => now(),
            'reviewed_at' => now(),
        ]);

        $listing = Listing::factory()->create([
            'user_id' => $seller->id,
            'category_id' => $category->id,
            'hub_id' => $hub->id,
            'region_id' => $region->id,
            'title' => 'Sepeda Lipat Warga',
            'review_status' => Listing::REVIEW_PENDING,
            'publish_status' => 'INACTIVE',
        ]);

        $this->browse(function (Browser $browser) use ($manager, $listing) {
            $browser->loginAs($manager)
                ->visit('/pengelola/verifikasi-listing')
                ->assertSee('Sepeda Lipat Warga')
                ->click('a[href="'.route('manager.listing-verification.show', $listing).'"]')
                ->waitForText('Keputusan verifikasi')
                ->assertSee('Sepeda Lipat Warga')
                ->click('button[value="APPROVED"]')
                ->waitForText('Listing berhasil Disetujui.')
                ->visit('/katalog/'.$listing->id)
                ->assertSee('Sepeda Lipat Warga');
        });
    }

    public function test_admin_peninjau_cadangan_menolak_listing_dan_penjual_melihat_alasan_serta_notifikasi(): void
    {
        $region = Region::create(['name' => 'Bandung', 'code' => 'BDG']);
        $hub = $this->createHub($region, 'Hub Tanpa Pengelola');
        $category = Category::factory()->forTypes(ListingType::Recyclable)->create();
        $material = Material::factory()->create(['name' => 'Kardus Bekas']);

        $admin = User::factory()->admin()->create();
        $seller = User::factory()->create(['region_id' => $region->id]);

        $listing = Listing::factory()->create([
            'user_id' => $seller->id,
            'category_id' => $category->id,
            'material_id' => $material->id,
            'listing_type' => ListingType::Recyclable->value,
            'sale_unit' => 'LOT',
            'weight_per_lot_kg' => 15,
            'hub_id' => $hub->id,
            'region_id' => $region->id,
            'title' => 'Kardus Terpilah',
            'review_status' => Listing::REVIEW_PENDING,
            'publish_status' => 'INACTIVE',
        ]);

        $reason = 'Foto dan keterangan berat lot masih kurang jelas.';

        $this->browse(function (Browser $browser) use ($admin, $seller, $listing, $reason) {
            $browser->loginAs($admin)
                ->visit('/admin')
                ->click('[dusk="nav-admin-listing-verification"]')
                ->waitForText('Kardus Terpilah')
                ->click('a[href="'.route('manager.listing-verification.show', $listing).'"]')
                ->waitForText('Material Daur Ulang')
                ->assertSee('Kardus Bekas')
                ->assertSee('15 kg')
                ->click('button[value="REJECTED"]')
                ->waitFor('#reason-error')
                ->type('textarea[name="reason"]', $reason)
                ->click('button[value="REJECTED"]')
                ->waitForText('Listing berhasil Ditolak.');

            $browser->loginAs($seller)
                ->visit('/listings?status=ditolak')
                ->assertSee('Kardus Terpilah')
                ->assertSeeIn('[dusk="alasan-tolak"]', $reason)
                ->visit('/notifikasi')
                ->assertSee('Listing ditolak')
                ->assertSee($reason);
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
