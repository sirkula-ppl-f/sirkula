<x-layouts.app pageTitle="Listing Saya">
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold">Listing Saya</h1>
            <p class="text-gray-600">Kelola draf, pengajuan ke hub, dan listing yang sudah tayang</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('storefront.edit') }}" class="rounded-lg border border-gray-300 bg-white px-5 py-2.5 font-semibold text-gray-800 hover:bg-gray-50">Etalase Saya</a>
            <a href="{{ route('listings.create') }}" class="rounded-lg bg-brand-700 px-5 py-2.5 font-semibold text-white">+ Buat Listing</a>
        </div>
    </div>

    <div class="my-5 flex flex-wrap gap-2 text-sm font-semibold">
        @foreach (['' => 'Semua', 'draf' => 'Draf', 'menunggu' => 'Menunggu Verifikasi', 'tayang' => 'Tayang', 'nonaktif' => 'Dinonaktifkan Admin', 'ditolak' => 'Ditolak', 'arsip' => 'Diarsipkan'] as $key => $label)
            <a href="{{ route('listings.index', $key ? ['status' => $key] : []) }}"
               @class(['rounded-full border px-4 py-2', 'bg-brand-700 text-white' => $filter === $key, 'bg-white' => $filter !== $key])>
                {{ $label }} ({{ $key ? $jumlah->get($key, 0) : $total }})
            </a>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white">
        <table class="w-full text-left text-sm">
            <tr class="bg-gray-50 text-gray-500">
                @foreach (['Listing', 'Tipe', 'Status', 'Diperbarui', 'Aksi'] as $kolom)
                    <th class="px-5 py-3">{{ $kolom }}</th>
                @endforeach
            </tr>
            @forelse ($listings as $listing)
                @php
                    [$status, $warna] = [
                        'draf' => ['DRAF', 'bg-gray-100 text-gray-600'],
                        'menunggu' => ['MENUNGGU VERIFIKASI', 'bg-amber-50 text-amber-700'],
                        'tayang' => ['TAYANG', 'bg-brand-50 text-brand-700'],
                        'nonaktif' => ['DINONAKTIFKAN ADMIN', 'bg-red-50 text-red-700'],
                        'ditolak' => ['DITOLAK', 'bg-red-50 text-red-700'],
                        'arsip' => ['DIARSIPKAN', 'bg-gray-100 text-gray-600'],
                    ][$listing->tab];
                    $tombol = 'rounded-lg border border-gray-300 px-4 py-2 font-semibold';
                @endphp
                <tr class="border-t border-gray-200">
                    <td class="px-5 py-4">
                        <p class="font-semibold">{{ $listing->title }}</p>
                        <p class="text-gray-500">Rp{{ number_format($listing->price, 0, ',', '.') }} / {{ strtolower($listing->sale_unit ?? 'item') }}@if ($listing->weight_per_lot_kg) ({{ rtrim(rtrim(number_format((float) $listing->weight_per_lot_kg, 2, ',', '.'), '0'), ',') }} kg)@endif · stok {{ $listing->stock }} · {{ $namaHub[$listing->hub_id] ?? '-' }}</p>
                        @if ($listing->tab === 'ditolak')
                            @php($alasanTolak = $listing->reviews->first(fn ($r) => $r->action === \App\Enums\ListingVerificationAction::Reject)?->reason)
                            <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-red-700" dusk="alasan-tolak">Ditolak pengelola hub.@if ($alasanTolak) Alasan: {{ $alasanTolak }}@endif Perbaiki lalu ajukan ulang.</p>
                        @endif
                        {{-- PBI-06: alasan moderasi hanya untuk admin, jadi penjual hanya melihat keterangan umum. --}}
                        @if ($listing->moderation_status === \App\Enums\ListingModerationStatus::Hidden)
                            <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-red-700" dusk="listing-nonaktif-admin">Listing ini dinonaktifkan admin dan tidak tampil di katalog.@if ($listing->tab !== 'arsip') Mengubah listing tidak otomatis menampilkannya lagi.@endif</p>
                        @endif
                    </td>
                    <td class="px-5 py-4">{{ \App\Enums\ListingType::tryFrom((string) $listing->listing_type)?->label() ?? '-' }}</td>
                    <td class="px-5 py-4"><span class="inline-block whitespace-nowrap rounded-md px-2 py-1 text-xs font-bold {{ $warna }}">{{ $status }}</span></td>
                    <td class="px-5 py-4 text-gray-500">{{ $listing->updated_at->locale('id')->translatedFormat('d M Y') }}</td>
                    <td class="px-5 py-4">
                        <div class="flex gap-2">
                            @if (in_array($listing->tab, ['tayang', 'nonaktif', 'draf', 'ditolak']))
                                <a href="{{ route('listings.edit', $listing) }}" class="{{ $tombol }}">
                                    {{ ['tayang' => 'Ubah', 'nonaktif' => 'Ubah', 'draf' => 'Lanjutkan Edit', 'ditolak' => 'Perbaiki & Ajukan Ulang'][$listing->tab] }}
                                </a>
                            @else
                                <span class="text-gray-500">Tidak ada aksi</span>
                            @endif

                            @if ($listing->tab === 'draf')
                                <form method="POST" action="{{ route('listings.submit', $listing) }}">
                                    @csrf @method('PATCH')
                                    <button class="rounded-lg bg-brand-700 px-4 py-2 font-semibold text-white">Ajukan ke Hub</button>
                                </form>
                            @elseif (in_array($listing->tab, ['tayang', 'nonaktif']))
                                <form method="POST" action="{{ route('listings.archive', $listing) }}" onsubmit="return confirm('Arsipkan listing ini?')">
                                    @csrf @method('PATCH')
                                    <button class="{{ $tombol }}">Arsipkan</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-5 py-8 text-center text-gray-500">Belum ada listing.</td></tr>
            @endforelse
        </table>
    </div>

    <p class="mt-6 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">Listing tayang yang diubah akan ditinjau ulang dan tidak tampil di katalog selama menunggu.</p>
</x-layouts.app>
