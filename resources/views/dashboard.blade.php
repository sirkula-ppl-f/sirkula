<x-layouts.app title="Beranda">
    <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
        <p class="text-gray-700">
            Selamat datang, <span class="font-semibold" dusk="dashboard-user-name">{{ auth()->user()->name }}</span>.
        </p>
        <p class="mt-2 text-sm text-gray-600">
            Kelola listing, etalase, serta pantau transaksi pembelian dan penjualan Anda di Sirkula.
        </p>
        @unless (auth()->user()->isAdmin())
            <div class="mt-4 flex flex-wrap gap-3">
                <a href="{{ route('listings.create') }}" class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-800">Buat Listing</a>
                <a href="{{ route('listings.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Listing Saya</a>
                <a href="{{ route('storefront.edit') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" dusk="dashboard-etalase">Etalase Saya</a>
                <a href="{{ route('orders.buyer.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" dusk="dashboard-buyer-orders">Riwayat Pembelian</a>
                <a href="{{ route('orders.seller.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" dusk="dashboard-seller-orders">Riwayat Penjualan</a>
            </div>
        @endunless
        <div class="mt-6">
            <x-guide-tip placement="dashboard" />
        </div>
    </div>
</x-layouts.app>
