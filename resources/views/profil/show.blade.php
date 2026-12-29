<x-layouts.app page-title="Profil Publik">
    <div class="max-w-5xl mx-auto px-4 py-8 space-y-8">

        {{-- Judul Halaman --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">
                    Profil Publik
                </h1>
                <p class="text-sm text-gray-500 mt-1">
                    Informasi profil dan aktivitas pengguna Sirkula.
                </p>
            </div>

            @if (auth()->id() === $user->id)
                <a
                    href="{{ route('profil.edit') }}"
                    class="inline-flex items-center justify-center rounded-lg border border-emerald-600 px-5 py-2.5 text-sm font-semibold text-emerald-700 hover:bg-emerald-50 transition"
                    dusk="edit-profile-button"
                >
                    Edit Profil
                </a>
            @endif
        </div>

        {{-- Informasi Profil --}}
        <section class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
            <div class="flex flex-col sm:flex-row sm:items-center gap-5">

                {{-- Avatar Pengguna --}}
                <div class="w-20 h-20 rounded-full bg-emerald-100 flex items-center justify-center shrink-0">
                    <span class="text-3xl font-semibold text-emerald-700">
                        {{ strtoupper(mb_substr($user->name, 0, 1)) }}
                    </span>
                </div>

                {{-- Nama dan Wilayah --}}
                <div class="space-y-2">
                    <h2 class="text-xl font-bold text-gray-900">
                        {{ $user->name }}
                    </h2>

                    <div class="flex items-center gap-2 text-sm text-gray-500">
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="w-4 h-4 text-emerald-600"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 21s7-5.5 7-12a7 7 0 1 0-14 0c0 6.5 7 12 7 12Z"
                            />
                            <circle cx="12" cy="9" r="2.5" />
                        </svg>

                        <span>
                            {{ $user->region?->name ?? 'Belum ditentukan' }}
                        </span>
                    </div>
                </div>
            </div>
        </section>

        {{-- Hub yang Diikuti --}}
        <section class="space-y-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">
                    Hub yang Diikuti
                </h2>
                <p class="text-sm text-gray-500 mt-1">
                    Daftar Hub aktif yang diikuti pengguna.
                </p>
            </div>

            @if ($approvedHubs->isEmpty())
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-8 text-center">
                    <div class="w-14 h-14 mx-auto rounded-full bg-emerald-50 flex items-center justify-center">
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="w-7 h-7 text-emerald-600"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.7"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m16 0v-2a4 4 0 0 0-3-3.87M14 3.13a4 4 0 0 1 0 7.75M14 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"
                            />
                        </svg>
                    </div>

                    <h3 class="mt-4 font-semibold text-gray-900">
                        Belum mengikuti Hub
                    </h3>
                    <p class="text-sm text-gray-500 mt-1">
                        Hub yang kamu ikuti akan ditampilkan di sini.
                    </p>
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach ($approvedHubs as $hub)
                        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 hover:shadow-md transition">
                            <h3 class="font-semibold text-gray-900">
                                {{ $hub->name }}
                            </h3>

                            @if (!empty($hub->region?->name))
                                <p class="text-sm text-gray-500 mt-2">
                                    {{ $hub->region->name }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Listing Tersedia --}}
        <section class="space-y-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">
                    Listing Tersedia
                </h2>
                <p class="text-sm text-gray-500 mt-1">
                    Barang yang tersedia dari pengguna ini.
                </p>
            </div>

            @if ($listings->isEmpty())
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-8 text-center">
                    <div class="w-14 h-14 mx-auto rounded-full bg-emerald-50 flex items-center justify-center">
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="w-7 h-7 text-emerald-600"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.7"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M20 7 12 3 4 7m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
                            />
                        </svg>
                    </div>

                    <h3 class="mt-4 font-semibold text-gray-900">
                        Belum ada listing
                    </h3>
                    <p class="text-sm text-gray-500 mt-1">
                        Listing yang tersedia akan ditampilkan di sini.
                    </p>
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach ($listings as $listing)
                        <a
                            href="{{ route('catalog.show', $listing) }}"
                            class="block bg-white rounded-xl border border-gray-200 shadow-sm p-5 hover:shadow-md hover:border-emerald-200 transition"
                        >
                            <h3 class="font-semibold text-gray-900">
                                {{ $listing->title }}
                            </h3>

                            @if (isset($listing->price))
                                <p class="text-sm text-emerald-700 font-semibold mt-2">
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
