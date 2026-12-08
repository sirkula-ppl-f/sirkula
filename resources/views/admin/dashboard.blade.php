@use('App\Enums\ListingType')
@use('App\Support\IndonesianFormat')

@php
    $kpis = $monitoring['kpis'];
    $byType = $monitoring['by_type'];
    $monthlySeries = $monitoring['monthly_series'];
    $byRegion = $monitoring['by_region'];
    $byHub = $monitoring['by_hub'];

    $hasFilters = $filters['period'] !== 'all'
        || $filters['region_id'] !== null
        || $filters['hub_id'] !== null;

    $exportQuery = array_filter([
        'periode' => $filters['period'] !== 'all' ? $filters['period'] : null,
        'region_id' => $filters['region_id'],
        'hub_id' => $filters['hub_id'],
    ], fn ($value) => $value !== null && $value !== '');

    $hasMonthlyActivity = collect($monthlySeries)->sum('orders_count') > 0;

    $typeBadgeClasses = [
        ListingType::Preloved->value => 'bg-sky-50 text-sky-800 ring-sky-600/20',
        ListingType::Recyclable->value => 'bg-emerald-50 text-emerald-800 ring-emerald-600/20',
        ListingType::Upcycle->value => 'bg-purple-50 text-purple-800 ring-purple-600/20',
    ];
@endphp

<x-layouts.app title="Dashboard Monitoring">
    {{-- Banner sapaan & pintasan aksi cepat --}}
    <div class="mb-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
            <div>
                <div class="mb-2 inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-semibold text-brand-700 ring-1 ring-brand-600/20">
                    <span class="h-1.5 w-1.5 rounded-full bg-brand-600" aria-hidden="true"></span>
                    Pusat Kendali &amp; Monitoring Platform
                </div>
                <p class="text-base text-gray-800">
                    Halo, <span class="font-semibold text-gray-900" dusk="admin-user-name">{{ auth()->user()->name }}</span>. Anda masuk sebagai admin.
                </p>
                <p class="mt-1 text-sm text-gray-600">
                    Pantau listing aktif, pengguna aktif, agregat transaksi lunas per periode, tipe, wilayah, dan hub komunitas, serta ekspor laporan CSV.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('admin.monitoring.export', $exportQuery) }}"
                    dusk="monitoring-export-csv"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-brand-700 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-brand-800"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z" />
                        <path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z" />
                    </svg>
                    Ekspor CSV
                </a>
                <a
                    href="{{ route('admin.reference-prices.create') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 hover:text-brand-700"
                >
                    <svg class="h-4 w-4 text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                    </svg>
                    Terbitkan Harga
                </a>
                <a
                    href="{{ route('admin.guides.create') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 hover:text-brand-700"
                >
                    <svg class="h-4 w-4 text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                    </svg>
                    Buat Panduan
                </a>
                <a
                    href="{{ route('admin.hubs.create') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 hover:text-brand-700"
                >
                    <svg class="h-4 w-4 text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                    </svg>
                    Tambah Hub
                </a>
                <a
                    href="{{ route('admin.categories.create') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 hover:text-brand-700"
                >
                    <svg class="h-4 w-4 text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                    </svg>
                    Tambah Kategori
                </a>
            </div>
        </div>
    </div>

    {{-- Disclaimer estimasi & aturan hitung (FR-022) --}}
    <div
        class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
        role="note"
        dusk="monitoring-estimate-disclaimer"
    >
        <p class="font-semibold">Angka transaksi &amp; berat material bersifat estimasi</p>
        <p class="mt-1">
            Dihitung hanya dari pesanan berstatus <strong>Lunas (PAID)</strong>. Pesanan belum dibayar, gagal, dibatalkan,
            kedaluwarsa, dan <strong>Sedang Diperiksa (PAYMENT_REVIEW)</strong> tidak dimasukkan. Pesanan tidak dihitung ganda,
            dan berat yang tidak diketahui tidak dianggap 0 kg.
        </p>
    </div>

    {{-- Filter Monitoring --}}
    <form
        method="GET"
        action="{{ route('admin.dashboard') }}"
        aria-label="Filter dashboard monitoring"
        class="mb-6 grid gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto] lg:items-end [&>*]:min-w-0"
    >
        <x-form.select
            name="periode"
            label="Periode"
            :options="$periodOptions"
            :value="$filters['period']"
            dusk="monitoring-filter-period"
        />

        <x-form.select
            name="region_id"
            label="Wilayah"
            placeholder="Semua Wilayah"
            :options="$regionOptions"
            :value="$filters['region_id']"
            dusk="monitoring-filter-region"
        />

        <x-form.select
            name="hub_id"
            label="Hub Komunitas"
            placeholder="Semua Hub"
            :options="$hubOptions"
            :value="$filters['hub_id']"
            dusk="monitoring-filter-hub"
        />

        <div class="flex flex-wrap gap-2">
            <button
                type="submit"
                class="inline-flex items-center rounded-md bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700"
                dusk="monitoring-filter-apply"
            >Terapkan</button>

            @if ($hasFilters)
                <a
                    href="{{ route('admin.dashboard') }}"
                    class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 hover:bg-gray-50"
                    dusk="monitoring-filter-reset"
                >Reset</a>
            @endif
        </div>
    </form>

    {{-- KPI Monitoring Platform (FR-022) --}}
    <section aria-labelledby="monitoring-kpi-heading" class="mb-8">
        <h2 id="monitoring-kpi-heading" class="mb-3 text-lg font-semibold text-gray-900">Ringkasan Monitoring Platform</h2>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <dt class="text-xs font-medium text-gray-500">Listing Aktif</dt>
                <dd class="mt-1 text-2xl font-bold text-gray-900" dusk="monitoring-kpi-active-listings">
                    {{ number_format($kpis['active_listings_count'], 0, ',', '.') }}
                </dd>
                <p class="mt-1 text-xs text-gray-600">
                    @if ($stats['listings_hidden'] > 0)
                        <span class="font-medium text-amber-700">
                            {{ $stats['listings_hidden'] }} dinonaktifkan admin{{ $hasFilters ? ' (total platform)' : '' }}
                        </span>
                    @else
                        Siap dibeli di katalog
                    @endif
                </p>
            </div>

            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <dt class="text-xs font-medium text-gray-500">Pengguna Aktif</dt>
                <dd class="mt-1 text-2xl font-bold text-gray-900" dusk="monitoring-kpi-active-users">
                    {{ number_format($kpis['active_users_count'], 0, ',', '.') }}
                </dd>
                <p class="mt-1 text-xs text-gray-600">
                    @if ($stats['users_suspended'] > 0)
                        <span class="font-medium text-amber-700">
                            {{ $stats['users_suspended'] }} akun ditangguhkan{{ $hasFilters ? ' (total platform)' : '' }}
                        </span>
                    @else
                        Seluruh akun berstatus aktif
                    @endif
                </p>
            </div>

            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <dt class="text-xs font-medium text-gray-500">Transaksi Lunas</dt>
                <dd class="mt-1 text-2xl font-bold text-gray-900" dusk="monitoring-kpi-paid-orders">
                    {{ number_format($kpis['total_paid_orders'], 0, ',', '.') }}
                </dd>
                <p class="mt-1 text-xs text-gray-600">
                    {{ number_format($kpis['total_items_quantity'], 0, ',', '.') }} unit/lot terjual
                </p>
            </div>

            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <dt class="text-xs font-medium text-gray-500">Nilai Transaksi</dt>
                <dd class="mt-1 text-2xl font-bold text-gray-900" dusk="monitoring-kpi-total-amount">
                    {{ IndonesianFormat::rupiah($kpis['total_amount']) }}
                </dd>
                <p class="mt-1 text-xs text-gray-600">Dari pesanan lunas (sandbox)</p>
            </div>

            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <dt class="text-xs font-medium text-gray-500">Estimasi Berat Tercatat</dt>
                <dd class="mt-1 text-2xl font-bold text-gray-900" dusk="monitoring-kpi-known-weight">
                    @if ($kpis['known_weight_kg'] !== null)
                        {{ IndonesianFormat::weightKg($kpis['known_weight_kg']) }}
                    @else
                        <span class="text-base font-medium text-gray-500">Belum terdata</span>
                    @endif
                </dd>
                @if ($kpis['items_without_weight_count'] > 0)
                    <p class="mt-1 text-xs text-gray-500" dusk="monitoring-kpi-weight-missing">
                        {{ $kpis['items_without_weight_count'] }} item tanpa data berat (tidak dianggap 0 kg).
                    </p>
                @else
                    <p class="mt-1 text-xs text-gray-600">Estimasi dari transaksi lunas</p>
                @endif
            </div>
        </dl>
    </section>

    {{-- Grid 2 Kolom: Tren Bulanan + Agregat per Tipe Listing (Mockup Hal. 55) --}}
    <div class="mb-8 grid gap-6 lg:grid-cols-12">
        {{-- Grafik Transaksi Lunas per Bulan --}}
        <section aria-labelledby="monitoring-monthly-heading" class="min-w-0 lg:col-span-7">
            <div class="relative h-full rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" dusk="monitoring-monthly-chart">
                <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="monitoring-monthly-heading" class="text-base font-semibold text-gray-900">
                        Transaksi Lunas per Bulan (6 Bulan Terakhir)
                    </h2>
                    <p class="text-xs text-gray-500">Zona waktu WIB, mengikuti filter wilayah &amp; hub.</p>
                </div>

                @if ($hasMonthlyActivity)
                    <div class="overflow-x-auto" role="region" aria-label="Grafik batang transaksi lunas per bulan" tabindex="0">
                        <div class="grid min-w-[26rem] grid-cols-6 items-end gap-3 pt-2">
                            @foreach ($monthlySeries as $month)
                                <div
                                    class="flex flex-col items-center gap-2 text-center"
                                    dusk="monitoring-month-{{ $month['month_key'] }}"
                                >
                                    <span class="text-xs font-semibold text-gray-800">
                                        {{ $month['orders_count'] }}
                                    </span>

                                    <div
                                        class="flex h-36 w-full max-w-12 items-end overflow-hidden rounded-md bg-gray-100 p-1"
                                        title="{{ $month['label'] }}: {{ $month['orders_count'] }} pesanan lunas ({{ IndonesianFormat::rupiah($month['total_amount']) }})"
                                    >
                                        @if ($month['height_percent'] > 0)
                                            <div
                                                class="w-full rounded-sm bg-brand-600 transition-all"
                                                style="height: {{ $month['height_percent'] }}%"
                                                aria-hidden="true"
                                            ></div>
                                        @endif
                                    </div>

                                    <div class="space-y-0.5">
                                        <p class="text-xs font-medium text-gray-800">{{ $month['label'] }}</p>
                                        <p class="text-[11px] text-gray-500">
                                            @if ($month['known_weight_kg'] !== null)
                                                {{ IndonesianFormat::weightKg($month['known_weight_kg']) }}
                                            @elseif ($month['orders_count'] > 0)
                                                Berat blm terdata
                                            @else
                                                —
                                            @endif
                                        </p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <ul class="sr-only">
                        @foreach ($monthlySeries as $month)
                            <li>
                                {{ $month['label'] }}: {{ $month['orders_count'] }} pesanan lunas,
                                nilai {{ IndonesianFormat::rupiah($month['total_amount']) }},
                                estimasi berat {{ $month['known_weight_kg'] !== null ? IndonesianFormat::weightKg($month['known_weight_kg']) : 'belum terdata' }}.
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="py-10 text-center text-sm text-gray-600" dusk="monitoring-monthly-empty">
                        Belum ada transaksi lunas dalam 6 bulan terakhir untuk filter yang dipilih.
                    </p>
                @endif
            </div>
        </section>

        {{-- Transaksi per Tipe Listing --}}
        <section aria-labelledby="monitoring-by-type-heading" class="min-w-0 lg:col-span-5">
            <div class="flex h-full flex-col justify-between rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" dusk="monitoring-by-type">
                <div>
                    <h2 id="monitoring-by-type-heading" class="mb-4 text-base font-semibold text-gray-900">
                        Transaksi per Tipe Listing
                    </h2>

                    <div class="space-y-3">
                        @foreach ($byType as $typeKey => $type)
                            <div
                                class="rounded-lg border border-gray-200/80 bg-gray-50/50 p-3.5"
                                dusk="monitoring-type-{{ $typeKey }}"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span @class([
                                        'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1',
                                        $typeBadgeClasses[$typeKey] ?? 'bg-gray-100 text-gray-800 ring-gray-300',
                                    ])>
                                        {{ $type['label'] }}
                                    </span>
                                    <span class="text-sm font-bold text-gray-900">
                                        {{ number_format($type['orders_count'], 0, ',', '.') }} pesanan
                                    </span>
                                </div>

                                <dl class="mt-2.5 grid grid-cols-3 gap-2 text-xs">
                                    <div>
                                        <dt class="text-gray-500">Unit/Lot</dt>
                                        <dd class="font-semibold text-gray-900">{{ number_format($type['quantity_total'], 0, ',', '.') }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-500">Nilai</dt>
                                        <dd class="font-semibold text-gray-900">{{ IndonesianFormat::rupiah($type['subtotal_amount']) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-500">Berat</dt>
                                        <dd class="font-semibold text-gray-900">
                                            {{ $type['known_weight_kg'] !== null ? IndonesianFormat::weightKg($type['known_weight_kg']) : 'Tidak diketahui' }}
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        @endforeach
                    </div>
                </div>

                <p class="mt-4 text-xs text-gray-500">
                    Pesanan tidak dihitung ganda; berat yang tidak diketahui tidak dianggap 0 kg.
                </p>
            </div>
        </section>
    </div>

    {{-- Tabel Agregat Transaksi Lunas per Wilayah & Hub Komunitas --}}
    <section aria-labelledby="monitoring-region-hub-heading" class="mb-8">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h2 id="monitoring-region-hub-heading" class="text-lg font-semibold text-gray-900">
                    Transaksi Lunas per Wilayah &amp; Hub Komunitas
                </h2>
                <p class="text-xs text-gray-500">
                    Agregat sesuai filter aktif. Pesanan multi-item pada hub yang sama dihitung sebagai 1 pesanan lunas.
                </p>
            </div>
        </div>

        <div
            class="relative overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
            role="region"
            aria-label="Tabel agregat transaksi lunas per wilayah dan hub komunitas"
            tabindex="0"
        >
            <table class="min-w-full divide-y divide-gray-200 text-sm" dusk="monitoring-region-hub-table">
                <caption class="sr-only">
                    Agregat transaksi lunas dikelompokkan berdasarkan wilayah dan hub komunitas.
                </caption>

                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                    <tr>
                        <th scope="col" class="px-4 py-3">Wilayah</th>
                        <th scope="col" class="px-4 py-3">Hub Komunitas</th>
                        <th scope="col" class="px-4 py-3 text-right">Transaksi Lunas</th>
                        <th scope="col" class="px-4 py-3 text-right">Unit / Lot</th>
                        <th scope="col" class="px-4 py-3 text-right">Estimasi Berat</th>
                        <th scope="col" class="px-4 py-3 text-right">Nilai Transaksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200">
                    @forelse ($byHub as $row)
                        <tr>
                            <th scope="row" class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-900">
                                {{ $row['region_name'] }}
                            </th>
                            <td class="whitespace-nowrap px-4 py-3 text-gray-700">
                                {{ $row['hub_name'] }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-gray-900">
                                {{ number_format($row['orders_count'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700">
                                {{ number_format($row['quantity_total'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700">
                                @if ($row['known_weight_kg'] !== null)
                                    {{ IndonesianFormat::weightKg($row['known_weight_kg']) }}
                                @else
                                    <span class="text-gray-500">Tidak diketahui</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-gray-900">
                                {{ IndonesianFormat::rupiah($row['subtotal_amount']) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-gray-600" dusk="monitoring-region-hub-empty">
                                Belum ada transaksi lunas untuk kombinasi filter wilayah dan hub yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Ringkasan Agregat per Wilayah --}}
    <section aria-labelledby="monitoring-region-heading" class="mb-8">
        <h2 id="monitoring-region-heading" class="mb-3 text-lg font-semibold text-gray-900">
            Ringkasan Transaksi Lunas per Wilayah
        </h2>

        <div
            class="relative overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
            role="region"
            aria-label="Tabel ringkasan transaksi lunas per wilayah"
            tabindex="0"
        >
            <table class="min-w-full divide-y divide-gray-200 text-sm" dusk="monitoring-region-table">
                <caption class="sr-only">
                    Ringkasan agregat transaksi lunas per wilayah.
                </caption>

                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                    <tr>
                        <th scope="col" class="px-4 py-3">Wilayah</th>
                        <th scope="col" class="px-4 py-3 text-right">Transaksi Lunas</th>
                        <th scope="col" class="px-4 py-3 text-right">Unit / Lot</th>
                        <th scope="col" class="px-4 py-3 text-right">Estimasi Berat</th>
                        <th scope="col" class="px-4 py-3 text-right">Nilai Transaksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200">
                    @forelse ($byRegion as $row)
                        <tr>
                            <th scope="row" class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-900">
                                {{ $row['region_name'] }}
                            </th>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-gray-900">
                                {{ number_format($row['orders_count'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700">
                                {{ number_format($row['quantity_total'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700">
                                @if ($row['known_weight_kg'] !== null)
                                    {{ IndonesianFormat::weightKg($row['known_weight_kg']) }}
                                @else
                                    <span class="text-gray-500">Tidak diketahui</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-gray-900">
                                {{ IndonesianFormat::rupiah($row['subtotal_amount']) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-gray-600" dusk="monitoring-region-empty">
                                Belum ada transaksi lunas per wilayah untuk filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Baris ringkasan KPI operasional data master --}}
    <section aria-labelledby="operasional-heading" class="mb-6">
        <h2 id="operasional-heading" class="mb-3 text-lg font-semibold text-gray-900">Ikhtisar Data Master &amp; Operasional</h2>

        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" aria-label="Ringkasan indikator operasional">
            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <p class="text-xs font-medium text-gray-500">Data Master Aktif</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">
                    {{ $stats['categories_active'] + $stats['materials_active'] }}
                </p>
                <p class="mt-1 text-xs text-gray-600">
                    {{ $stats['categories_active'] }} kategori &bull; {{ $stats['materials_active'] }} jenis material
                </p>
            </div>

            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <p class="text-xs font-medium text-gray-500">Titik Hub Beroperasi</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $stats['hubs_active'] }}</p>
                <p class="mt-1 text-xs text-gray-600">Siap menerima pengumpulan warga</p>
            </div>

            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <p class="text-xs font-medium text-gray-500">Konten &amp; Referensi</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $stats['reference_prices_total'] }}</p>
                <p class="mt-1 text-xs text-gray-600">
                    entri harga &bull; {{ $stats['guides_published'] }} panduan terbit
                </p>
            </div>

            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <p class="text-xs font-medium text-gray-500">Status Akun Pengguna</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $stats['users_total'] }}</p>
                <p class="mt-1 text-xs">
                    @if ($stats['users_suspended'] > 0)
                        <span class="font-medium text-amber-700">{{ $stats['users_suspended'] }} akun ditangguhkan</span>
                    @else
                        <span class="text-gray-600">Seluruh akun berstatus aktif</span>
                    @endif
                </p>
            </div>
        </div>

        {{-- Kartu ikhtisar per modul --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <a
                href="{{ route('admin.categories.index') }}"
                class="group flex flex-col justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-600"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-100">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6Z" />
                            </svg>
                        </span>
                        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                            {{ $stats['categories_active'] }} aktif
                        </span>
                    </div>
                    <h3 class="mt-4 text-base font-semibold text-gray-900 group-hover:text-brand-700">Kategori</h3>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">
                        Kelola kategori produk nasional dan tipe listing yang berlaku.
                    </p>
                </div>
                <span class="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-brand-700">
                    Buka Kategori <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </span>
            </a>

            <a
                href="{{ route('admin.materials.index') }}"
                class="group flex flex-col justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-600"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-100">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                            </svg>
                        </span>
                        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                            {{ $stats['materials_active'] }} aktif
                        </span>
                    </div>
                    <h3 class="mt-4 text-base font-semibold text-gray-900 group-hover:text-brand-700">Material</h3>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">
                        Kelola jenis material daur ulang untuk listing dan harga acuan.
                    </p>
                </div>
                <span class="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-brand-700">
                    Buka Material <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </span>
            </a>

            <a
                href="{{ route('admin.hubs.index') }}"
                dusk="manage-hubs-link"
                class="group flex flex-col justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-600"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-100">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z" />
                            </svg>
                        </span>
                        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                            {{ $stats['hubs_active'] }} beroperasi
                        </span>
                    </div>
                    <h3 class="mt-4 text-base font-semibold text-gray-900 group-hover:text-brand-700">Hub</h3>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">
                        Kelola data Hub, wilayah, status, dan penugasan pengelolanya.
                    </p>
                </div>
                <span class="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-brand-700">
                    Buka Hub <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </span>
            </a>

            <a
                href="{{ route('admin.reference-prices.index') }}"
                dusk="reference-prices-card"
                class="group flex flex-col justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-600"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-100">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                            </svg>
                        </span>
                        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                            {{ $stats['reference_prices_total'] }} entri
                        </span>
                    </div>
                    <h3 class="mt-4 text-base font-semibold text-gray-900 group-hover:text-brand-700">{{ __('reference-prices.admin.dashboard.title') }}</h3>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">
                        {{ __('reference-prices.admin.dashboard.description') }}
                    </p>
                </div>
                <span class="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-brand-700">
                    {{ __('reference-prices.admin.dashboard.link') }} <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </span>
            </a>

            <a
                href="{{ route('admin.guides.index') }}"
                dusk="manage-guides-link"
                class="group flex flex-col justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-600"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-100">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                            </svg>
                        </span>
                        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                            {{ $stats['guides_published'] }} terbit
                        </span>
                    </div>
                    <h3 class="mt-4 text-base font-semibold text-gray-900 group-hover:text-brand-700">Panduan dan Edukasi</h3>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">
                        Kelola tips, panduan, dan penempatan edukasi untuk pengguna aplikasi.
                    </p>
                </div>
                <span class="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-brand-700">
                    Buka Panduan <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </span>
            </a>

            <a
                href="{{ route('admin.listings.index') }}"
                dusk="listing-moderation-card"
                class="group flex flex-col justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-600"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-100">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                            </svg>
                        </span>
                        <span
                            @class([
                                'rounded-full px-2.5 py-0.5 text-xs font-medium',
                                'bg-amber-50 text-amber-800 ring-1 ring-amber-600/20' => $stats['listings_hidden'] > 0,
                                'bg-gray-100 text-gray-700' => $stats['listings_hidden'] === 0,
                            ])
                            dusk="listing-moderation-hidden-count"
                        >
                            {{ __('listing-moderation.dashboard.hidden_count', ['count' => $stats['listings_hidden']]) }}
                        </span>
                    </div>
                    <h3 class="mt-4 text-base font-semibold text-gray-900 group-hover:text-brand-700">{{ __('listing-moderation.dashboard.title') }}</h3>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">
                        {{ __('listing-moderation.dashboard.description') }}
                    </p>
                </div>
                <span class="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-brand-700">
                    {{ __('listing-moderation.dashboard.link') }} <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </span>
            </a>

            <a
                href="{{ route('admin.users.index') }}"
                dusk="manage-users-link"
                class="group flex flex-col justify-between rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-600"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 ring-1 ring-brand-100">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                            </svg>
                        </span>
                        <div class="flex flex-wrap items-center justify-end gap-1.5">
                            <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                                {{ $stats['users_total'] }} akun
                            </span>
                            @if ($stats['users_suspended'] > 0)
                                <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-800 ring-1 ring-amber-600/20">
                                    {{ $stats['users_suspended'] }} ditangguhkan
                                </span>
                            @endif
                        </div>
                    </div>
                    <h3 class="mt-4 text-base font-semibold text-gray-900 group-hover:text-brand-700">Kelola Akun</h3>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">
                        Tangguhkan atau aktifkan kembali akun pengguna beserta alasannya.
                    </p>
                </div>
                <span class="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-brand-700">
                    Buka Kelola Akun <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </span>
            </a>
        </div>
    </section>
</x-layouts.app>
