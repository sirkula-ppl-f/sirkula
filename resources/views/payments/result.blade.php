@php
    $payment = $order->payment;
    $isExpiredByDeadline = $order->status === \App\Models\Order::STATUS_PENDING_PAYMENT
        && $order->expires_at !== null
        && $order->expires_at->isPast();

    // Status selalu dari database: halaman ini tidak membaca parameter dari redirect Midtrans.
    $state = match (true) {
        $order->status === \App\Models\Order::STATUS_PAID => 'berhasil',
        $order->status === \App\Models\Order::STATUS_PAYMENT_REVIEW => 'diperiksa',
        $order->status === \App\Models\Order::STATUS_EXPIRED || $isExpiredByDeadline => 'kedaluwarsa',
        (bool) $payment?->status?->isFailure() => 'gagal',
        default => 'menunggu',
    };
@endphp

<x-layouts.app title="Hasil Pembayaran">
    <section class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200" aria-labelledby="hasil" dusk="payment-result" data-state="{{ $state }}">
        <div class="mb-2 flex flex-wrap items-center gap-3">
            <h2 id="hasil" class="text-lg font-semibold" dusk="payment-status">
                @switch($state)
                    @case('berhasil') Pembayaran berhasil @break
                    @case('diperiksa') Pembayaran sedang diperiksa @break
                    @case('gagal') Pembayaran gagal @break
                    @case('kedaluwarsa') Pesanan kedaluwarsa @break
                    @default Menunggu pembayaran
                @endswitch
            </h2>
            <span class="rounded-md bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800" dusk="sandbox-label">SANDBOX</span>
        </div>

        <p class="text-sm text-gray-600">Nomor pesanan <span class="font-medium text-gray-900">{{ $order->order_number }}</span></p>
        <p class="mt-1 text-sm text-gray-600">Total <span class="font-medium text-gray-900">Rp{{ number_format($order->total, 0, ',', '.') }}</span></p>

        <p class="mt-4 text-sm text-gray-700" dusk="payment-message">
            @switch($state)
                @case('berhasil')
                    Pesanan sudah LUNAS. Serah-terima barang dilakukan langsung antara pembeli dan penjual;
                    Sirkula tidak menangani pengiriman.
                    @break
                @case('diperiksa')
                    Status pembayaran sedang dicek ke payment gateway. Pesananmu tidak dianggap gagal.
                    @break
                @case('gagal')
                    Pembayaran tidak berhasil.
                    @break
                @case('kedaluwarsa')
                    @if ($order->status === \App\Models\Order::STATUS_EXPIRED)
                        Pesanan ini sudah kedaluwarsa karena belum dibayar sampai batas waktu. Stok barang sudah dikembalikan.
                    @else
                        Batas waktu pembayaran pesanan ini telah berakhir sehingga pesanan tidak dapat dibayar lagi.
                    @endif
                    @break
                @default
                    Kami belum menerima konfirmasi pembayaran. Halaman ini diperbarui setelah notifikasi diterima.
            @endswitch
        </p>

        @if ($state === 'menunggu' && $order->isPayable())
            <a href="{{ route('payments.show', $order->id) }}" class="mt-4 inline-block text-sm font-medium text-brand-700 hover:underline" dusk="back-to-pay">
                Kembali ke halaman pembayaran
            </a>
        @endif

        <div class="mt-6 flex flex-wrap gap-3 border-t border-gray-100 pt-4">
            <a href="{{ route('orders.show', $order->id) }}" class="inline-flex items-center rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:opacity-90" dusk="view-order-detail">
                Lihat Detail Pesanan
            </a>

            @if ($state === 'berhasil')
                <a href="{{ route('orders.receipt', $order->id) }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50" dusk="view-order-receipt">
                    Lihat Bukti Transaksi
                </a>
            @endif

            <a href="{{ route('orders.buyer.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50" dusk="view-buyer-orders">
                Riwayat Pembelian
            </a>
        </div>
    </section>
</x-layouts.app>
