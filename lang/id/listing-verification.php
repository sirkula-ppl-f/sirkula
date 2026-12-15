<?php

return [
    'nav' => 'Verifikasi Listing',
    'title' => 'Verifikasi Listing Hub',
    'description' => 'Tinjau listing yang menunggu verifikasi pada Hub yang Anda kelola.',
    'empty' => 'Tidak ada listing yang menunggu verifikasi.',
    'detail' => 'Detail',
    'back' => 'Kembali ke antrean',
    'listing_id' => 'ID :id',
    'columns' => [
        'listing' => 'Listing',
        'seller' => 'Penjual',
        'hub' => 'Hub',
        'region' => 'Wilayah',
        'submitted' => 'Diajukan',
        'action' => 'Aksi',
    ],
    'fields' => [
        'category' => 'Kategori',
        'condition' => 'Kondisi',
        'price' => 'Harga',
        'stock' => 'Stok',
        'seller' => 'Penjual',
        'hub' => 'Hub',
        'region' => 'Wilayah',
        'description' => 'Deskripsi',
        'photo' => 'Foto listing :title',
        'no_photo' => 'Tidak ada foto',
    ],
    'form' => [
        'title' => 'Keputusan verifikasi',
        'description' => 'Persetujuan hanya mengubah status verifikasi Hub. Moderasi admin dan status publikasi tidak berubah.',
        'reason' => 'Alasan penolakan',
        'reason_hint' => 'Wajib untuk penolakan, :min–:max karakter.',
        'approve' => 'Setujui Listing',
        'reject' => 'Tolak Listing',
    ],
    'action' => [
        'APPROVED' => 'Disetujui',
        'REJECTED' => 'Ditolak',
    ],
    'history' => [
        'title' => 'Riwayat verifikasi',
        'empty' => 'Belum ada keputusan verifikasi.',
        'time' => 'Waktu',
        'action' => 'Keputusan',
        'manager' => 'Pengelola',
        'reason' => 'Alasan',
    ],
    'validation' => [
        'not_pending' => 'Listing ini sudah diproses. Muat ulang antrean untuk melihat status terbaru.',
        'reason_required' => 'Alasan wajib diisi saat menolak listing.',
    ],
    'immutable' => [
        'update' => 'Riwayat verifikasi listing tidak dapat diubah.',
        'delete' => 'Riwayat verifikasi listing tidak dapat dihapus.',
    ],
    'flash' => [
        'reviewed' => 'Listing berhasil :action.',
    ],
];
