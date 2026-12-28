<?php

namespace Database\Seeders;

use App\Models\Guide;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class GuideSeeder extends Seeder
{
    public function run(): void
    {
        $guides = [
            [
                'Memahami tiga tipe listing',
                ['listing_form', 'dashboard'],
                'published',
                'SIRKULA memiliki tiga tipe listing, yaitu Barang Bekas (PRELOVED), Material Daur Ulang (RECYCLABLE), dan Produk Upcycle (UPCYCLE). Pilih tipe listing sesuai dengan kondisi dan jenis material yang ingin ditawarkan.',
            ],
            [
                'Satuan lot untuk material',
                ['listing_form', 'detail_page'],
                'published',
                'Material dijual per lot. Cantumkan berat total per lot agar pembeli bisa membandingkan dengan harga acuan.',
            ],
            [
                'Menjual dengan bertanggung jawab',
                ['detail_page'],
                'draft',
                'Pastikan material bersih, terpilah, dan sesuai deskripsi sebelum diterbitkan.',
            ],
            [
                'Batasan klaim dampak',
                ['dashboard'],
                'archived',
                'Klaim dampak lingkungan hanya boleh berdasarkan data yang bisa diverifikasi.',
            ],
        ];

        foreach ($guides as [$title, $placements, $status, $body]) {
            $guide = Guide::updateOrCreate(
                ['slug' => Str::slug($title)],
                [
                    'title' => $title,
                    'status' => $status,
                    'body' => $body,
                ]
            );

            $guide->syncPlacements($placements);
        }
    }
}
