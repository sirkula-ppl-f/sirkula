@php
    use App\Enums\ListingType;

    $listing ??= null;

    // Tipe terpilih: saat ubah dikunci ke tipe listing, saat buat ikut old() atau default PRELOVED.
    $tipeAktif = $listing?->listing_type ?? old('tipe', ListingType::Preloved->value);
    $pilihanTipe = $listing
        ? array_filter($types, fn (ListingType $t) => $t->value === $listing->listing_type)
        : $types;
    $daurUlang = $tipeAktif === ListingType::Recyclable->value;

    // Warna chip per tipe (kelas ditulis utuh supaya terbaca oleh Tailwind).
    $warnaChip = [
        ListingType::Preloved->value => 'bg-blue-100 text-blue-700 peer-checked:bg-blue-300 peer-checked:text-blue-900',
        ListingType::Recyclable->value => 'bg-emerald-100 text-emerald-700 peer-checked:bg-emerald-300 peer-checked:text-emerald-900',
    ];

    // Kelas input disamakan untuk semua field; border merah bila field error.
    $kelas = fn (string $field) => 'w-full rounded-lg shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600 px-3 py-2.5 placeholder:text-gray-400 disabled:bg-gray-50 disabled:text-gray-500 '
        .($errors->has($field) ? 'border-red-500' : 'border-gray-300');
    $kelasLabel = 'block text-xs font-bold text-gray-800 mb-1.5';

    $beratLama = old('berat_per_lot', $listing?->weight_per_lot_kg !== null ? rtrim(rtrim((string) $listing->weight_per_lot_kg, '0'), '.') : null);
@endphp

<x-layouts.app>
    <a href="{{ route('listings.index') }}" class="mb-3 inline-flex items-center text-sm font-medium text-brand-700 hover:underline">
        &larr; Kembali ke Listing Saya
    </a>

    <h1 class="text-3xl font-bold text-gray-900">{{ $listing ? 'Ubah Listing' : 'Buat Listing Baru' }}</h1>
    <p class="mt-1 mb-6 text-sm text-gray-500">Pilih jenis listing dan lengkapi informasi produk. Listing akan ditinjau oleh pengelola Hub sebelum tayang.</p>

    @if(session('success'))
        <div class="mb-6 rounded-lg border border-green-200 bg-green-50 p-4 text-green-700">
            {{ session('success') }}
        </div>
    @endif

    <form action="{{ $listing ? route('listings.update', $listing) : route('listings.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
        @csrf
        @if ($listing)
            @method('PUT')
        @endif

        <!-- JENIS LISTING -->
        <fieldset class="rounded-xl border border-gray-200 bg-white p-5">
            <legend class="sr-only">Jenis listing</legend>
            <h2 class="text-sm font-bold text-gray-900" aria-hidden="true">Jenis listing</h2>

            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($pilihanTipe as $tipe)
                    <label class="cursor-pointer" dusk="tipe-{{ $tipe->value }}">
                        <input type="radio" name="tipe" value="{{ $tipe->value }}" class="peer sr-only" data-tipe-radio @checked($tipeAktif === $tipe->value)>
                        <span class="inline-block rounded-full px-3 py-1 text-[11px] font-bold uppercase tracking-wide transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-brand-600 peer-focus-visible:ring-offset-2 {{ $warnaChip[$tipe->value] ?? '' }}">
                            {{ $tipe->label() }}
                        </span>
                    </label>
                @endforeach
            </div>

            <p class="mt-3 text-xs text-gray-500">
                Satuan jual: Barang bekas dan produk upcycle per item. Material daur ulang per lot dengan berat tetap.
                @if ($listing) Jenis listing tidak bisa diganti setelah dibuat. @endif
            </p>
            @error('tipe') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
        </fieldset>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)] lg:items-start">

            <!-- KARTU KIRI: INFORMASI LISTING -->
            <section class="rounded-xl border border-gray-200 bg-white p-6">
                <h2 class="mb-4 text-lg font-bold text-gray-900">Informasi listing</h2>

                <div class="space-y-4">
                    <!-- Judul -->
                    <div>
                        <label for="judul" class="{{ $kelasLabel }}">Judul listing</label>
                        <input type="text" name="judul" id="judul" value="{{ old('judul', $listing?->title) }}"
                               placeholder="{{ $daurUlang ? 'Contoh: Plastik PET bening • Lot 5 kg' : 'Contoh: Sepeda lipat bekas' }}"
                               data-placeholder-preloved="Contoh: Sepeda lipat bekas" data-placeholder-recyclable="Contoh: Plastik PET bening • Lot 5 kg"
                               class="{{ $kelas('judul') }}">
                        @error('judul') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>

                    <!-- Kategori (opsi difilter JavaScript sesuai tipe) -->
                    <div>
                        <label for="kategori_id" class="{{ $kelasLabel }}">Kategori</label>
                        <select name="kategori_id" id="kategori_id" class="{{ $kelas('kategori_id') }}">
                            <option value="">Pilih kategori</option>
                            @foreach($categories as $kategori)
                                @if (in_array($tipeAktif, $kategori['types'], true))
                                    <option value="{{ $kategori['id'] }}" @selected(old('kategori_id', $listing?->category_id) == $kategori['id'])>{{ $kategori['name'] }}</option>
                                @endif
                            @endforeach
                        </select>
                        @error('kategori_id') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>

                    <!-- Khusus Material Daur Ulang: Jenis material & Berat per lot -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2" data-khusus="RECYCLABLE" @if (! $daurUlang) hidden @endif>
                        <div>
                            <label for="material_id" class="{{ $kelasLabel }}">Jenis material</label>
                            <select name="material_id" id="material_id" class="{{ $kelas('material_id') }}" @disabled(! $daurUlang)>
                                <option value="">Pilih jenis material</option>
                                @foreach ($materials as $material)
                                    <option value="{{ $material->id }}" @selected(old('material_id', $listing?->material_id) == $material->id)>{{ $material->name }}</option>
                                @endforeach
                            </select>
                            @error('material_id') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label for="berat_per_lot" class="{{ $kelasLabel }}">Berat per lot (kg)</label>
                            <input type="number" name="berat_per_lot" id="berat_per_lot" value="{{ $beratLama }}" min="0.01" step="0.01" inputmode="decimal" placeholder="Contoh: 25"
                                   aria-describedby="berat_per_lot-hint" class="{{ $kelas('berat_per_lot') }}" @disabled(! $daurUlang)>
                            <p id="berat_per_lot-hint" class="mt-1 text-xs text-gray-500">Wajib untuk tipe Material Daur Ulang</p>
                            @error('berat_per_lot') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </div>
                    </div>

<<<<<<< HEAD
                    <!-- Kondisi -->
                    <div>
                        <label for="kondisi" class="{{ $kelasLabel }}">Kondisi</label>
                        <select name="kondisi" id="kondisi" class="{{ $kelas('kondisi') }}">
                            <option value="">Pilih kondisi</option>
                            @foreach ($conditions as $condition)
                                <option value="{{ $condition->value }}" @selected(old('kondisi', $listing?->item_condition?->value ?? $listing?->item_condition) === $condition->value)>{{ $condition->value }}</option>
                            @endforeach
                        </select>
                        @error('kondisi') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>

                    <!-- Harga & Stok -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="harga_tampil" class="{{ $kelasLabel }}" data-label-harga>{{ $daurUlang ? 'Harga per lot (Rp)' : 'Harga jual (Rp)' }}</label>
                            <input type="text" inputmode="numeric" id="harga_tampil" autocomplete="off"
                                   placeholder="{{ $daurUlang ? 'Contoh: 112.500' : 'Contoh: 850.000' }}" data-placeholder-preloved="Contoh: 850.000" data-placeholder-recyclable="Contoh: 112.500"
=======
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <!-- Harga -->
                        <div>
                            <label for="harga_tampil" class="{{ $kelasLabel }}" data-label-harga>{{ $daurUlang ? 'Harga per lot (Rp)' : 'Harga (Rp)' }}</label>
                            <input type="text" inputmode="numeric" id="harga_tampil" autocomplete="off"
                                   placeholder="{{ $daurUlang ? '112.500' : '850.000' }}"
                                   data-placeholder-preloved="850.000" data-placeholder-recyclable="112.500"
>>>>>>> develop
                                   value="{{ old('harga', $listing?->price) !== null ? number_format((int) old('harga', $listing?->price), 0, ',', '.') : '' }}"
                                   class="{{ $kelas('harga') }}">
                            <input type="hidden" name="harga" id="harga" value="{{ old('harga', $listing?->price) }}">
                            @error('harga') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </div>

                        <div>
<<<<<<< HEAD
                            <label for="stok" class="{{ $kelasLabel }}" data-label-stok>{{ $daurUlang ? 'Stok (lot)' : 'Stok (item)' }}</label>
=======
                            <label for="stok" class="{{ $kelasLabel }}" data-label-stok>{{ $daurUlang ? 'Stok (lot)' : 'Stok' }}</label>
>>>>>>> develop
                            <input type="number" name="stok" id="stok" value="{{ old('stok', $listing?->stock ?? 1) }}" min="1" step="1"
                                   class="{{ $kelas('stok') }}">
                            @error('stok') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </div>

<<<<<<< HEAD
                    <!-- Wilayah -->
                    <div>
                        <label for="wilayah_id" class="{{ $kelasLabel }}">Wilayah</label>
                        <select name="wilayah_id" id="wilayah_id" class="{{ $kelas('wilayah_id') }}">
                            <option value="">Pilih provinsi dan kota/kabupaten</option>
                            @foreach($regions as $region)
                                <option value="{{ $region->id }}" @selected(old('wilayah_id', $listing?->region_id) == $region->id)>{{ $region->name }}</option>
                            @endforeach
                        </select>
                        @error('wilayah_id') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>

                    <!-- Hub komunitas (opsi diisi JavaScript sesuai wilayah) -->
                    <div>
                        <label for="hub_id" class="{{ $kelasLabel }}">Hub komunitas</label>
                        <select name="hub_id" id="hub_id" class="{{ $kelas('hub_id') }}">
                            <option value="">Pilih Hub dengan keanggotaan aktif</option>
                        </select>
                        @error('hub_id') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
=======
                        <!-- Kondisi -->
                        <div>
                            <label for="kondisi" class="{{ $kelasLabel }}">Kondisi</label>
                            <select name="kondisi" id="kondisi" class="{{ $kelas('kondisi') }}">
                                <option value="">Pilih kondisi</option>
                                @foreach ($conditions as $condition)
                                    <option value="{{ $condition->value }}" @selected(old('kondisi', $listing?->item_condition?->value ?? $listing?->item_condition) === $condition->value)>
                                        {{ $condition->value }}
                                    </option>
                                @endforeach
                            </select>
                            @error('kondisi') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <!-- Wilayah -->
                        <div>
                            <label for="wilayah_id" class="{{ $kelasLabel }}">Wilayah</label>
                            <select name="wilayah_id" id="wilayah_id" class="{{ $kelas('wilayah_id') }}">
                                <option value="">Pilih wilayah</option>
                                @foreach ($regions as $region)
                                    <option value="{{ $region->id }}" @selected(old('wilayah_id', $listing?->region_id) == $region->id)>{{ $region->name }}</option>
                                @endforeach
                            </select>
                            @error('wilayah_id') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </div>

                        <!-- Hub -->
                        <div>
                            <label for="hub_id" class="{{ $kelasLabel }}">Hub</label>
                            <select name="hub_id" id="hub_id" class="{{ $kelas('hub_id') }}">
                                <option value="">Pilih wilayah dulu</option>
                            </select>
                            @error('hub_id') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        </div>
>>>>>>> develop
                    </div>

                    <!-- Deskripsi -->
                    <div>
                        <label for="deskripsi" class="{{ $kelasLabel }}">Deskripsi</label>
                        <textarea name="deskripsi" id="deskripsi" rows="3"
<<<<<<< HEAD
                                  placeholder="Jelaskan kondisi, detail, dan informasi penting..."
=======
                                  placeholder="{{ $daurUlang ? 'Botol PET bersih, tutup dan label sudah dilepas...' : 'Sepeda lipat 16 inci, rem dan rantai normal...' }}"
                                  data-placeholder-preloved="Sepeda lipat 16 inci, rem dan rantai normal..."
                                  data-placeholder-recyclable="Botol PET bersih, tutup dan label sudah dilepas..."
>>>>>>> develop
                                  class="{{ $kelas('deskripsi') }}">{{ old('deskripsi', $listing?->description) }}</textarea>
                        @error('deskripsi') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>

<<<<<<< HEAD
                    <!-- Foto produk -->
                    <div>
                        <span class="{{ $kelasLabel }}" id="foto-label">Foto produk (1–5 foto, JPEG/PNG, maksimal 2 MB per foto)</span>
=======
                    <!-- Foto -->
                    <div>
                        <label class="{{ $kelasLabel }}">Foto (<span id="foto-count">0</span> dari 5)</label>
>>>>>>> develop

                        @if ($listing && $listing->images->isNotEmpty())
                            <div class="mb-3 flex flex-wrap gap-3">
                                @foreach ($listing->images as $img)
                                    <div class="h-20 w-20 overflow-hidden rounded-lg border border-gray-200">
                                        <img src="{{ Storage::url($img->path_foto) }}" alt="" class="h-full w-full object-cover">
                                    </div>
                                @endforeach
                            </div>
                            <p class="mb-2 text-xs text-gray-500">Unggah foto baru jika ingin mengganti seluruh foto lama.</p>
                        @endif

<<<<<<< HEAD
                        <div id="foto-preview-container" aria-labelledby="foto-label"
                             class="flex min-h-24 flex-wrap items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                            <button type="button" id="btn-add-foto" class="flex h-20 w-20 items-center justify-center rounded-lg border-2 border-dashed border-emerald-400 bg-white text-sm font-medium text-emerald-700 transition-colors hover:bg-emerald-50">
                                + Foto
                            </button>
                        </div>

                        <input type="file" id="fotos" name="fotos[]" multiple accept="image/jpeg,image/png" class="hidden">

                        <p class="mt-2 text-xs text-gray-500">
                            Foto akan diproses ulang dan metadata lokasi dihapus. <span id="foto-count">0</span> dari 5 foto dipilih.
                        </p>

=======
                        <div class="flex flex-wrap gap-3" id="foto-preview-container">
                            <button type="button" id="btn-add-foto" class="flex h-24 w-24 items-center justify-center rounded-lg border-2 border-dashed border-gray-300 text-sm font-medium text-gray-500 transition-colors hover:bg-gray-50">
                                + Foto
                            </button>
                        </div>
                        <p class="mt-2 text-xs text-gray-500">JPEG/PNG, maks 2 MB per foto. Metadata lokasi dihapus otomatis.</p>

                        <input type="file" id="fotos" name="fotos[]" multiple accept="image/jpeg,image/png" class="hidden">
>>>>>>> develop
                        @error('fotos') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                        @error('fotos.*') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>
                </div>

<<<<<<< HEAD
                    <!-- Tombol -->
                    <div class="flex flex-wrap gap-3 pt-1">
                        <button type="submit" name="action" value="draft" class="rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-xs font-bold text-brand-700 shadow-sm transition hover:bg-gray-50">
                            Simpan sebagai Draf
                        </button>
                        <button type="submit" name="action" value="submit" class="rounded-lg bg-brand-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-brand-700">
                            Ajukan Verifikasi
                        </button>
                    </div>
=======
                <!-- Tombol Aksi -->
                <div class="mt-6 flex flex-row-reverse justify-end gap-3 border-t border-gray-100 pt-5">
                    <button type="submit" name="action" value="submit" class="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                        Ajukan ke Hub
                    </button>
                    <button type="submit" name="action" value="draft" class="rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-800 shadow-sm transition hover:bg-gray-50">
                        Simpan sebagai Draf
                    </button>
>>>>>>> develop
                </div>
            </section>

            <!-- KARTU KANAN: PANDUAN -->
<<<<<<< HEAD
            <aside class="rounded-xl border border-gray-200 bg-white p-6">
                <h2 class="text-lg font-bold text-gray-900">Panduan membuat listing</h2>
                <span class="mt-3 inline-block rounded-full bg-brand-100 px-3 py-1 text-[10px] font-bold uppercase tracking-wide text-brand-700">Wajib diverifikasi</span>

                <ol class="mt-3 space-y-2 text-xs text-gray-600">
                    <li>1. Gunakan judul yang jelas dan spesifik.</li>
                    <li>2. Cantumkan kondisi dan jumlah stok yang benar.</li>
                    <li>3. Unggah foto asli yang memperlihatkan produk.</li>
                    <li>4. Pastikan Hub yang dipilih merupakan keanggotaan aktif.</li>
                </ol>

                <div class="mt-3"><x-guide-tip placement="listing_form" /></div>

                <hr class="my-4 border-gray-200">

                <h3 class="text-sm font-bold text-gray-900">Harga acuan material</h3>
                <p class="mt-1 text-xs text-gray-500">Harga acuan hanya sebagai pembanding. Harga jual tetap ditentukan oleh penjual.</p>
                <a href="{{ route('reference-prices.index') }}" class="mt-3 inline-block rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-bold text-brand-700 shadow-sm hover:bg-gray-50">Lihat Harga Acuan</a>
=======
            <aside class="space-y-4">
                <div class="rounded-xl border border-brand-100 bg-brand-50 p-5" data-panduan="PRELOVED" @if ($daurUlang) hidden @endif>
                    <h2 class="font-bold text-brand-700">Panduan: Barang Bekas</h2>
                    <p class="mt-1 text-sm text-gray-700">Jual per item. Cantumkan kondisi apa adanya. Listing akan ditinjau pengelola hub sebelum tayang.</p>
                </div>
                <div class="rounded-xl border border-brand-100 bg-brand-50 p-5" data-panduan="RECYCLABLE" @if (! $daurUlang) hidden @endif>
                    <h2 class="font-bold text-brand-700">Panduan: Material Daur Ulang</h2>
                    <p class="mt-1 text-sm text-gray-700">Jual per lot dan cantumkan berat. Harga acuan hanya referensi, kamu bebas menentukan harga. Listing akan ditinjau pengelola hub sebelum tayang.</p>
                </div>

                <div class="rounded-xl border border-gray-200 bg-white p-6">
                    <h2 class="text-lg font-bold text-gray-900">Panduan membuat listing</h2>
                    <ol class="mt-3 list-decimal space-y-2 pl-4 text-sm text-gray-600">
                        <li>Gunakan judul yang jelas dan spesifik.</li>
                        <li>Cantumkan kondisi dan jumlah stok yang benar.</li>
                        <li>Unggah foto asli yang memperlihatkan produk.</li>
                        <li>Pilih Hub aktif di wilayahmu.</li>
                    </ol>
                    <hr class="my-4 border-gray-200">
                    <h3 class="font-bold text-gray-900">Harga acuan material</h3>
                    <p class="mt-2 text-sm text-gray-600">Hanya sebagai pembanding. Harga jual tetap ditentukan penjual.</p>
                    <a href="{{ route('reference-prices.index') }}" class="mt-3 inline-block rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-brand-700 hover:bg-gray-50">
                        Lihat Harga Acuan
                    </a>
                </div>
>>>>>>> develop
            </aside>
        </div>
    </form>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
<<<<<<< HEAD

=======
>>>>>>> develop
            // 1. UPLOAD FOTO (akumulatif, maks 5)
            const MAX_FOTO = 5;
            const MAX_SIZE = 2 * 1024 * 1024;
            const fileInput = document.getElementById('fotos');
            const container = document.getElementById('foto-preview-container');
            const btnAdd = document.getElementById('btn-add-foto');
            const countText = document.getElementById('foto-count');
            let selected = [];

            function syncInput() {
                const dt = new DataTransfer();
                selected.forEach(f => dt.items.add(f));
                fileInput.files = dt.files;
            }

            function renderFotos() {
                container.querySelectorAll('.foto-box').forEach(b => b.remove());

                selected.forEach((file, i) => {
                    const box = document.createElement('div');
<<<<<<< HEAD
                    box.className = 'foto-box relative h-20 w-20 overflow-hidden rounded-lg border border-gray-200 bg-white';
=======
                    box.className = 'foto-box relative h-24 w-24 overflow-hidden rounded-lg border border-gray-200';
>>>>>>> develop

                    const img = document.createElement('img');
                    img.src = URL.createObjectURL(file);
                    img.className = 'h-full w-full object-cover';

                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.textContent = '×';
                    rm.setAttribute('aria-label', 'Hapus foto');
<<<<<<< HEAD
                    rm.className = 'absolute right-1 top-1 h-5 w-5 rounded-full bg-black/60 text-center text-xs leading-5 text-white';
=======
                    rm.className = 'absolute top-1 right-1 h-5 w-5 rounded-full bg-black/60 text-center text-xs leading-5 text-white';
>>>>>>> develop
                    rm.addEventListener('click', () => {
                        selected.splice(i, 1);
                        syncInput();
                        renderFotos();
                    });

                    box.append(img, rm);
                    container.insertBefore(box, btnAdd);
                });

                countText.textContent = selected.length;
                btnAdd.style.display = selected.length >= MAX_FOTO ? 'none' : 'flex';
            }

            btnAdd.addEventListener('click', () => fileInput.click());

            fileInput.addEventListener('change', () => {
                const errors = [];

                Array.from(fileInput.files).forEach(file => {
                    if (selected.length >= MAX_FOTO) return;
                    if (!['image/jpeg', 'image/png'].includes(file.type)) {
                        errors.push(file.name + ': format harus JPEG/PNG');
                        return;
                    }
                    if (file.size > MAX_SIZE) {
                        errors.push(file.name + ': ukuran lebih dari 2 MB');
                        return;
                    }
                    const duplikat = selected.some(f => f.name === file.name && f.size === file.size);
                    if (!duplikat) selected.push(file);
                });

                syncInput();
                renderFotos();

                if (errors.length) alert(errors.join('\n'));
            });

            // 2. FILTER HUB BERDASARKAN WILAYAH
            const allHubs = @json($hubs);
            const oldHubId = @json((string) old('hub_id', $listing?->hub_id ?? ''));

            const wilayahSelect = document.getElementById('wilayah_id');
            const hubSelect = document.getElementById('hub_id');
            const PLACEHOLDER_HUB = 'Pilih Hub dengan keanggotaan aktif';

            function renderHubs() {
                const regionId = wilayahSelect.value;
                const dipilih = hubSelect.value || oldHubId;
                hubSelect.innerHTML = '';

                if (!regionId) {
<<<<<<< HEAD
                    hubSelect.add(new Option(PLACEHOLDER_HUB, ''));
=======
                    hubSelect.add(new Option('Pilih wilayah dulu', ''));
>>>>>>> develop
                    hubSelect.disabled = true;
                    return;
                }

                const filtered = allHubs.filter(h => String(h.region_id) === regionId);

                if (filtered.length === 0) {
                    hubSelect.add(new Option('Belum ada hub di wilayah ini', ''));
                    hubSelect.disabled = true;
                    return;
                }

                hubSelect.disabled = false;
                hubSelect.add(new Option(PLACEHOLDER_HUB, ''));
                filtered.forEach(h => {
                    hubSelect.add(new Option(h.name, h.id, false, String(h.id) === dipilih));
                });
            }

            wilayahSelect.addEventListener('change', renderHubs);
            renderHubs();

            // 3. FORMAT HARGA
            const hargaTampil = document.getElementById('harga_tampil');
            const hargaAsli = document.getElementById('harga');

            if (hargaTampil && hargaAsli) {
                hargaTampil.addEventListener('input', () => {
                    const angka = hargaTampil.value.replace(/\D/g, '');
                    hargaAsli.value = angka;
                    hargaTampil.value = angka ? Number(angka).toLocaleString('id-ID') : '';
                });
            }

            // 4. GANTI TIPE LISTING (Barang Bekas / Material Daur Ulang)
            const allKategori = @json($categories);
            const kategoriSelect = document.getElementById('kategori_id');
            const radios = document.querySelectorAll('[data-tipe-radio]');
            const labelHarga = document.querySelector('[data-label-harga]');
            const labelStok = document.querySelector('[data-label-stok]');

            function renderKategori(tipe) {
                const dipilih = kategoriSelect.value;
                kategoriSelect.innerHTML = '';
                kategoriSelect.add(new Option('Pilih kategori', ''));
                allKategori
                    .filter(k => k.types.includes(tipe))
                    .forEach(k => kategoriSelect.add(new Option(k.name, k.id, false, String(k.id) === dipilih)));
            }

            function terapkanTipe(tipe) {
                const daurUlang = tipe === 'RECYCLABLE';

<<<<<<< HEAD
                // Field khusus tipe: disembunyikan sekaligus dinonaktifkan agar tidak ikut terkirim.
=======
>>>>>>> develop
                document.querySelectorAll('[data-khusus]').forEach(el => {
                    const aktif = el.dataset.khusus === tipe;
                    el.hidden = !aktif;
                    el.querySelectorAll('input, select, textarea').forEach(f => f.disabled = !aktif);
                });
<<<<<<< HEAD

                labelHarga.textContent = daurUlang ? 'Harga per lot (Rp)' : 'Harga jual (Rp)';
                labelStok.textContent = daurUlang ? 'Stok (lot)' : 'Stok (item)';
=======
                document.querySelectorAll('[data-panduan]').forEach(el => el.hidden = el.dataset.panduan !== tipe);

                labelHarga.textContent = daurUlang ? 'Harga per lot (Rp)' : 'Harga (Rp)';
                labelStok.textContent = daurUlang ? 'Stok (lot)' : 'Stok';
>>>>>>> develop
                document.querySelectorAll('[data-placeholder-recyclable]').forEach(el => {
                    el.placeholder = daurUlang ? el.dataset.placeholderRecyclable : el.dataset.placeholderPreloved;
                });

                renderKategori(tipe);
            }

            radios.forEach(r => r.addEventListener('change', () => terapkanTipe(r.value)));
        });
    </script>
</x-layouts.app>
