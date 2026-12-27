@php
    $kelas = fn (string $field) => 'w-full rounded-lg shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600 px-3 py-2.5 placeholder:text-gray-400 '
        .($errors->has($field) ? 'border-red-500' : 'border-gray-300');
    $kelasLabel = 'block text-xs font-bold text-gray-800 mb-1.5';
@endphp

<x-layouts.app title="{{ $storefront ? 'Ubah Etalase' : 'Buat Etalase' }}">
    <a href="{{ route('listings.index') }}" class="mb-3 inline-flex items-center text-sm font-medium text-brand-700 hover:underline">
        &larr; Kembali ke Listing Saya
    </a>

    <h1 class="text-3xl font-bold text-gray-900">{{ $storefront ? 'Etalase Saya' : 'Buat Etalase' }}</h1>
    <p class="mt-1 mb-6 text-sm text-gray-500">
        Etalase adalah toko untuk produk upcycle kamu. Setiap akun memiliki satu etalase. Produk baru tayang setelah disetujui pengelola Hub.
    </p>

    @if (session('success'))
        <div class="mb-6 rounded-lg border border-green-200 bg-green-50 p-4 text-green-700" role="status" dusk="alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-red-700" role="alert">{{ session('error') }}</div>
    @endif

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)] lg:items-start">
        <form action="{{ $storefront ? route('storefront.update') : route('storefront.store') }}" method="POST"
              class="rounded-xl border border-gray-200 bg-white p-6">
            @csrf
            @if ($storefront)
                @method('PUT')
            @endif

            <h2 class="mb-4 text-lg font-bold text-gray-900">Informasi etalase</h2>

            <div class="space-y-4">
                <div>
                    <label for="nama" class="{{ $kelasLabel }}">Nama toko</label>
                    <input type="text" name="nama" id="nama" value="{{ old('nama', $storefront?->name) }}"
                           placeholder="Contoh: Kriya Lembang" class="{{ $kelas('nama') }}">
                    @error('nama') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="slug" class="{{ $kelasLabel }}">Alamat etalase</label>
                    <div class="flex items-center gap-2">
                        <span class="shrink-0 text-xs text-gray-500">{{ url('/etalase') }}/</span>
                        <input type="text" name="slug" id="slug" value="{{ old('slug', $storefront?->slug) }}"
                               placeholder="kriya-lembang" aria-describedby="slug-hint" class="{{ $kelas('slug') }}">
                    </div>
                    <p id="slug-hint" class="mt-1 text-xs text-gray-500">Huruf kecil, angka, dan tanda hubung. Alamat harus unik.</p>
                    @error('slug') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="cerita" class="{{ $kelasLabel }}">Cerita usaha</label>
                    <textarea name="cerita" id="cerita" rows="4"
                              placeholder="Ceritakan usaha, bahan, dan proses pembuatan produkmu..."
                              class="{{ $kelas('cerita') }}">{{ old('cerita', $storefront?->story) }}</textarea>
                    @error('cerita') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="wilayah_id" class="{{ $kelasLabel }}">Wilayah asal</label>
                    <select name="wilayah_id" id="wilayah_id" class="{{ $kelas('wilayah_id') }}">
                        <option value="">Pilih provinsi dan kota/kabupaten</option>
                        @foreach ($regions as $region)
                            <option value="{{ $region->id }}" @selected(old('wilayah_id', $storefront?->region_id) == $region->id)>{{ $region->name }}</option>
                        @endforeach
                    </select>
                    @error('wilayah_id') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-wrap gap-3 pt-1">
                    <button type="submit" class="rounded-lg bg-brand-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-brand-700">
                        {{ $storefront ? 'Simpan Perubahan' : 'Buat Etalase' }}
                    </button>
                    @if ($storefront)
                        <a href="{{ route('storefront.show', $storefront->slug) }}" class="rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-xs font-bold text-brand-700 shadow-sm transition hover:bg-gray-50">
                            Lihat Etalase Publik
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <aside class="rounded-xl border border-gray-200 bg-white p-6">
            <h2 class="text-lg font-bold text-gray-900">Tentang etalase</h2>
            <ol class="mt-3 space-y-2 text-xs text-gray-600">
                <li>1. Satu akun hanya bisa memiliki satu etalase.</li>
                <li>2. Produk upcycle wajib dihubungkan ke etalase saat dibuat.</li>
                <li>3. Halaman etalase hanya menampilkan produk yang sudah disetujui Hub.</li>
                <li>4. Email, nomor telepon, dan alamat rinci tidak ditampilkan di halaman publik.</li>
            </ol>
            @if ($storefront)
                <a href="{{ route('listings.create') }}" class="mt-4 inline-block rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-bold text-brand-700 shadow-sm hover:bg-gray-50">
                    Buat Listing Upcycle
                </a>
            @endif
        </aside>
    </div>

    <script>
        // Saran alamat etalase dari nama toko, selama alamat belum diubah manual.
        document.addEventListener('DOMContentLoaded', function () {
            const nama = document.getElementById('nama');
            const slug = document.getElementById('slug');
            let manual = slug.value !== '';

            slug.addEventListener('input', () => { manual = true; });
            nama.addEventListener('input', () => {
                if (manual) return;
                slug.value = nama.value
                    .toLowerCase()
                    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '')
                    .slice(0, 60);
            });
        });
    </script>
</x-layouts.app>
