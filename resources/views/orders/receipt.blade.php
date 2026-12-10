<x-layouts.app title="Bukti Transaksi">
    <section class="mx-auto max-w-2xl rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200"
        dusk="transaction-receipt">

        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 pb-5">
            <div>
                <h2 class="text-xl font-bold text-gray-900">Bukti Transaksi</h2>
                <p class="mt-1 text-sm text-gray-500">Sirkula</p>
            </div>

            <span class="rounded-md bg-amber-100 px-3 py-1.5 text-xs font-bold text-amber-800"
                dusk="sandbox-label">
                SANDBOX
            </span>
        </div>

        <div class="py-5 text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-green-100 text-green-700">
                <span class="text-2xl font-bold">✓</span>
            </div>

            <h3 class="mt-3 text-lg font-semibold text-gray-900">
                Pembayaran berhasil
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Pesanan telah dinyatakan lunas.
            </p>

            <p class="mt-4 text-2xl font-bold text-brand-700" dusk="receipt-total">
                Rp{{ number_format($order->total, 0, ',', '.') }}
            </p>
        </div>

        <div class="border-y border-dashed border-gray-300 py-4">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Nomor pesanan</dt>
                    <dd class="text-right font-medium text-gray-900">
                        {{ $order->order_number }}
                    </dd>
                </div>

                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Tanggal transaksi</dt>
                    <dd class="text-right font-medium text-gray-900">
                        {{ $order->paid_at?->format('d M Y, H:i') ?? $order->updated_at?->format('d M Y, H:i') }}
                    </dd>
                </div>

                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Pembeli</dt>
                    <dd class="text-right font-medium text-gray-900">
                        {{ $order->buyer?->name ?? 'Tidak tersedia' }}
                    </dd>
                </div>

                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Penjual</dt>
                    <dd class="text-right font-medium text-gray-900">
                        {{ $order->seller?->name ?? 'Tidak tersedia' }}
                    </dd>
                </div>
            </dl>
        </div>

        <div class="py-5">
            <h3 class="mb-3 text-sm font-semibold text-gray-900">Rincian barang</h3>

            <div class="space-y-3">
                @foreach ($order->items as $item)
                    <div class="flex justify-between gap-4 text-sm">
                        <div>
                            <p class="font-medium text-gray-900">
                                {{ $item->title_snapshot }}
                            </p>
                            <p class="mt-1 text-xs text-gray-500">
                                {{ $item->quantity }} ×
                                Rp{{ number_format($item->unit_price, 0, ',', '.') }}
                            </p>
                        </div>

                        <p class="shrink-0 font-medium text-gray-900">
                            Rp{{ number_format($item->subtotal, 0, ',', '.') }}
                        </p>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 flex justify-between border-t border-gray-100 pt-3">
                <span class="text-sm font-semibold text-gray-700">Total dibayar</span>
                <span class="text-base font-bold text-brand-700">
                    Rp{{ number_format($order->total, 0, ',', '.') }}
                </span>
            </div>
        </div>

        <div class="rounded-lg bg-amber-50 p-4 text-xs leading-relaxed text-amber-800">
            Bukti transaksi ini diterbitkan dalam mode SANDBOX untuk keperluan
            pengujian sistem. Tidak ada transaksi uang riil.
            Serah-terima barang dilakukan langsung antara pembeli dan penjual.
        </div>

        <div class="mt-5 flex flex-wrap gap-3">
            <a href="{{ route('orders.show', $order->id) }}"
                class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                Kembali ke detail pesanan
            </a>

            <button type="button" onclick="window.print()"
                class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-800">
                Cetak bukti transaksi
            </button>
        </div>
    </section>
</x-layouts.app>
