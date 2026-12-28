<x-layouts.app :title="$user->name">
    <div class="max-w-5xl mx-auto px-4 py-8 space-y-8">
        {{-- Header Profil Publik --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <p class="text-sm text-gray-600 mt-1">
                    Wilayah: {{ $user->region?->name ?? 'Belum ditentukan' }}
                </p>
            </div>

            @if (auth()->id() === $user->id)
                <a
                    href="{{ route('profil.edit') }}"
                    class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 transition"
                    dusk="edit-profile-button"
                >
                    Edit Profil
                </a>
            @endif
        </div>

        {{-- Daftar Hub Aktif yang Diikuti --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-900">Hub yang Diikuti</h2>
            @if ($approvedHubs->isEmpty())
                <p class="text-sm text-gray-500">Belum tergabung dalam Hub aktif mana pun.</p>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach ($approvedHubs as $hub)
                        <div class="bg-white rounded-lg border border-gray-200 p-4">
                            <h3 class="font-medium text-gray-900">{{ $hub->name }}</h3>
                            @if (!empty($hub->region?->name))
                                <p class="text-xs text-gray-500 mt-1">{{ $hub->region->name }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Daftar Listing yang Disetujui --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-900">Listing Tersedia</h2>
            @if ($listings->isEmpty())
                <p class="text-sm text-gray-500">Belum ada listing yang tersedia saat ini.</p>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach ($listings as $listing)
                        <a href="{{ route('catalog.show', $listing) }}" class="block bg-white rounded-lg border border-gray-200 p-4 hover:shadow-sm transition">
                            <h3 class="font-semibold text-gray-900">{{ $listing->title }}</h3>
                            @if (isset($listing->price))
                                <p class="text-sm text-emerald-700 font-medium mt-1">
                                    Rp{{ number_format($listing->price, 0, ',', '.') }}
                                </p>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-layouts.app>
