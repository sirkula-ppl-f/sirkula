# Route per modul

Setiap PBI/modul menaruh route-nya di file sendiri di folder ini, misalnya `routes/modules/listing.php`. Tujuannya supaya anggota tim tidak bentrok saat mengedit `routes/web.php`.

- Semua file `*.php` di folder ini dimuat otomatis oleh `routes/web.php`, **urut nama file**.
- Middleware `web` (sesi, CSRF, cookie) sudah otomatis terpasang. Tidak perlu ditambahkan lagi.
- Jangan menaruh route login/registrasi/logout/reset kata sandi di sini. Route itu milik Fortify.
- Nama route wajib unik di seluruh aplikasi. Awali dengan nama modul, misalnya `listing.index`.

## Grup middleware

| Grup | Siapa yang boleh | Middleware |
|---|---|---|
| Tamu/publik | semua orang | tanpa tambahan |
| Warga | user login yang statusnya ACTIVE (warga maupun admin) | `['auth', 'active']` |
| Admin | user login, ACTIVE, dengan role ADMIN | `['auth', 'active', 'role:ADMIN']` + prefix `admin` + nama `admin.` |

- `auth`: tamu diarahkan ke halaman login.
- `active`: user yang statusnya SUSPENDED langsung di-logout dan diarahkan ke login dengan pesan. Middleware ini sudah terpasang global di grup `web` (bootstrap/app.php), sehingga berlaku juga di halaman publik. Tetap tulis `active` di grup supaya maksud route terlihat jelas.
- `role:ADMIN`: user dengan role lain mendapat 403.
- Pengelola Hub **bukan role**. Pengecekannya lewat penugasan di tabel `hub_managers` (PBI-01), biasanya memakai Policy.

## Contoh file modul

```php
<?php

// routes/modules/listing.php

use App\Http\Controllers\ListingController;
use Illuminate\Support\Facades\Route;

// Publik
Route::get('/barang', [ListingController::class, 'index'])->name('listing.index');

// Warga
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/barang/baru', [ListingController::class, 'create'])->name('listing.create');
    Route::post('/barang', [ListingController::class, 'store'])->name('listing.store');
});

// Admin → URL /admin/barang, nama route admin.listing.index
Route::middleware(['auth', 'active', 'role:ADMIN'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/barang', [ListingController::class, 'adminIndex'])->name('listing.index');
    });
```

Cek hasilnya dengan `php artisan route:list --path=barang`.

## Data master: kategori dan jenis material (PBI-04)

Kategori produk dan jenis material berlaku **nasional** (seluruh Indonesia). Tabelnya tidak punya `region_id` atau kolom wilayah lain, dan teks UI tidak memakai istilah lokal daerah tertentu. Admin mengelolanya di `/admin/kategori` dan `/admin/material`. Data yang sudah dipakai hanya bisa dinonaktifkan, tidak bisa dihapus.

### Tipe listing dan tabel

`App\Enums\ListingType` disimpan sebagai string di `category_listing_types.listing_type` dan `listings.listing_type`.

| Case | Nilai | `label()` |
|---|---|---|
| `Preloved` | `PRELOVED` | Barang Bekas |
| `Recyclable` | `RECYCLABLE` | Material Daur Ulang |
| `Upcycle` | `UPCYCLE` | Produk Upcycle |

| Tabel | Kolom |
|---|---|
| `categories` | `id`, `name` (maks. 100), `slug` (unik, tidak berubah setelah dibuat), `description`, `is_active`, timestamps |
| `category_listing_types` | `category_id` (cascade saat kategori dihapus), `listing_type`; unik per pasangan |
| `materials` | `id`, `name` (maks. 100), `slug` (unik, tidak berubah), `description`, `is_active`, timestamps |

### Model dan scope

```php
// Pilihan di form listing: hanya data aktif, kategori yang berlaku untuk tipe listing itu.
Category::active()->forListingType(ListingType::Preloved)->orderBy('name')->get();
Material::active()->orderBy('name')->get();

$category->listingTypes();       // Collection<ListingType>, urut sesuai enum
$category->isInUse();            // sudah dipakai? (lihat di bawah)
Category::withInUse()->paginate(); // atribut in_use lewat subquery, tanpa query per baris
```

"Dipakai" berarti ada baris di `listings.category_id` (kategori), atau di `listings.material_id` / `reference_prices.material_id` (material). Pengecekan memakai `DB::table()`, bukan relasi Eloquent, jadi **semua baris dihitung**, termasuk listing yang di-soft-delete, ditolak, atau nonaktif. Tabel atau kolom yang belum ada dilewati (`Schema::hasColumn`).

### Validasi listing baru

Pakai rule ini di FormRequest listing (PBI-07/08/09). Kategori/material nonaktif ditolak, kategori yang tidak berlaku untuk tipe listing juga ditolak. Listing lama yang sudah memakainya tidak ikut berubah.

```php
use App\Enums\ListingType;
use App\Rules\ActiveCategoryForType;
use App\Rules\ActiveMaterial;
use Illuminate\Validation\Rule;

public function rules(): array
{
    // Tipe dipilih di form: pakai tryFrom(), bukan from(), karena input bisa tidak valid.
    $type = ListingType::tryFrom((string) $this->input('listing_type'));

    return [
        'listing_type' => ['required', Rule::enum(ListingType::class)],
        'category_id' => ['required', 'integer', ...($type ? [new ActiveCategoryForType($type)] : [])],
        'material_id' => ['required', 'integer', new ActiveMaterial],
    ];
}
```

Bila form hanya untuk satu tipe, cukup `new ActiveCategoryForType(ListingType::Preloved)`.

### Kewajiban migrasi PBI lain

Pengecekan "Dipakai" dan larangan hapus hanya berlaku bila nama kolom dan FK-nya seperti ini:

```php
// PBI-07/08: migrasi listings asli (menggantikan stub dari PR #8)
$table->string('listing_type', 20);
$table->foreignId('category_id')->constrained()->restrictOnDelete();
$table->foreignId('material_id')->constrained()->restrictOnDelete(); // boleh ->nullable() bila tidak semua tipe butuh material

// PBI-05: migrasi reference_prices
$table->foreignId('material_id')->constrained()->restrictOnDelete();
```

`tests/Feature/Admin/MasterDataListingUsageTest.php` ikut menguji FK `restrictOnDelete` di tabel `listings`, jadi test itu harus tetap lulus setelah stub diganti.

### Route

| Nama route | Method | URL kategori |
|---|---|---|
| `admin.categories.index` | GET | `/admin/kategori` |
| `admin.categories.create` | GET | `/admin/kategori/tambah` |
| `admin.categories.store` | POST | `/admin/kategori` |
| `admin.categories.edit` | GET | `/admin/kategori/{category}/ubah` |
| `admin.categories.update` | PUT | `/admin/kategori/{category}` |
| `admin.categories.destroy` | DELETE | `/admin/kategori/{category}` |
| `admin.categories.deactivate` | PATCH | `/admin/kategori/{category}/nonaktifkan` |
| `admin.categories.activate` | PATCH | `/admin/kategori/{category}/aktifkan` |

`admin.materials.*` punya nama aksi yang sama dengan URL `/admin/material/...` dan parameter `{material}`. Semuanya di grup admin (`['auth', 'active', 'role:ADMIN']`), file `routes/modules/master-data.php`.

### Factory dan seeder

```php
Category::factory()->create();                                  // aktif, berlaku untuk SEMUA tipe listing
Category::factory()->forTypes(ListingType::Upcycle)->create();  // hanya tipe yang disebut
Category::factory()->inactive()->create();
Material::factory()->inactive()->create();
```

`MasterDataSeeder` (dipanggil `DatabaseSeeder`) memakai `firstOrCreate` berdasarkan `slug`. Data yang sudah ada tidak disentuh, termasuk nama, status, dan tipe listing hasil ubahan admin. Tipe listing hanya dipasang saat kategori baru dibuat. Aman dijalankan berulang kali.

### Dialog konfirmasi `<x-confirm-dialog />`

Untuk aksi berisiko di modul lain, beri form atribut `data-confirm`, lalu pasang `<x-confirm-dialog />` **sekali di view halaman itu** (bukan di layout):

```blade
<form method="POST" action="{{ route('modul.hapus', $data) }}" data-submit-once
      data-confirm="Hapus “{{ $data->nama }}”? Tindakan ini tidak bisa dibatalkan."
      data-confirm-title="Hapus data?"
      data-confirm-label="Hapus"
      data-confirm-variant="danger">
    @csrf
    @method('DELETE')
    <button type="submit">Hapus</button>
</form>

<x-confirm-dialog />
```

| Atribut | Wajib | Isi |
|---|---|---|
| `data-confirm` | ya | Pesan di dialog |
| `data-confirm-title` | tidak | Judul (bawaan "Konfirmasi tindakan") |
| `data-confirm-label` | tidak | Teks tombol konfirmasi (bawaan "Lanjutkan") |
| `data-confirm-variant` | tidak | `danger` untuk tombol merah pada aksi yang tidak bisa dibatalkan |

- Fokus awal di tombol Batal. Batal, Esc, atau klik backdrop menutup dialog tanpa mengirim form, lalu fokus kembali ke tombol pemicu.
- Cocok dengan `data-submit-once`: tombol baru dinonaktifkan setelah dikonfirmasi.
- Tanpa JavaScript, tanpa `<x-confirm-dialog />` di halaman, atau di browser tanpa `showModal()`/`requestSubmit()` (Safari < 16), form langsung terkirim tanpa dialog. Karena itu aturan penting tetap dijaga di server.
- Untuk aksi baris data master, pakai `<x-master-data.row-actions>` dengan prop `entity` (teks dialog dari `lang/id/master-data.php`).
- Wadah tabel `overflow-x-auto` yang memuat `<x-master-data.row-actions>` wajib diberi kelas `relative`. Tanpa itu, span `sr-only` (`position: absolute`) di tombol aksi lolos dari wadah dan halaman bergeser horizontal di layar sempit.

### Tautan navbar

`$links` di `resources/views/components/layouts/app.blade.php` menerima dua key opsional:

```php
$links[] = ['label' => 'Hub', 'route' => 'admin.hubs.index', 'active' => 'admin.hubs.*', 'dusk' => 'nav-hubs'];
```

- `active`: pola `request()->routeIs()` untuk menandai tautan aktif (`aria-current="page"`). Bawaannya nilai `route`.
- `dusk`: atribut `dusk` pada tautan, untuk selector tes Dusk.

## Harga acuan material (PBI-05)

Admin menerbitkan harga acuan material dalam **rupiah per kg per provinsi**, lengkap dengan tanggal berlaku dan sumber harga. Harga acuan hanya **informatif**: tidak pernah mengubah harga yang ditetapkan penjual (`listings.price`), dan tidak ada kode PBI-05 yang menulis ke tabel `listings`.

### Tabel `reference_prices`

| Kolom | Isi |
|---|---|
| `id` | |
| `material_id` | FK `materials`, `restrictOnDelete` |
| `region_id` | FK `regions`, `restrictOnDelete`. Selalu **provinsi** (`regions.parent_id` null) |
| `price_per_kg` | rupiah bulat, 1 sampai 10.000.000 |
| `effective_date` | tanggal berlaku, disimpan `Y-m-d` |
| `source` | sumber harga, wajib, maks. 255 karakter |
| `published_by` | FK `users` (admin penerbit), `restrictOnDelete` |
| `created_at` | waktu terbit (UTC, ditampilkan dalam WIB). Tidak ada `updated_at` |

Index: `(material_id, region_id, effective_date)`.

Karena FK `restrict`, material, provinsi, dan akun admin yang sudah punya harga acuan **tidak bisa dihapus**. Material seperti itu dianggap "dipakai" (`$material->isInUse()`), jadi hanya bisa dinonaktifkan.

### Append-only

- Entri yang sudah terbit tidak bisa diubah atau dihapus. Tidak ada route, tombol, maupun method service untuk itu.
- `App\Models\ReferencePrice` melempar `ReferencePriceImmutableException` pada event `updating` dan `deleting`.
- Koreksi salah input: terbitkan **entri baru** (boleh dengan tanggal berlaku yang sama; entri dengan id lebih besar yang dipakai).
- **Keterbatasan:** update/delete massal lewat query builder (`ReferencePrice::where(...)->update()`, `DB::table('reference_prices')->update()/delete()`, `truncate`) tidak memicu event model, jadi tidak terjaga. Jangan pernah memakainya.

### Arti "harga terbaru"

Harga terbaru untuk pasangan material + provinsi adalah entri dengan `effective_date` <= **hari ini menurut WIB** (Asia/Jakarta), diurutkan `effective_date` terbaru lalu `id` terbesar.

- "Hari ini" hanya dihitung di `ReferencePriceService::today()`. `config/app.php` tetap UTC.
- Bacaan halaman admin dan publik (riwayat, daftar harga terbaru, tren, pilihan form) ada di `App\Services\ReferencePriceQuery`. `latestFor()` untuk modul lain tetap di `ReferencePriceService`.
- Entri bertanggal berlaku di masa depan ("Terjadwal") tersimpan dan tampil di riwayat admin, tetapi belum dianggap berlaku di halaman publik maupun di `latestFor()`.
- Daftar harga terbaru per pasangan memakai subquery berkorelasi (`ReferencePrice::latestPerPair($tanggal)`), bukan window function, supaya jalan di SQLite, MySQL 5.7/8, dan MariaDB.

### Route harga acuan

File `routes/modules/reference-prices.php`. Tidak ada route ubah atau hapus.

| Nama route | Method | URL | Akses |
|---|---|---|---|
| `reference-prices.index` | GET | `/harga-acuan` | publik (tamu, warga, admin) |
| `reference-prices.show` | GET | `/harga-acuan/{material:slug}/{region:code}` | publik |
| `admin.reference-prices.index` | GET | `/admin/harga-acuan` | admin |
| `admin.reference-prices.create` | GET | `/admin/harga-acuan/terbitkan` | admin |
| `admin.reference-prices.store` | POST | `/admin/harga-acuan` | admin |

- Route publik tanpa middleware tambahan, sama dengan route katalog (PBI-10). Route admin di grup `['auth', 'active', 'role:ADMIN']`.
- Tautan ke detail: `route('reference-prices.show', ['material' => $material, 'region' => $provinsi])` menghasilkan `/harga-acuan/{slug material}/{kode provinsi}`, misalnya `/harga-acuan/plastik-pet/32`.
- `reference-prices.show` memakai `->withoutScopedBindings()`. Tanpa itu, Laravel mencari region lewat `$material->regions()` (karena dua binding key kustom bersarang) dan halaman error.
- Navbar: tautan publik `dusk="nav-reference-prices"` (tamu, warga, admin) dan tautan admin `dusk="nav-admin-reference-prices"`. Karena teks "Kelola Harga Acuan" juga memuat "Harga Acuan", tes sebaiknya memakai atribut `dusk` dan `href`, bukan teks.

### Halaman publik: apa yang tampil

- Hanya entri yang **sudah berlaku** hari ini (WIB). Entri terjadwal tidak tampil di daftar, tabel riwayat, maupun grafik.
- Hanya **material aktif** dan region **provinsi**. Halaman detail merespons 404 bila material nonaktif, region bukan provinsi, atau pasangan itu belum punya harga yang berlaku (termasuk bila yang ada hanya entri terjadwal).
- **Nama penerbit tidak ditampilkan**, hanya harga, tanggal berlaku, dan sumber.
- Daftar (`ReferencePriceQuery::paginateLatest()`): satu baris per pasangan (harga terbaru), urut nama material lalu nama provinsi, filter `material` dan `provinsi` (nilai yang bukan pilihan di form diabaikan), 15 per halaman.
- Detail: kartu harga terbaru, grafik tren (`trendFor()`: satu titik per tanggal berlaku, yaitu entri dengan id terbesar di tanggal itu, maksimal 12 tanggal terakhir), dan tabel riwayat (`paginatePairHistory()`: semua entri yang sudah berlaku termasuk koreksi bertanggal sama, label Berlaku/Riwayat, 15 per halaman).
- Parameter `kembali` di URL detail membawa filter daftar untuk tautan "Kembali". Hanya `material`, `provinsi`, dan `page` berisi bilangan bulat positif yang dipakai, dan URL-nya dibangun ulang dari nama route.

### Membaca harga acuan dari modul lain (PBI-08 dan PBI-10)

Pakai **hanya** method ini:

```php
use App\Services\ReferencePriceService;

// ReferencePriceService::latestFor(Material $material, Region $region, ?CarbonInterface $on = null): ?ReferencePrice
$harga = app(ReferencePriceService::class)->latestFor($material, $region);

if ($harga === null) {
    // Tampilkan "Harga acuan belum tersedia".
}

$harga->price_per_kg;    // int, rupiah per kg
$harga->effective_date;  // CarbonImmutable, tengah malam WIB
$harga->source;          // string
```

- `$region` boleh kabupaten/kota (kalau nanti tabel `regions` berisi level itu). Service otomatis naik ke provinsi induknya lewat `parent_id`.
- `$on` (opsional) adalah titik waktu; tanggalnya diambil dalam WIB. Bawaannya sekarang.
- Material nonaktif **tidak** disaring. Modul pemanggil yang memutuskan perlu ditampilkan atau tidak.
- Satu panggilan = 1–2 query. Cocok untuk form atau halaman detail, bukan untuk dipanggil per baris di daftar panjang.

**Sumber region untuk listing** (`$listing->material` adalah relasi `belongsTo(Material::class)` yang perlu ditambahkan PBI-07/08; stub `Listing` saat ini belum punya):

```php
// Sekarang: listings belum punya region_id, jadi pakai wilayah penjual (users.region_id, bisa null).
$region = $listing->seller?->region;

// Bila PBI-07 menambah listings.region_id, pakai wilayah listing lebih dulu:
// $region = $listing->region ?? $listing->seller?->region;

$harga = ($listing->material && $region)
    ? app(ReferencePriceService::class)->latestFor($listing->material, $region)
    : null; // region atau material kosong: jangan panggil latestFor, tampilkan "belum tersedia"
```

### Larangan untuk modul lain

- **Jangan menulis** ke `reference_prices` (insert, update, delete) dari modul lain. Penerbitan hanya lewat halaman admin harga acuan.
- Jangan membuat FK dari tabel lain ke `reference_prices` tanpa diskusi dengan PIC PBI-05.
- Jangan menyalin harga acuan ke `listings.price`. Harga penjual tetap ditentukan penjual.

### Komponen dan helper yang boleh dipakai modul lain

```blade
@use('App\Support\IndonesianFormat')

{{ IndonesianFormat::rupiah(3500) }}         {{-- Rp 3.500 --}}
{{ IndonesianFormat::pricePerKg(3500) }}     {{-- Rp 3.500/kg --}}
{{ IndonesianFormat::date($tanggal) }}       {{-- 8 Nov 2026 (tanggal dipakai apa adanya) --}}
{{ IndonesianFormat::dateTimeWib($waktu) }}  {{-- 8 Nov 2026, 14.05 WIB (dipindah ke WIB dulu) --}}

<x-reference-price.status-badge :status="$harga->statusOn($hariIni)" />

<x-reference-price.trend-chart
    :prices="$tren"
    title="Grafik tren harga acuan Plastik PET di Provinsi Contoh"
    id="grafik-plastik"
/>
```

- `IndonesianFormat` (`app/Support`) untuk semua tampilan uang dan tanggal, supaya formatnya sama di semua halaman.
- `<x-reference-price.status-badge>`: label teks Berlaku/Terjadwal/Riwayat, tidak hanya warna. `statusOn()` butuh entri yang diambil dengan scope `withCurrentId($tanggal)` memakai tanggal yang sama.
- `<x-reference-price.trend-chart>`: grafik SVG dari server tanpa JS, `role="img"` dengan `<title>` dan `<desc>` (ringkasan harga awal dan akhir), tiap titik punya tooltip `<title>`. Ambil datanya dengan `ReferencePriceQuery::trendFor($material, $provinsi)`, jangan query sendiri. Butuh minimal satu data (kosong ditolak dengan `InvalidArgumentException`). Bila ada lebih dari satu grafik di satu halaman, beri `id` berbeda. Tetap sediakan tabel sebagai alternatif teks.
- Koordinat grafik dihitung `App\Support\TrendChart` (sumbu harga di `App\Support\PriceAxis`). Lebar grafik mengikuti wadah, maksimal 26rem (416px); viewBox 340×200 dengan teks 12, jadi teks ±10,4px di layar 360px dan ±14,7px di desktop.

### Factory untuk tes modul lain

```php
ReferencePrice::factory()->create();   // material aktif, provinsi baru, sudah berlaku, penerbit admin baru
ReferencePrice::factory()
    ->forMaterial($material)
    ->forRegion($provinsi)              // harus provinsi (parent_id null)
    ->effectiveOn('2026-11-01')         // atau ->scheduled(7) untuk harga terjadwal
    ->publishedBy($admin)
    ->create(['price_per_kg' => 3500]);
```

Model `Region` tidak punya factory; buat provinsi dengan `Region::create(['name' => 'Provinsi Contoh', 'code' => 'P1'])`.

### Seeder demo (hanya DB lokal)

`DatabaseSeeder` **tidak** mengisi harga acuan, karena harga acuan sungguhan harus punya sumber nyata. Untuk demo di laptop sendiri:

```powershell
php artisan config:show database.connections.mysql.host   # pastikan 127.0.0.1/localhost
php artisan db:seed --class=ReferencePriceDemoSeeder
```

- Butuh admin (`AdminSeeder`), material (`MasterDataSeeder`), dan provinsi (`WilayahIndonesiaSeeder`).
- Mengisi 6 bulan riwayat untuk beberapa material dan provinsi, ditambah satu harga terjadwal. Sumbernya "Data contoh untuk demo".
- **Jangan dijalankan di DB online bersama tim.** Seeder menolak jalan bila host DB bukan `127.0.0.1`/`localhost`. Karena entri harga acuan tidak bisa dihapus, data demo hanya bisa dibersihkan dengan `migrate:fresh` di DB lokal.
- Aman dijalankan ulang: seeder dilewati bila data demo sudah ada.

### Keterbatasan

- Update/delete massal lewat query builder melewati guard append-only (lihat bagian Append-only).
- Hanya level provinsi. `latestFor()` menaikkan kab/kota ke provinsi induknya, tetapi halaman publik hanya menerima kode provinsi.
- "Hari ini" memakai WIB untuk seluruh Indonesia. Di WITA dan WIT, harga baru mulai berlaku pukul 01.00 dan 02.00 waktu setempat.
- Grafik hanya menampilkan 12 tanggal berlaku terakhir. Riwayat lengkap ada di tabel.
- Tidak ada ubah atau hapus. Koreksi dilakukan dengan menerbitkan entri baru (boleh dengan tanggal berlaku yang sama; entri yang terbit paling akhir yang dipakai).
- Lebar label sumbu harga pada grafik diperkirakan dari jumlah karakter, bukan diukur dari font, jadi ruangnya sengaja dilebihkan.

## Kontrak status pesanan (`orders`) & item (`order_items`)

| Status | Yang boleh mengubah | Keterangan |
|---|---|---|
| `PENDING_PAYMENT` | Checkout (PBI-12) | Pesanan dibuat, stok direservasi |
| `EXPIRED` | Checkout (PBI-12) | Lewat 24 jam, stok dilepas |
| `CANCELLED` | Checkout (PBI-12) | Dibatalkan pembeli, stok dilepas |
| `PAID` | Pembayaran (PBI-13) | Notifikasi settlement terverifikasi |
| `PAYMENT_REVIEW` | Pembayaran (PBI-13) | Pembayaran datang setelah pesanan tidak bisa dibayar lagi |

- Hanya `PaymentStatusResolver` yang boleh menetapkan `PAID`.
- `PAID` bersifat final.
- Gunakan konstanta `Order::STATUS_*` di `App\Models\Order` sebagai satu-satunya acuan status pesanan.
- Kolom `orders` (dibuat PBI-13 di `2026_11_15_000000_create_orders_table.php`): `order_number`, `buyer_id`, `seller_id`, `total`, `status`, `expires_at`, `paid_at`.
- Perubahan kolom `orders` berikutnya (termasuk `checkout_key` bila diperlukan PBI-12) harus lewat migrasi baru dengan guard `Schema::hasColumn`.

### Kontrak `order_items` & panduan migrasi PBI-12

Tabel `order_items` sudah disiapkan lebih dulu oleh stub PBI-20 (`2026_11_17_000000_create_orders_table_stub.php`) dan **jangan dihapus** karena mungkin sudah tereksekusi di database anggota lain.

- Kolom wajib yang dipakai `OrderItem` dan `CircularActivityService` (PBI-20 / FR-022):
  - `order_id` (`foreignId` ke `orders`, `cascadeOnDelete`)
  - `listing_id` (`unsignedBigInteger`, **wajib `nullable`**; FK ke `listings` ditunda atau dijaga karena stub `listings` masih aktif dan factory/seeder memakai `null`)
  - `title_snapshot` (`string`)
  - `type_snapshot` (`string(20)`, nilai mengikuti `App\Enums\ListingType`: `PRELOVED`, `RECYCLABLE`, `UPCYCLE`)
  - `unit_price` (`unsignedBigInteger`)
  - `weight_per_unit_snapshot` (`decimal(10, 2)`, **wajib `nullable`**: berat tidak diketahui ≠ `0`)
  - `quantity` (`unsignedInteger`)
  - `subtotal` (`unsignedBigInteger`)
- Migrasi resmi PBI-12 **tidak boleh** memakai `Schema::create('order_items', ...)` langsung tanpa guard karena akan gagal `table already exists`. Gunakan pola idempoten berikut agar aman untuk DB yang sudah maupun belum menjalankan stub:

```php
if (! Schema::hasTable('order_items')) {
    Schema::create('order_items', function (Blueprint $table) {
        $table->id();
        $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
        $table->unsignedBigInteger('listing_id')->nullable()->index();
        $table->string('title_snapshot');
        $table->string('type_snapshot', 20)->index();
        $table->unsignedBigInteger('unit_price')->default(0);
        $table->decimal('weight_per_unit_snapshot', 10, 2)->nullable();
        $table->unsignedInteger('quantity')->default(1);
        $table->unsignedBigInteger('subtotal')->default(0);
        $table->timestamps();
    });
}

// Tambahan kolom/indeks khusus PBI-12 (jika ada) dijaga dengan Schema::hasColumn / Schema::hasIndex.
// Di down(), hanya drop kolom/indeks tambahan milik PBI-12 (jangan drop tabel order_items milik stub).
```

## Moderasi listing (PBI-06)

Admin menonaktifkan atau memulihkan visibilitas listing bermasalah dengan alasan wajib (FR-020). Setiap aksi tercatat di riwayat moderasi dan di `audit_logs` (FR-021).

### Kolom `listings.moderation_status`

| Nilai | Enum `App\Enums\ListingModerationStatus` | Arti |
|---|---|---|
| `VISIBLE` | `Visible` (default) | Admin tidak membatasi listing ini. Listing tampil di katalog bila syarat lain terpenuhi |
| `HIDDEN` | `Hidden` | Dinonaktifkan admin. Tidak tampil di katalog, detailnya 404, tidak bisa dimasukkan ke keranjang |

- Terpisah dari `review_status` (verifikasi hub) dan `publish_status` (publikasi penjual). Moderasi tidak pernah mengubah kedua kolom itu, dan kedua kolom itu tidak dipakai untuk moderasi.
- **Hanya `App\Services\ListingModerationService` yang boleh mengubah `moderation_status`.** Model `Listing` meng-cast kolom ini ke enum dan memberi default `VISIBLE` di model, sama dengan default kolom.
- Konstanta baru di `Listing`: `REVIEW_DRAFT` (`DRAFT`) dan `REVIEW_PENDING` (`PENDING_REVIEW`).

### Aturan tayang (purchasable)

`Listing::scopePurchasable()` dan `$listing->isPurchasable()` sekarang mensyaratkan: `moderation_status = VISIBLE`, `review_status = APPROVED`, `publish_status = ACTIVE`, `stock > 0`, penjual `ACTIVE`, dan hub `ACTIVE` (bila listing terhubung ke hub).

Katalog, detail katalog, keranjang, dan checkout memakai aturan ini, jadi listing `HIDDEN` otomatis hilang tanpa perubahan di modul itu. Untuk menampilkan **alasan** listing tidak tayang, pakai `$listing->visibilityBlockers()` (atau `ListingModerationService::visibilityBlockers($listing)`, yang mendelegasikan ke sana): daftar key lang `listing-moderation.blockers.*` dengan urutan sama seperti syarat di atas. Daftar itu kosong jika dan hanya jika `isPurchasable()` bernilai true.

### Service

```php
use App\Services\ListingModerationService;
use App\Support\ModerationContext;
use App\Support\RequestId;

$moderasi = app(ListingModerationService::class);
$konteks = new ModerationContext($admin, $alasan, RequestId::for($request)); // alasan di-trim

$moderasi->deactivate($listing, $konteks); // VISIBLE → HIDDEN
$moderasi->restore($listing, $konteks);    // HIDDEN → VISIBLE
$moderasi->visibilityBlockers($listing);   // list<string> key lang, sama dengan $listing->visibilityBlockers()
```

Bacaan halaman admin (daftar listing, riwayat moderasi, detail, jumlah pesanan, pilihan filter) ada di `App\Services\ListingModerationQuery`.

- Hanya `moderation_status` yang diubah. Tidak ada penulisan ke `orders`, `order_items`, `payments`, `payment_events`, atau `cart_items`, dan tidak ada yang dihapus. Pesanan lama tetap utuh, dan notifikasi pembayaran untuk pesanan yang sedang berjalan tetap diproses sampai lunas.
- Berjalan di `DB::transaction` dengan `lockForUpdate` pada baris listing.
- Ditolak dengan `ListingModerationException` (pesan dari lang) bila listing berstatus `DRAFT`, atau statusnya sudah sama dengan tujuan (misalnya form lama di tab lain). Melempar `AuthorizationException` bila user bukan admin.
- **Pemulihan tidak melewati verifikasi hub:** listing yang `review_status`-nya bukan `APPROVED` tetap tidak tayang setelah dipulihkan.

### Riwayat `listing_moderations` (append-only)

| Kolom | Isi |
|---|---|
| `listing_id` | FK `listings`, `restrictOnDelete` |
| `action` | `DEACTIVATE` atau `RESTORE` (`App\Enums\ListingModerationAction`) |
| `reason` | alasan admin, wajib, 10–500 karakter. Hanya untuk admin; tidak pernah tampil di halaman publik atau ke penjual |
| `admin_id` | FK `users`, `restrictOnDelete` |
| `request_id` | ID permintaan (`App\Support\RequestId`), maks. 64 karakter |
| `review_status_snapshot`, `publish_status_snapshot` | status listing saat aksi dilakukan, sebagai konteks |
| `created_at` | UTC, ditampilkan dalam WIB. Tidak ada `updated_at` |

Index: `(listing_id, created_at)` dan `(action, created_at)`. `$listing->moderations()` urut terbaru di atas.

- Model `ListingModeration` melempar `ListingModerationImmutableException` pada event `updating` dan `deleting`. Tidak ada route, method, atau tombol untuk mengubah atau menghapus riwayat.
- **Keterbatasan:** sama seperti harga acuan, update/delete massal lewat query builder (`ListingModeration::where(...)->update()`, `DB::table('listing_moderations')`) tidak memicu event model, jadi tidak terjaga. Jangan dipakai.
- Karena FK `restrict`, **listing yang punya riwayat moderasi tidak bisa dihapus**, begitu juga akun admin pelakunya.

### Audit (FR-021)

- Aksi yang berhasil menulis satu baris `listing_moderations` dan satu baris `audit_logs` di transaksi yang sama: `action` `LISTING_DEACTIVATED`/`LISTING_RESTORED`, `entity_type` `App\Models\Listing`, `entity_id`, `result` `SUCCESS`, `reason`, `ip_address`, `user_agent`, `created_at`.
- Aksi yang ditolak aturan bisnis menulis `audit_logs` dengan `result` `REJECTED` dan `reason` berisi alasan penolakan, tanpa baris riwayat. Error validasi form tidak dicatat.
- `audit_logs` (PBI-19) belum punya kolom request ID, jadi request ID hanya tersimpan di `listing_moderations`.
- `App\Support\RequestId::for($request)`: memakai header `X-Request-Id` bila cocok `[A-Za-z0-9._-]{8,64}`, selain itu membuat UUID baru. Nilainya sama sepanjang satu request.

### Route dan halaman admin

File `routes/modules/listing-moderation.php`, di grup `['auth', 'active', 'role:ADMIN']`. Tidak ada route ubah atau hapus riwayat.

| Nama route | Method | URL | Isi |
|---|---|---|---|
| `admin.listings.index` | GET | `/admin/listing` | Semua listing kecuali `DRAFT`, terbaru di atas, 15 per halaman. Cari judul atau ID (`cari`), filter `tipe`, `kategori`, `hub`, `provinsi` (termasuk kab/kota di bawahnya), `verifikasi`, dan `moderasi`. Kolom: listing, tipe, kategori, penjual, hub, wilayah, harga, status verifikasi, status moderasi, tampil di katalog, tautan Detail |
| `admin.listings.moderations` | GET | `/admin/listing/riwayat-moderasi` | Semua riwayat moderasi, terbaru di atas, 15 per halaman. Filter `aksi`, `cari` (judul atau ID listing), `dari` dan `sampai` (tanggal WIB). Alasan dipotong 100 karakter; versi lengkapnya ada di detail listing |
| `admin.listings.show` | GET | `/admin/listing/{listing}` | Informasi listing; status verifikasi, publikasi, dan moderasi; tampil di katalog beserta alasannya; jumlah pesanan; form Nonaktifkan atau Pulihkan; riwayat moderasi listing itu. Listing `DRAFT` dan id yang tidak ada merespons 404 |
| `admin.listings.deactivate` | PATCH | `/admin/listing/{listing}/nonaktifkan` | Field `reason` (10–500 karakter setelah di-trim). Bila berhasil, kembali ke detail dengan flash `status` |
| `admin.listings.restore` | PATCH | `/admin/listing/{listing}/pulihkan` | Sama. Bila listing belum tayang setelah dipulihkan, ada flash tambahan `visibility_note` berisi alasannya |

- **Akses:** hanya admin aktif. Warga dan pengelola hub mendapat 403, tamu diarahkan ke login, dan admin yang ditangguhkan dikeluarkan lalu diarahkan ke login (middleware `active`).
- Form aksi memakai dialog konfirmasi `<x-confirm-dialog />` (atribut `data-confirm*`; Nonaktifkan memakai varian `danger`) dan `data-submit-once`. Tanpa JavaScript, form tetap terkirim. Bila validasi gagal, halaman kembali ke detail: kolom alasan diberi `aria-invalid` dan mendapat fokus.
- Aksi yang ditolak aturan bisnis (misalnya sudah dinonaktifkan dari tab lain, atau listing `DRAFT`) tampil sebagai flash `error`, bukan halaman error.
- Filter yang tidak valid diabaikan. Nomor halaman di luar jangkauan dialihkan ke halaman terakhir.
- Navigasi: section "Moderasi" di sidebar admin (setelah "Konten & Referensi") berisi item `dusk="nav-admin-listings"`, yang aktif di semua route `admin.listings.*`. Dashboard admin punya kartu `dusk="listing-moderation-card"` dengan jumlah listing `HIDDEN`.

### Komponen dan helper yang boleh dipakai modul lain

```blade
@use('App\Support\ListingStatusLabel')

<x-listing-moderation.status-badge :status="$listing->moderation_status" />  {{-- Diizinkan tampil / Dinonaktifkan admin --}}

{{ ListingStatusLabel::review($listing->review_status) }}     {{-- Menunggu verifikasi hub, Disetujui hub, ... --}}
{{ ListingStatusLabel::publish($listing->publish_status) }}   {{-- Dipublikasikan / Tidak dipublikasikan --}}
{{ ListingStatusLabel::saleUnit($listing->sale_unit) }}       {{-- per barang / per lot --}}
```

```php
use App\Support\RequestId;

$requestId = RequestId::for($request); // header X-Request-Id yang valid, atau UUID baru; sama sepanjang satu request
```

- `<x-listing-moderation.status-badge>` menerima `ListingModerationStatus` atau null (ditampilkan "—"). Status ditulis sebagai teks, tidak hanya dibedakan lewat warna. Atribut tambahan seperti `class` dan `dusk` ikut digabung.
- `ListingStatusLabel`: nilai yang belum punya label (misalnya `PENDING` dari factory, atau status baru dari PBI lain) ditampilkan apa adanya, sedangkan null atau string kosong menjadi "—". Label diambil dari `lang/id/listing-moderation.php`.
- `RequestId` boleh dipakai modul lain yang perlu mencatat ID permintaan.
- Untuk alasan listing tidak tayang, pakai `ListingModerationService::visibilityBlockers()` (lihat Aturan tayang). Jangan menyusun ulang syaratnya.

### Kewajiban modul lain

- **PBI-03 (verifikasi hub):** jangan mengubah `moderation_status` saat approve atau reject. Listing `HIDDEN` tetap tidak tayang walaupun di-approve hub; hanya admin yang bisa memulihkannya. Label status moderasi di antrean verifikasi belum dibuat (di luar cakupan PBI-06).
- **PBI-07/08 (listing):** jangan drop atau buat ulang tabel `listings`, karena ada FK dari `listing_moderations` dan `listing_images`. Ubah kolom lewat migrasi baru. Jangan pernah mengisi `moderation_status` dari input penjual.
- **PBI-12 (checkout):** cek ulang `isPurchasable()` **di dalam lock** (`lockForUpdate` pada baris listing) saat checkout, supaya listing yang baru dinonaktifkan tidak bisa dipesan.
- **PBI-14/15 (riwayat pesanan dan rekonsiliasi):** tampilkan pesanan dari snapshot `order_items`, dan **jangan** memfilternya dengan `purchasable`. Pesanan atas listing `HIDDEN` tetap harus tampil dan diproses.
- **PBI-21 (dashboard):** jumlah listing aktif = `Listing::purchasable()->count()`. Jumlah listing yang sedang dinonaktifkan admin = `Listing::where('moderation_status', ListingModerationStatus::Hidden)->count()`.
- **Semua modul:** jangan menulis ke `listing_moderations` (insert, update, delete), dan jangan mengubah `moderation_status` di luar `ListingModerationService`.

### Factory untuk tes

```php
Listing::factory()->dinonaktifkanAdmin()->create();                            // HIDDEN, tanpa baris riwayat
ListingModeration::factory()->forListing($listing)->byAdmin($admin)->create(); // riwayat penonaktifan
ListingModeration::factory()->forListing($listing)->restore()->create();       // riwayat pemulihan
```

Factory riwayat tidak mengubah status listing. Untuk alur sungguhan pakai `ListingModerationService`.

### Keterbatasan

- `audit_logs` (PBI-19) belum punya kolom request ID dan belum dijaga append-only. Aksi yang ditolak (`REJECTED`) tidak punya request ID di mana pun, karena tidak menulis baris `listing_moderations`.
- Update/delete lewat query builder mentah melewati guard append-only `listing_moderations` (lihat bagian Riwayat).
- Penjual belum diberi notifikasi atau tampilan status moderasi listingnya.
- Integrasi dengan alur revisi dan verifikasi hub (PBI-03) baru diuji lewat fixture `review_status`. Perlu dicek ulang setelah PBI-03 merge.
- Kolom dan filter wilayah di halaman admin memakai `listings.region_id` saja, tanpa fallback ke wilayah penjual.
- Tombol Nonaktifkan di form belum memakai varian danger, karena `<x-button>` belum punya varian itu. Tombol konfirmasi di dialog sudah memakai varian danger.
- Escape LIKE di `ListingModerationQuery::whereContains()` disalin dari `HandlesMasterData::searchName()` (PBI-04), jadi kodenya terduplikasi.
- Tidak ada moderasi massal dan tidak ada hapus permanen. Listing yang punya riwayat moderasi tidak bisa dihapus (FK `restrict`).

### Tes

- Feature: `tests/Feature/ListingModeration/` (integritas riwayat, aturan tayang, service, pembayaran yang sedang berjalan), `tests/Feature/Admin/ListingModeration*Test.php` (akses, daftar, detail, aksi, riwayat, navigasi), `tests/Feature/View/ListingModerationViewTest.php` (komponen bersama), dan `tests/Unit/Support/RequestIdTest.php`.
- Dusk: `tests/Browser/ListingModerationTest.php`. Isinya: alur nonaktifkan dan pulihkan beserta efeknya di katalog dan riwayat global, catatan belum tayang, batal di dialog, validasi alasan, tampilan 360px, menu seluler admin, dan filter yang tidak terpotong di layar desktop (1024, 1280, dan 1440px).

## Pengelolaan Status Akun Pengguna (PBI-19)

Admin aktif dapat menangguhkan (`SUSPENDED`) dan mengaktifkan kembali (`ACTIVE`) akun pengguna dengan alasan wajib 5–500 karakter (FR-004). Seluruh aksi berhasil dicatat atomik di `audit_logs` (FR-021), dan penangguhan langsung mencabut seluruh sesi aktif pengguna (`User::revokeAllSessions()`).

- File route: `routes/modules/users.php`, grup `['auth', 'active', 'role:ADMIN']`, prefix `admin`, nama `admin.`.
  - `GET /admin/users` (`admin.users.index`)
  - `POST /admin/users/{user}/suspend` (`admin.users.suspend`)
  - `POST /admin/users/{user}/activate` (`admin.users.activate`)
- Guard bisnis: admin tidak dapat menangguhkan dirinya sendiri dan admin aktif terakhir tidak dapat ditangguhkan. Pengecekan status dan jumlah admin aktif dilakukan di dalam `DB::transaction()` dengan `lockForUpdate()` untuk mencegah race condition.
- Tes: `tests/Feature/Admin/UserManagementTest.php`, `tests/Browser/AdminUserManagementTest.php`.

## Catatan Aktivitas Sirkular Pribadi (PBI-20)

Warga aktif melihat ringkasan, grafik 6 bulan terakhir (WIB), dan riwayat item dari pesanan berstatus `Order::STATUS_PAID` miliknya sendiri (sebagai pembeli dan/atau penjual) tanpa akses ke data warga lain (FR-022).

- File route: `routes/modules/circular-activity.php`, grup `['auth', 'active']`.
  - `GET /aktivitas-sirkular` (`circular-activity.index`)
- Filter query: `periode` (`all`, `this_month`, `last_3_months`, `this_year`) dan `peran` (`all`, `seller`, `buyer`). Nilai tidak valid atau array kembali ke `all`.
- Berat `null` tidak dianggap `0 kg`; daftar riwayat memakai snapshot `order_items`, bukan data listing live.
- Tes: `tests/Feature/CircularActivity/*`, `tests/Browser/CircularActivityBrowserTest.php`.

## Dashboard Monitoring Admin & Ekspor CSV (PBI-21)

Admin memantau ringkasan operasional platform dan mengekspor laporan agregat dalam format CSV sesuai kebutuhan **FR-022**.

### Route dan akses

File `routes/web.php` (untuk `/admin`) dan `routes/modules/monitoring.php` (untuk ekspor CSV), seluruhnya di grup `['auth', 'active', 'role:ADMIN']`.

| Nama route | Method | URL | Isi |
|---|---|---|---|
| `admin.dashboard` | GET | `/admin` | Dashboard Monitoring Admin: filter `periode` (`all`, `this_month`, `last_3_months`, `this_year`), `region_id`, dan `hub_id`; KPI listing aktif, pengguna aktif, transaksi lunas, nilai transaksi, dan estimasi berat; grafik batang 6 bulan terakhir (WIB); agregat per tipe listing (`PRELOVED`, `RECYCLABLE`, `UPCYCLE`); tabel agregat per wilayah & hub; serta ikhtisar data master & pintasan modul |
| `admin.monitoring.export` | GET | `/admin/monitoring/ekspor-csv` | Mengunduh laporan agregat CSV (`text/csv; charset=UTF-8`) yang mengikuti filter aktif (`periode`, `region_id`, `hub_id`) |

### Aturan perhitungan & keamanan (`App\Services\AdminMonitoringService`)

- **Hanya pesanan lunas (`Order::STATUS_PAID`)** yang dihitung; status `PENDING_PAYMENT`, `PAYMENT_REVIEW`, `CANCELLED`, dan `EXPIRED` diabaikan.
- **Anti hitung ganda:** jumlah pesanan lunas dihitung di level pesanan unik (`COUNT(*)` atau `COUNT(DISTINCT order_items.order_id)`).
- **Listing aktif & pengguna aktif:** memakai `Listing::purchasable()` (otomatis mengecualikan listing `HIDDEN` hasil moderasi PBI-06) dan `User::where('status', UserStatus::Active)`.
- **Berat tidak diketahui ≠ 0 kg:** item dengan `weight_per_unit_snapshot` bernilai `null` tidak dianggap `0 kg`; bila suatu kelompok tidak memiliki item dengan data berat, nilainya `null` (`Belum terdata` / `Tidak diketahui`).
- **Resolusi wilayah transaksi:** prioritas `COALESCE(listings.region_id, hubs.region_id, sellers.region_id)`. Filter `region_id` mencakup wilayah itu sendiri beserta seluruh wilayah anak (`regions.parent_id`), konsisten dengan PBI-05 dan PBI-06.
- **Mitigasi CSV Formula Injection & Privasi Data (PII):** seluruh sel CSV melewati `AdminMonitoringService::sanitizeCsvRow()` yang memberi prefix apostrof (`'`) bila diawali `=`, `+`, `-`, `@`, `\t`, `\r`, `\n` (termasuk setelah spasi Unicode, karakter kontrol, atau UTF-8 BOM), dan laporan CSV hanya berisi data agregat tanpa nama/email/data pribadi pengguna.

### Tes

- Unit: `tests/Unit/Services/AdminMonitoringCsvSanitizerTest.php`.
- Feature: `tests/Feature/Admin/AdminMonitoringServiceTest.php`, `tests/Feature/Admin/AdminMonitoringDashboardTest.php`, `tests/Feature/Admin/AdminMonitoringCsvExportTest.php`, `tests/Feature/Admin/AdminDashboardTest.php`, `tests/Feature/Admin/AdminMonitoringSystemIntegrationTest.php`.
- Dusk: `tests/Browser/AdminMonitoringBrowserTest.php`.

