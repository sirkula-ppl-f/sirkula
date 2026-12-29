<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fallback penyajian foto listing publik saat symlink public/storage tidak tersedia
 * (misalnya di lingkungan cloud) agar tidak tertangkap route storage.local yang mengembalikan 403.
 */
class ListingPhotoController extends Controller
{
    public function __invoke(string $filename): StreamedResponse
    {
        $path = 'listings/'.$filename;

        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
