<?php

namespace Database\Seeders;

use App\Models\Hub;
use App\Models\Region;
use Illuminate\Database\Seeder;

class HubDemoSeeder extends Seeder
{
    public function run(): void
    {
        $host = config('database.connections.'.config('database.default').'.host');

        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->command?->error("HubDemoSeeder dibatalkan: DB host '{$host}' bukan lokal.");

            return;
        }
        $keterangan = 'Data contoh untuk pengujian, bukan hub sungguhan.';

        $kota = [
            '11' => 'Banda Aceh', '12' => 'Medan', '13' => 'Padang', '14' => 'Pekanbaru',
            '15' => 'Jambi', '16' => 'Palembang', '17' => 'Bengkulu', '18' => 'Bandar Lampung',
            '19' => 'Pangkalpinang', '21' => 'Tanjungpinang', '31' => 'Jakarta', '32' => 'Bandung',
            '33' => 'Semarang', '34' => 'Yogyakarta', '35' => 'Surabaya', '36' => 'Serang',
            '51' => 'Denpasar', '52' => 'Mataram', '53' => 'Kupang', '61' => 'Pontianak',
            '62' => 'Palangka Raya', '63' => 'Banjarbaru', '64' => 'Samarinda', '65' => 'Tanjung Selor',
            '71' => 'Manado', '72' => 'Palu', '73' => 'Makassar', '74' => 'Kendari',
            '75' => 'Gorontalo', '76' => 'Mamuju', '81' => 'Ambon', '82' => 'Sofifi',
            '91' => 'Jayapura', '92' => 'Manokwari', '93' => 'Merauke', '94' => 'Nabire',
            '95' => 'Wamena', '96' => 'Sorong',
        ];

        $nama = [
            'Melati', 'Anggrek', 'Kenanga', 'Mawar', 'Cempaka', 'Flamboyan', 'Bougenville', 'Teratai',
            'Dahlia', 'Seroja', 'Kamboja', 'Wijaya Kusuma', 'Sejahtera', 'Berkah', 'Mandiri', 'Lestari',
            'Hijau Daun', 'Bumi Asri', 'Sumber Rezeki', 'Harapan Baru', 'Guyub Rukun', 'Karya Bersama',
            'Maju Jaya', 'Tunas Muda', 'Pelangi', 'Cahaya', 'Mentari', 'Embun Pagi', 'Sahabat Alam',
            'Peduli Bumi', 'Resik', 'Asoka', 'Kemuning', 'Nusa Indah', 'Cendana', 'Beringin',
            'Merpati', 'Cendrawasih', 'Gotong Royong', 'Swadaya',
        ];

        $jenis = [
            ['Bank Sampah', 'BANK_SAMPAH'],
            ['Hub RW', 'RW'],
            ['Komunitas', 'KOMUNITAS'],
            ['Bank Sampah', 'BANK_SAMPAH'],
            ['Hub RW', 'RW'],
        ];

        foreach (Region::orderBy('code')->get() as $r => $region) {
            $tempat = $kota[$region->code] ?? $region->name;

            // Hub contoh yang sudah ada akan diganti namanya, bukan ditambah
            $contoh = Hub::active()
                ->where('region_id', $region->id)
                ->where('description', $keterangan)
                ->orderBy('id')
                ->get();

            $buatanLain = Hub::active()->where('region_id', $region->id)->count() - $contoh->count();

            for ($i = 0; $i < 5 - $buatanLain; $i++) {
                [$awalan, $tipe] = $jenis[$i];
                $kata = $nama[($r * 5 + $i) % count($nama)];

                $hub = $contoh[$i] ?? new Hub(['region_id' => $region->id, 'status' => 'ACTIVE']);

                $hub->fill([
                    'name' => "{$awalan} {$kata} {$tempat}",
                    'type' => $tipe,
                    'public_address' => "Jl. {$kata} No. ".($i + 1).", {$tempat}",
                    'description' => $keterangan,
                ])->save();
            }
        }
    }
}
