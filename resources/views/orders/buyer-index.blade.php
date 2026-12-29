<x-layouts.app title="Riwayat Pembelian">
    <div class="-mt-4 mb-6">
        <p class="text-sm text-gray-600">
            Lihat daftar transaksi dan status pembelianmu di Sirkula.
        </p>
    </div>

    <section class="mb-5 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
        <form method="GET" action="{{ route('orders.buyer.index') }}"
            class="flex flex-wrap items-end gap-3">
            <div>
                <label for="status" class="mb-1 block text-sm font-medium text-gray-700">
                    Filter status
                </label>
                <select id="status" name="status"
                    class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:ring-brand-500">
                    <option value="">Semua status</option>
                    @php
                        $statusLabels = [
                            'PENDING_PAYMENT' => 'Menunggu Pembayaran',
                            'PAYMENT_REVIEW' => 'Sedang Diperiksa',
                            'PAID' => 'Lunas',
                            'CANCELLED' => 'Dibatalkan',
                            'EXPIRED' => 'Kedaluwarsa',
                        ];
                    @endphp
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($selectedStatus === $status)>
                            {{ $statusLabels[$status] ?? str_replace('_', ' ', $status) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <button type="submit"
                class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-800">
                Terapkan
            </button>

            @if ($selectedStatus)
                <a href="{{ route('orders.buyer.index') }}"
                    class="text-sm font-medium text-gray-600 hover:underline">
                    Reset filter
                </a>
            @endif
        </form>
    </section>

    @forelse ($orders as $order)
        <article class="mb-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200"
            dusk="buyer-order-{{ $order->id }}">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 pb-3">
                <div>
                    <p class="text-xs text-gray-500">Nomor pesanan</p>
                    <p class="font-semibold text-gray-900">{{ $order->order_number }}</p>
                    <p class="mt-1 text-xs text-gray-500">
                        {{ $order->created_at?->format('d M Y, H:i') }}
                    </p>
                </div>

                <x-orders.status-badge :status="$order->status" />
            </div>

            <div class="py-4">
                <p class="text-sm text-gray-600">
                    Penjual:
                    <span class="font-medium text-gray-900">
                        {{ $order->seller?->name ?? 'Tidak tersedia' }}
                    </span>
                </p>

                <div class="mt-3 space-y-2">
                    @foreach ($order->items as $item)
                        <div class="flex justify-between gap-4 text-sm">
                            <span class="text-gray-700">
                                {{ $item->title_snapshot }} × {{ $item->quantity }}
                            </span>
                            <span class="shrink-0 font-medium text-gray-900">
                                Rp{{ number_format($item->subtotal, 0, ',', '.') }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-3">
                <div>
                    <p class="text-xs text-gray-500">Total transaksi</p>
                    <p class="text-lg font-semibold text-brand-700">
                        Rp{{ number_format($order->total, 0, ',', '.') }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    @if ($order->isPayable())
                        <a href="{{ route('payments.show', $order->id) }}"
                            class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-800"
                            dusk="continue-payment-{{ $order->id }}">
                            Lanjutkan Pembayaran
                        </a>
                    @endif

                    <a href="{{ route('orders.show', $order->id) }}"
                        class="rounded-lg border border-brand-700 px-4 py-2 text-sm font-medium text-brand-700 hover:bg-brand-50">
                        Detail pesanan
                    </a>
                </div>
            </div>
        </article>
    @empty
        <section class="rounded-xl bg-white p-8 text-center shadow-sm ring-1 ring-gray-200">
            <h2 class="font-semibold text-gray-900">Belum ada riwayat pembelian</h2>
            <p class="mt-2 text-sm text-gray-600">
                Pesanan yang kamu buat akan muncul di halaman ini.
            </p>
            <a href="{{ route('catalog.index') }}"
                class="mt-4 inline-block text-sm font-medium text-brand-700 hover:underline">
                Lihat katalog
            </a>
        </section>
    @endforelse

    @if ($orders->hasPages())
        <div class="mt-5">
            {{ $orders->links() }}
        </div>
    @endif
</x-layouts.app>
