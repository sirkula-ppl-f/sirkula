<x-layouts.app title="Beranda">
    <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
        <p class="text-gray-700">
            Selamat datang, <span class="font-semibold" dusk="dashboard-user-name">{{ auth()->user()->name }}</span>.
        </p>
        <p class="mt-2 text-sm text-gray-600">Halaman ini masih placeholder. Fitur warga akan ditambahkan di PBI berikutnya.</p>
        @unless (auth()->user()->isAdmin())
            <div class="mt-4 flex gap-3">
                <a href="{{ route('listings.create') }}" class="rounded-lg bg-brand-700 px-4 py-2 text-white">Buat Listing</a>
                <a href="{{ route('listings.index') }}" class="rounded-lg border border-gray-300 px-4 py-2">Listing Saya</a>
                <a href="{{ route('storefront.edit') }}" class="rounded-lg border border-gray-300 px-4 py-2" dusk="dashboard-etalase">Etalase Saya</a>
            </div>
        @endunless
        <div class="mt-6">
            <x-guide-tip placement="dashboard" />
        </div>
    </div>
</x-layouts.app>
