<?php

namespace Tests\Feature\Listing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingPhotoRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_foto_listing_di_disk_public_dapat_diakses_tanpa_403(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('sepeda.jpg', 100, 100);
        Storage::disk('public')->put('listings/contoh-sepeda.jpg', file_get_contents($file->getRealPath()));

        $this->get('/storage/listings/contoh-sepeda.jpg')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_foto_listing_yang_tidak_ada_mengembalikan_404_bukan_403(): void
    {
        Storage::fake('public');

        $this->get('/storage/listings/tidak-ada.jpg')
            ->assertNotFound();
    }
}
