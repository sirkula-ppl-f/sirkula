<x-layouts.app title="Detail Pesanan">
    <div class="-mt-4 mb-6">
        <p class="text-sm text-gray-600">
            Detail transaksi dan perkembangan status pesanan.
        </p>
    </div>

    <section
        class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200"
        dusk="order-detail"
    >
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 pb-4">
            <div>
                <p class="text-xs text-gray-500">Nomor pesanan</p>
                <h2 class="mt-1 text-lg font-semibold text-gray-900" dusk="order-number">
                    {{ $order->order_number }}
                </h2>
                <p class="mt-1 text-xs text-gray-500">
                    Dibuat {{ $order->created_at?->format('d M Y, H:i') }}
                </p>
            </div>

            <x-orders.status-badge
                :status="$order->status"
                dusk="order-status"
            />
        </div>

        <div class="grid gap-4 border-b border-gray-100 py-4 sm:grid-cols-2">
            <div>
                <p class="text-xs text-gray-500">Pembeli</p>
                <p class="mt-1 text-sm font-medium text-gray-900">
                    {{ $order->buyer?->name ?? 'Tidak tersedia' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-gray-500">Penjual</p>
                <p class="mt-1 text-sm font-medium text-gray-900">
                    {{ $order->seller?->name ?? 'Tidak tersedia' }}
                </p>
            </div>
        </div>

        <div class="border-b border-gray-100 py-4">
            <h3 class="mb-3 text-sm font-semibold text-gray-900">
                Rincian pesanan
            </h3>

            <div class="space-y-3">
                @foreach ($order->items as $item)
                    <div class="flex justify-between gap-4 text-sm">
                        <div>
                            <p class="font-medium text-gray-900">
                                {{ $item->title_snapshot }}
                            </p>
                            <p class="mt-1 text-xs text-gray-500">
                                {{ $item->quantity }} &times;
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
                <span class="text-sm font-medium text-gray-700">
                    Total transaksi
                </span>
                <span class="text-lg font-bold text-brand-700" dusk="order-total">
                    Rp{{ number_format($order->total, 0, ',', '.') }}
                </span>
            </div>
        </div>

        @if ($order->expires_at && $order->status === \App\Models\Order::STATUS_PENDING_PAYMENT)
            <div class="border-b border-gray-100 py-4">
                <p class="text-xs text-gray-500">Batas waktu pembayaran</p>
                <p class="mt-1 text-sm font-medium text-gray-900">
                    {{ $order->expires_at->format('d M Y, H:i') }}
                </p>
            </div>
        @endif

        <div class="border-b border-gray-100 py-4">
            <h3 class="mb-3 text-sm font-semibold text-gray-900">
                Timeline pesanan
            </h3>

            @forelse ($order->statusHistories as $history)
                <div class="relative border-l-2 border-gray-200 pb-4 pl-4 last:pb-0">
                    <span class="absolute -left-[5px] top-1 h-2 w-2 rounded-full bg-brand-600"></span>

                    <p class="text-sm font-semibold text-gray-900">
                        <x-orders.status-badge :status="$history->to_status" />
                    </p>

                    @if ($history->note)
                        <p class="mt-1 text-xs text-gray-600">
                            {{ $history->note }}
                        </p>
                    @endif

                    <p class="mt-1 text-xs text-gray-400">
                        {{ $history->created_at?->format('d M Y, H:i') }}
                    </p>
                </div>
            @empty
                <p class="text-sm text-gray-500">
                    Belum ada riwayat perubahan status.
                </p>
            @endforelse
        </div>

        @if ($order->payment)
            <div class="border-b border-gray-100 py-4">
                <h3 class="mb-2 text-sm font-semibold text-gray-900">
                    Informasi pembayaran
                </h3>
                <p class="text-sm text-gray-600">
                    Status pembayaran:
                    <span class="font-medium text-gray-900">
                        {{ $order->payment->status?->value ?? 'Belum tersedia' }}
                    </span>
                </p>

                @if ($order->paid_at)
                    <p class="mt-1 text-sm text-gray-600">
                        Waktu pembayaran:
                        {{ $order->paid_at->format('d M Y, H:i') }}
                    </p>
                @endif
            </div>
        @endif

        @if ($errors->has('order'))
            <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert" dusk="cancel-order-error">
                {{ $errors->first('order') }}
            </div>
        @endif

        @if (session('status'))
            <div class="mt-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700" role="status" dusk="cancel-order-success">
                {{ session('status') }}
            </div>
        @endif

        <div class="mt-5 flex flex-wrap gap-3">
            @if (
                $isBuyer
                && $order->status === \App\Models\Order::STATUS_PENDING_PAYMENT
                && !in_array($order->payment?->status, [
                    \App\Enums\PaymentStatus::Pending,
                    \App\Enums\PaymentStatus::Unknown,
                ], true)
            )
                <form
                    method="POST"
                    action="{{ route('orders.cancel', $order) }}"
                    onsubmit="return confirm('Yakin ingin membatalkan pesanan ini?')"
                >
                    @csrf
                    <button
                        type="submit"
                        class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                        dusk="cancel-order"
                    >
                        Batalkan Pesanan
                    </button>
                </form>
            @endif

            @if ($isBuyer && $order->isPayable())
                <a
                    href="{{ route('payments.show', $order->id) }}"
                    class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-800"
                    dusk="continue-payment"
                >
                    Lanjutkan Pembayaran
                </a>
            @endif

            @if ($isBuyer && $order->status === \App\Models\Order::STATUS_PAID)
                <a
                    href="{{ route('orders.receipt', $order->id) }}"
                    class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-800"
                >
                    Lihat bukti transaksi
                </a>
            @endif

            @if ($isBuyer)
                <a
                    href="{{ route('orders.buyer.index') }}"
                    class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                >
                    Kembali ke riwayat pembelian
                </a>
            @else
                <a
                    href="{{ route('orders.seller.index') }}"
                    class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                >
                    Kembali ke riwayat penjualan
                </a>
            @endif
        </div>
    </section>
</x-layouts.app>
