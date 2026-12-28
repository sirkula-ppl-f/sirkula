<?php

namespace Tests\Feature\Cart;

use App\Models\CartItem;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-11: keranjang menampilkan foto utama barang.
 */
class CartPhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_keranjang_menampilkan_foto_utama_bukan_foto_lain(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['user_id' => $seller->id, 'stock' => 5, 'price' => 10000]);

        ListingImage::query()->create(['listing_id' => $listing->id, 'path_foto' => 'listings/foto-kedua.jpg', 'is_primary' => false]);
        ListingImage::query()->create(['listing_id' => $listing->id, 'path_foto' => 'listings/foto-utama.jpg', 'is_primary' => true]);

        $item = CartItem::query()->create([
            'user_id' => $buyer->id,
            'listing_id' => $listing->id,
            'quantity' => 1,
            'price_seen' => 10000,
        ]);

        $this->actingAs($buyer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee('listings/foto-utama.jpg', false)
            ->assertDontSee('listings/foto-kedua.jpg', false)
            ->assertSee('dusk="cart-photo-'.$item->id.'"', false);
    }

    public function test_barang_tanpa_foto_tetap_tampil_tanpa_gambar(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['stock' => 5, 'price' => 10000]);

        CartItem::query()->create([
            'user_id' => $buyer->id,
            'listing_id' => $listing->id,
            'quantity' => 1,
            'price_seen' => 10000,
        ]);

        $this->actingAs($buyer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee($listing->title)
            ->assertDontSee('cart-photo-', false);
    }
}
