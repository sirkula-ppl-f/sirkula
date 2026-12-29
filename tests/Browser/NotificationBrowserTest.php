<?php

namespace Tests\Browser;

use App\Models\Listing;
use App\Models\User;
use App\Notifications\ListingApprovedNotification;
use App\Support\NotificationSender;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class NotificationBrowserTest extends DuskTestCase
{
    public function test_warga_dapat_melihat_notifikasi_di_browser(): void
    {
        $user = User::factory()->create();

        NotificationSender::send(
            $user,
            new ListingApprovedNotification(Listing::factory()->create())
        );

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                ->visit('/dashboard')
                ->click('@nav-notifications')
                ->waitForLocation('/notifikasi')
                ->assertSee('Notifikasi')
                ->assertSee('Listing disetujui')
                ->click('a[href*="filter=unread"]')
                ->waitForText('Belum dibaca (1)')
                ->assertSee('Belum dibaca (1)');
        });
    }
}
