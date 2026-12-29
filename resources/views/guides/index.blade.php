<x-layouts.app :page-title="__('guides.title')">
    <section class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="mb-8">
            <p class="text-sm font-semibold text-brand-600">
                Pusat Edukasi SIRKULA
            </p>

            <h1 class="mt-2 text-3xl font-bold text-gray-900">
                Panduan dan Edukasi
            </h1>

            <p class="mt-3 max-w-2xl text-gray-600">
                Pelajari cara menggunakan SIRKULA dan memahami proses
                jual beli barang bekas serta material daur ulang.
            </p>
        </div>

        @forelse ($guides as $guide)
            <article class="mb-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-gray-900">
                    {{ $guide->title }}
                </h2>

                <p class="mt-2 text-sm leading-relaxed text-gray-600">
                    {{ $guide->body }}
                </p>
            </article>
        @empty
            <div class="rounded-xl border border-gray-200 bg-white p-8 text-center">
                <p class="font-medium text-gray-700">
                    Belum ada panduan yang tersedia.
                </p>

                <p class="mt-2 text-sm text-gray-500">
                    Silakan kembali lagi nanti.
                </p>
            </div>
        @endforelse
    </section>
</x-layouts.app>