@props(['status'])

@php
    $labels = [
        'PENDING_PAYMENT' => 'Menunggu Pembayaran',
        'PAYMENT_REVIEW' => 'Menunggu Verifikasi Pembayaran',
        'PAID' => 'Lunas',
        'CANCELLED' => 'Dibatalkan',
        'EXPIRED' => 'Kedaluwarsa',
    ];

    $label = $labels[$status] ?? str_replace('_', ' ', $status);
@endphp

<span {{ $attributes->merge(['class' => 'rounded-md bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700']) }}>
    {{ $label }}
</span>