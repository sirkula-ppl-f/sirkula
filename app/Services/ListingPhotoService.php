<?php

namespace App\Services;

use App\Models\Listing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Throwable;

class ListingPhotoService
{
    /**
     * Decode dan re-encode setiap berkas.
     * Metadata lokasi/EXIF ikut terhapus tanpa menulis berkas.
     *
     * @param  array<int, UploadedFile>  $files
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function olahFoto(array $files): array
    {
        $manager = ImageManager::usingDriver(Driver::class);
        $hasil = [];

        foreach (array_values($files) as $index => $file) {
            try {
                $hasil[] = (string) $manager
                    ->decode($file)
                    ->encodeUsingFormat(Format::JPEG, quality: 90);
            } catch (Throwable) {
                throw ValidationException::withMessages([
                    "fotos.$index" => 'Foto ke-'.($index + 1).' tidak dapat diproses. Pastikan berkas adalah gambar JPEG/PNG yang valid.',
                ]);
            }
        }

        return $hasil;
    }

    /**
     * Tulis hasil olah ke disk dan catat di tabel foto.
     *
     * @param  list<string>  $hasilOlah
     * @return list<string>
     */
    public function simpanFoto(Listing $listing, array $hasilOlah): array
    {
        $paths = [];

        try {
            foreach ($hasilOlah as $index => $encoded) {
                $path = 'listings/'.Str::random(40).'.jpg';

                Storage::disk('public')->put($path, $encoded);
                $paths[] = $path;

                $listing->images()->create([
                    'path_foto' => $path,
                    'is_primary' => $index === 0,
                ]);
            }
        } catch (Throwable $e) {
            Storage::disk('public')->delete($paths);

            throw $e;
        }

        return $paths;
    }
}
