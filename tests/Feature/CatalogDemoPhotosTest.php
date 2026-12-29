<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingImage;
use Database\Seeders\CatalogDemoSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogDemoPhotosTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_photos_work_for_new_and_existing_listings(): void
    {
        config(['database.connections.sqlite.host' => 'localhost']);
        $this->seed([MasterDataSeeder::class, CatalogDemoSeeder::class]);
        $this->assertDatabaseCount('listing_images', 8);
        foreach (ListingImage::all() as $image) {
            $this->assertFileExists(public_path($image->path_foto));
            $this->assertSame(asset($image->path_foto), $image->url);
        }

        $migration = require database_path('migrations/2026_12_29_000000_add_catalog_demo_photos.php');
        $migration->down();
        $this->assertDatabaseCount('listing_images', 0);
        $other = Listing::factory()->create(['title' => 'Kipas Angin Berdiri']);
        $bike = Listing::where('title', 'Sepeda Lipat Bekas')->firstOrFail();
        $bike->images()->create(['path_foto' => 'listings/original.jpg', 'is_primary' => true]);
        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('listing_images', 8);
        $this->assertEmpty($other->images);
        $this->assertSame('listings/original.jpg', $bike->images->sole()->path_foto);
        $this->get(route('catalog.index'))->assertOk()->assertSee(asset('images/catalog/kipas.webp'));
    }
}
