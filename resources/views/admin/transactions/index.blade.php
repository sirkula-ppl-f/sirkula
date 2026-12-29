@php
    use App\Enums\PaymentStatus;
    use App\Models\Order;

    $orderStatuses = [
        Order::STATUS_PENDING_PAYMENT => 'Menunggu Pembayaran',
        Order::STATUS_PAYMENT_REVIEW => 'Perlu Ditinjau',
        Order::STATUS_PAID => 'Lunas',
        Order::STATUS_CANCELLED => 'Dibatalkan',
        Order::STATUS_EXPIRED => 'Kedaluwarsa',
    ];
    $paymentStatuses = collect(PaymentStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->value])->all();
@endphp

<x-layouts.app title="Manajemen Transaksi">
    @if (session('success'))
        <x-alert type="success" :message="session('success')" class="mb-5" />
    @endif
    @if (session('error'))
        <x-alert type="error" :message="session('error')" class="mb-5" />
    @endif

    <div class="mb-5">
        <p class="max-w-3xl text-sm text-gray-600">
            Cari transaksi, filter status pesanan dan pembayaran, serta cek ulang pembayaran yang masih tertahan melalui payment gateway.
        </p>
    </div>

    <form method="GET" action="{{ route('admin.transactions.index') }}" class="mb-6 grid gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 md:grid-cols-4">
        <label class="md:col-span-2">
            <span class="mb-1 block text-xs font-semibold text-gray-600">Cari transaksi</span>
            <input type="search" name="q" value="{{ $search }}" placeholder="Nomor pesanan, pembeli, penjual, atau referensi pembayaran" class="w-full rounded-lg border-gray-300 text-sm focus:border-brand-600 focus:ring-brand-600" dusk="transaction-search">
        </label>
        <label>
            <span class="mb-1 block text-xs font-semibold text-gray-600">Status pesanan</span>
            <select name="order_status" class="w-full rounded-lg border-gray-300 text-sm focus:border-brand-600 focus:ring-brand-600" dusk="order-status-filter">
                <option value="">Semua status</option>
                @foreach ($orderStatuses as $value => $label)
                    <option value="{{ $value }}" @selected($orderStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="mb-1 block text-xs font-semibold text-gray-600">Status pembayaran</span>
            <select name="payment_status" class="w-full rounded-lg border-gray-300 text-sm focus:border-brand-600 focus:ring-brand-600" dusk="payment-status-filter">
                <option value="">Semua status</option>
                @foreach ($paymentStatuses as $value => $label)
                    <option value="{{ $value }}" @selected($paymentStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex items-center gap-2 text-sm text-gray-700 md:col-span-3">
            <input type="checkbox" name="problem_only" value="1" @checked($problemOnly) class="rounded border-gray-300 text-brand-700 focus:ring-brand-600">
            Hanya tampilkan transaksi bermasalah (PAYMENT_REVIEW atau PENDING lebih dari 5 menit)
        </label>
        <div class="flex gap-2 md:justify-end">
            <a href="{{ route('admin.transactions.index') }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Reset</a>
            <button type="submit" class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">Terapkan</button>
        </div>
    </form>

    <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3">
            <h2 class="text-sm font-semibold text-gray-900">Daftar transaksi</h2>
            <span class="text-xs text-gray-500">{{ $orders->total() }} transaksi</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-4 py-3">Pesanan</th>
                        <th class="px-4 py-3">Pembeli / Penjual</th>
                        <th class="px-4 py-3">Total</th>
                        <th class="px-4 py-3">Status Pesanan</th>
                        <th class="px-4 py-3">Status Pembayaran</th>
                        <th class="px-4 py-3">Dibuat</th>
                        <th class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($orders as $order)
                        @php
                            $payment = $order->payment;
                            $isOldPending = $payment?->status === PaymentStatus::Pending
                                && $payment->updated_at?->lte(now()->subMinutes(\App\Services\Payments\PaymentReconciliationService::BATAS_TUNGGU_MENIT));
                            $canReconcile = $payment?->status === PaymentStatus::Pending
                                && ($order->status === Order::STATUS_PAYMENT_REVIEW || $isOldPending);
                            $isProblem = $order->status === Order::STATUS_PAYMENT_REVIEW || $isOldPending;
                        @endphp
                        <tr @class(['bg-amber-50/50' => $isProblem])>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="font-semibold text-gray-900">{{ $order->order_number }}</span>
                                @if ($payment?->provider_ref)
                                    <span class="mt-1 block text-xs text-gray-500">{{ $payment->provider_ref }}</span>
                                @endif
                            </td>
                            <td class="min-w-48 px-4 py-3">
                                <span class="block text-gray-900">{{ $order->buyer?->name ?? '—' }}</span>
                                <span class="block text-xs text-gray-500">Penjual: {{ $order->seller?->name ?? '—' }}</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-medium">Rp{{ number_format($order->total, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $orderStatuses[$order->status] ?? $order->status }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $payment?->status?->value ?? 'Belum ada' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $order->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($canReconcile)
                                    <form method="POST" action="{{ route('admin.transactions.reconcile', $order) }}" onsubmit="return confirm('Cek ulang status pembayaran pesanan ini ke payment gateway?')">
                                        @csrf
                                        <button type="submit" class="rounded-lg border border-brand-300 px-3 py-1.5 text-xs font-semibold text-brand-800 hover:bg-brand-50" dusk="reconcile-{{ $order->id }}">Cek ulang ke payment gateway</button>
                                    </form>
                                @elseif ($payment?->status === PaymentStatus::Unknown)
                                    <span class="text-xs text-gray-500">Status UNKNOWN — tidak dapat dicek ulang</span>
                                @else
                                    <span class="text-xs text-gray-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-gray-500" dusk="transaction-empty">Tidak ada transaksi yang cocok dengan pencarian atau filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-gray-100 px-4 py-3">{{ $orders->links() }}</div>
    </section>
</x-layouts.app>
