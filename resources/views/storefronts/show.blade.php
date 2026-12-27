<x-layouts.app>
    <!-- HEADER PROFIL ETALASE -->
    <div class="mb-8 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ $storefront->name }}</h1>

                @if ($storefront->owner)
                    <p class="mt-1 text-sm text-gray-600">
                        Oleh <span class="font-medium text-gray-900">{{ $storefront->owner->name }}</span>
                    </p>
                @endif

                <p class="mt-1 text-xs text-gray-500">
                    sirkula.id/etalase/<span class="font-medium text-brand-700">{{ $storefront->slug }}</span>
                    @if ($storefront->region)
                        <span class="mx-1.5">&middot;</span>
                        <span>{{ $storefront->region->name }}</span>
                    @endif
                </p>
            </div>

            <a
                href="{{ route('catalog.index') }}"
                class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
            >
                &larr; Kembali ke Katalog
            </a>
        </div>

        @if ($storefront->story)
            <p class="mt-4 max-w-3xl text-sm leading-relaxed text-gray-700">
                {{ $storefront->story }}
            </p>
        @endif
    </div>

    <!-- DAFTAR PRODUK UPCYCLE -->
    <section>
        <h2 class="mb-4 text-lg font-bold text-gray-900">Produk Upcycle</h2>

        @if ($listings->isEmpty())
            <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">
                Belum ada produk yang tayang di etalase ini.
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($listings as $listing)
                    @php
                        $primaryImage = $listing->images->firstWhere('is_primary', true) ?? $listing->images->first();
                    @endphp

                    <a
                        href="{{ url('/katalog/'.$listing->id) }}"
                        dusk="storefront-card-{{ $listing->id }}"
                        class="group flex flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm transition hover:border-brand-600 hover:shadow"
                    >
                        <div class="aspect-4/3 w-full overflow-hidden bg-gray-100">
                            @if ($primaryImage)
                                <img
                                    src="{{ Storage::url($primaryImage->path_foto) }}"
                                    alt="{{ $listing->title }}"
                                    class="h-full w-full object-cover transition duration-300 group-hover:scale-105"
                                >
                            @else
                                <div class="flex h-full w-full items-center justify-center text-xs text-gray-400">
                                    Tidak ada foto
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-1 flex-col p-4">
                            <h3 class="line-clamp-2 text-sm font-semibold text-gray-900 group-hover:text-brand-700">
                                {{ $listing->title }}
                            </h3>

                            <p class="mt-2 text-base font-bold text-brand-700">
                                Rp {{ number_format($listing->price, 0, ',', '.') }}
                            </p>

                            <div class="mt-auto flex items-center justify-between pt-3 text-xs text-gray-500">
                                <span>{{ $listing->category?->name ?? 'Upcycle' }}</span>
                                <span>{{ $listing->region?->name ?? $storefront->region?->name }}</span>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>

            <div class="mt-6">
                {{ $listings->links() }}
            </div>
        @endif
    </section>
</x-layouts.app>
