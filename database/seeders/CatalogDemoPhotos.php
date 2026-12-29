<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

final class CatalogDemoPhotos
{
    private const PHOTOS = [
        'demo.penjual1@sirkula.test' => [
            'Sepeda Lipat Bekas' => 'images/landing/sepeda-lipat.webp',
            'Kipas Angin Berdiri' => 'images/catalog/kipas.webp',
            'Botol PET Terpilah (lot 25 kg)' => 'images/landing/botol-pet.webp',
            'Tas dari Banner Bekas' => 'images/landing/tas-banner.webp',
        ],
        'demo.penjual2@sirkula.test' => [
            'Rak Buku Kayu 4 Susun' => 'images/landing/rak-buku.webp',
            'Buku Pelajaran SMA Paket 10' => 'images/catalog/buku.webp',
            'Kardus Bekas Bersih (lot 50 kg)' => 'images/catalog/kardus.webp',
            'Dompet Anyaman Plastik Daur Ulang' => 'images/catalog/dompet.webp',
        ],
    ];

    public static function attachMissing(): void
    {
        foreach (self::PHOTOS as $email => $photos) {
            $listings = DB::table('listings')
                ->join('users', 'users.id', '=', 'listings.user_id')
                ->where('users.email', $email)
                ->whereIn('listings.title', array_keys($photos))
                ->whereNotIn('listings.id', DB::table('listing_images')->select('listing_id'))
                ->pluck('listings.title', 'listings.id');

            foreach ($listings as $id => $title) {
                if (isset($photos[$title])) {
                    DB::table('listing_images')->insert([
                        'listing_id' => $id,
                        'path_foto' => $photos[$title],
                        'is_primary' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public static function removeDemoPhotos(): void
    {
        foreach (self::PHOTOS as $email => $photos) {
            DB::table('listing_images')
                ->whereIn('path_foto', $photos)
                ->whereIn('listing_id', DB::table('listings')
                    ->join('users', 'users.id', '=', 'listings.user_id')
                    ->where('users.email', $email)
                    ->select('listings.id'))
                ->delete();
        }
    }
}
