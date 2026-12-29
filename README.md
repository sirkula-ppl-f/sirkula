# Sirkula

Sirkula adalah marketplace berbasis web untuk barang bekas, material daur ulang, dan produk upcycle. Listing diperiksa dulu oleh pengelola hub (bank sampah, RW, atau komunitas) sebelum tampil di katalog.

Proyek mata kuliah PPL, Kelompok F, Sistem Informasi, Telkom University.

Batasan yang disengaja:

- Pembayaran memakai Midtrans mode sandbox. Tidak ada uang sungguhan.
- Alur sistem selesai saat pesanan lunas. Pengiriman dan serah-terima diatur langsung oleh penjual dan pembeli.
- Harga acuan hanya informasi, tidak mengubah harga penjual.

## Fitur per peran

| Peran | Yang bisa dilakukan |
|---|---|
| Tamu | Melihat katalog, direktori hub, harga acuan material, etalase, dan panduan |
| Warga | Bergabung ke hub, menjual (barang bekas, material per lot, produk upcycle), belanja, membayar, melihat riwayat pesanan dan catatan aktivitas sirkular |
| Pengelola hub | Menyetujui atau menolak anggota dan listing di hub yang ditugaskan |
| Admin | Mengelola hub, kategori, material, harga acuan, panduan, dan akun; moderasi listing; log audit; dashboard dan ekspor CSV |

Pengelola hub bukan peran tersendiri di database. Ia warga yang ditugaskan admin ke hub tertentu.

## Teknologi

- PHP 8.3+, Laravel 13, Laravel Fortify
- Blade, Tailwind CSS 4, JavaScript murni, Vite
- MySQL 8
- Midtrans Snap (sandbox)
- PHPUnit, Laravel Dusk, Laravel Pint, GitHub Actions

## Menjalankan di lokal

Butuh PHP 8.3+, Composer 2, Node 20 atau 22, MySQL 8, dan Google Chrome (untuk Dusk). Panduan lengkap untuk Windows, termasuk instalasi dan troubleshooting, ada di [SETUP.md](SETUP.md).

```bash
git clone https://github.com/sirkula-ppl-f/sirkula.git
cd sirkula
composer install
npm install
cp .env.example .env
php artisan key:generate
mysql -u root -e "CREATE DATABASE sirkula CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Isi `.env` sebelum lanjut:

| Variabel | Keterangan |
|---|---|
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Akun admin pertama. Kalau kosong, akun admin tidak dibuat |
| `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY` | Key sandbox, hanya perlu untuk mencoba pembayaran |
| `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` | Disarankan untuk lokal |

Lalu siapkan database dan jalankan aplikasi:

```bash
php artisan migrate --seed
php artisan storage:link

php artisan serve    # terminal 1
npm run dev          # terminal 2
```

Buka <http://127.0.0.1:8000>.

`--seed` mengisi akun admin, kategori, material, wilayah, dan panduan. Pesanan kedaluwarsa dan pengecekan ulang pembayaran berjalan lewat scheduler. Untuk mencobanya, jalankan `php artisan schedule:work` di terminal lain.

### Data contoh

Khusus database lokal. Jalankan berurutan, karena katalog memakai hub yang sudah ada:

```bash
php artisan db:seed --class=HubDemoSeeder
php artisan db:seed --class=CatalogDemoSeeder
php artisan db:seed --class=ReferencePriceDemoSeeder
php artisan db:seed --class=CircularActivityDemoSeeder
```

`ReferencePriceDemoSeeder` butuh akun admin, jadi `ADMIN_*` harus sudah diisi.

> Tim memakai satu database online bersama. Pastikan `.env` mengarah ke `127.0.0.1` sebelum menjalankan migrasi atau seeder. Aturannya ada di [SETUP.md bagian 5d](SETUP.md#5d-db-online-bersama-tim).

## Struktur kode

```
app/Http/Controllers   menerima request; Admin/ dan Manager/ untuk panel masing-masing
app/Http/Requests      validasi input
app/Services           aturan bisnis: checkout, stok, pembayaran, moderasi, dan lainnya
app/Models, app/Enums  data dan daftar status
routes/modules         route per modul, dimuat otomatis
lang/id                teks antarmuka
tests/Feature          tes fitur
tests/Browser          tes Dusk
```

Harga, stok, dan status pembayaran hanya dihitung di server. Aturan pemakaian antar modul (kolom, scope, service) ditulis di [routes/modules/README.md](routes/modules/README.md).

## Testing

```bash
vendor/bin/pint --test    # cek format, tanpa --test untuk merapikan
php artisan test          # tes unit dan fitur, memakai SQLite in-memory
php artisan dusk          # tes browser
```

Dusk butuh database `sirkula_dusk`, file `.env.dusk.local`, dan server yang menyala. Langkahnya ada di [SETUP.md bagian 8](SETUP.md#8-testing).

CI menjalankan Pint dan `php artisan test` di setiap PR. Dusk tidak ikut di CI, jadi jalankan di laptop sebelum membuka PR.

## Alur kerja

1. Ambil versi terbaru: `git checkout develop`, lalu `git pull --ff-only origin develop`.
2. Buat branch dari `develop`, misalnya `feature/PBI-05-harga-acuan` atau `fix/PBI-05-format-harga`.
3. Tulis commit dengan key Jira, misalnya `feat(SP-5): tambah grafik tren harga`.
4. Jalankan Pint dan tes, push, lalu buka PR ke `develop`.
5. Merge dengan **Squash and merge** setelah CI hijau dan ada minimal satu approval.

Jangan push langsung ke `develop` atau `main`. Migrasi yang sudah di-merge tidak diedit; buat migrasi baru.

## Tim

| Nama | Bagian |
|---|---|
| Adnan Dinata Hidaryan | Hub, keanggotaan hub, verifikasi listing (PBI-01, 02, 03) |
| Faris Yahya Ayyash Alfatih | Autentikasi, kategori dan material, harga acuan, moderasi listing (PBI-04, 05, 06) |
| Adelia Fitri Pramushinta | Listing barang bekas, material daur ulang, etalase dan upcycle (PBI-07, 08, 09) |
| Abdullah Muchtar Rasyid | Katalog, checkout, riwayat pesanan (PBI-10, 12, 14) |
| Mohammad Rifqy Bobby Aryaputra Pratama | Keranjang, pembayaran, pembatalan dan rekonsiliasi (PBI-11, 13, 15) |
| Putri Tania Adelfianti | Profil publik, notifikasi, panduan (PBI-16, 17, 18) |
| Figo Al Ghifari | Project manager, status akun, aktivitas sirkular, dashboard admin (PBI-19, 20, 21) |
