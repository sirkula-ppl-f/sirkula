<?php

namespace Tests\Browser;

use App\Models\User;
use Database\Seeders\CatalogDemoSeeder;
use Database\Seeders\MasterDataSeeder;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class NavbarAndCatalogPhotosTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_navbar_desktop_dan_mobile_menampilkan_menu_utama_ikon_dan_dropdown_akun(): void
    {
        $warga = User::factory()->create(['name' => 'Rina Kartika']);

        $this->browse(function (Browser $browser) use ($warga) {
            $browser->resize(1280, 800)
                ->loginAs($warga)
                ->visit('/dashboard')
                ->assertSeeIn('nav', 'Beranda')
                ->assertVisible('@nav-catalog')
                ->assertVisible('@nav-guides-public')
                ->assertVisible('@nav-hubs-directory')
                ->assertVisible('@nav-reference-prices')
                ->assertVisible('@nav-cart')
                ->assertVisible('@nav-notifications')
                ->assertVisible('@nav-account')
                ->assertMissing('@nav-toggle')
                ->click('@nav-account')
                ->assertVisible('@nav-buyer-orders')
                ->assertVisible('@nav-seller-orders')
                ->assertVisible('@nav-hub-memberships')
                ->assertVisible('@nav-profil')
                ->assertVisible('@nav-circular-activity')
                ->assertVisible('@logout-button');

            // Klik di luar dropdown menutup menu akun.
            $browser->click('#konten')
                ->assertMissing('@nav-profil');

            $devTools = new ChromeDevToolsDriver($browser->driver);
            $devTools->execute('Emulation.setDeviceMetricsOverride', [
                'width' => 360,
                'height' => 740,
                'deviceScaleFactor' => 1,
                'mobile' => true,
            ]);

            try {
                $browser->visit('/dashboard')
                    ->assertVisible('@nav-toggle')
                    ->assertAttribute('@nav-toggle', 'aria-expanded', 'false')
                    ->assertMissing('@nav-catalog')
                    ->click('@nav-toggle')
                    ->assertAttribute('@nav-toggle', 'aria-expanded', 'true')
                    ->assertVisible('@nav-catalog')
                    ->assertVisible('@nav-cart')
                    ->assertVisible('@nav-notifications')
                    ->assertVisible('@nav-account')
                    ->click('@nav-account')
                    ->assertVisible('@nav-buyer-orders')
                    ->assertVisible('@nav-profil')
                    ->assertVisible('@logout-button');

                [$scrollWidth, $innerWidth] = $browser->script(
                    'return [document.documentElement.scrollWidth, window.innerWidth];'
                )[0];

                $this->assertLessThanOrEqual($innerWidth, $scrollWidth);

                $browser->click('@nav-toggle')
                    ->assertAttribute('@nav-toggle', 'aria-expanded', 'false')
                    ->assertMissing('@nav-catalog');
            } finally {
                $devTools->execute('Emulation.clearDeviceMetricsOverride');
            }
        });
    }

    public function test_delapan_foto_produk_demo_katalog_tampil_di_daftar_dan_detail(): void
    {
        $this->seed([MasterDataSeeder::class, CatalogDemoSeeder::class]);

        $this->browse(function (Browser $browser) {
            $browser->resize(1280, 800)
                ->visit(route('catalog.index'))
                ->assertSee('Kipas Angin Berdiri')
                ->assertSee('Dompet Anyaman Plastik Daur Ulang');

            $browser->waitUsing(5, 100, function () use ($browser): bool {
                return (bool) $browser->script(
                    "const imgs = Array.from(document.querySelectorAll('main img'));"
                    .'return imgs.length === 8 && imgs.every((img) => img.complete && img.naturalWidth > 0);'
                )[0];
            });

            $browser->clickLink('Kipas Angin Berdiri')
                ->waitFor('#main-listing-photo')
                ->waitUsing(5, 100, function () use ($browser): bool {
                    return (bool) $browser->script(
                        "const img = document.getElementById('main-listing-photo');"
                        .'return Boolean(img && img.complete && img.naturalWidth > 0);'
                    )[0];
                });
        });
    }
}
