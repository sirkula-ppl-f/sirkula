@props(['title' => null, 'pageTitle' => null])

@php
    $user = auth()->user();
    $isAdmin = $user?->isAdmin() ?? false;
    $isAdminPanel = $isAdmin && request()->routeIs('admin.*', 'manager.listing-verification.*');

    // Tautan umum untuk tampilan warga. Menu transaksi pribadi warga (mis. Keranjang) disembunyikan bagi Admin.
    // Key opsional: 'active' (pola routeIs untuk status aktif, bawaan 'route'), 'dusk', dan 'icon'.
    $links = [];
    $accountLinks = [];
    $actions = [];
    $adminSections = [];

    if ($user) {
        $links[] = ['label' => 'Beranda', 'route' => 'dashboard'];
        $links[] = ['label' => 'Katalog', 'route' => 'catalog.index', 'active' => 'catalog.*', 'dusk' => 'nav-catalog'];
        $links[] = ['label' => 'Panduan', 'route' => 'guides.index', 'active' => 'guides.*', 'dusk' => 'nav-guides-public'];
        $links[] = ['label' => __('hub.directory.nav', [], 'id'), 'route' => 'hubs.index', 'active' => 'hubs.*', 'dusk' => 'nav-hubs-directory'];

        if (! $isAdmin) {
            $accountLinks[] = ['label' => 'Listing Saya', 'route' => 'listings.index', 'active' => 'listings.*'];
            $actions[] = ['label' => 'Keranjang', 'route' => 'cart.index', 'active' => 'cart.*', 'dusk' => 'nav-cart'];
            $accountLinks[] = ['label' => 'Riwayat Pembelian', 'route' => 'orders.buyer.index', 'active' => 'orders.buyer.*', 'dusk' => 'nav-buyer-orders'];
            $accountLinks[] = ['label' => 'Riwayat Penjualan', 'route' => 'orders.seller.index', 'active' => 'orders.seller.*', 'dusk' => 'nav-seller-orders'];
            $accountLinks[] = ['label' => __('hub-membership.nav', [], 'id'), 'route' => 'hub-memberships.index', 'active' => 'hub-memberships.*', 'dusk' => 'nav-hub-memberships'];

            if ($user->hubAssignments()->active()->whereHas('hub', fn ($query) => $query->active())->exists()) {
                $accountLinks[] = ['label' => __('hub-membership.manager_nav', [], 'id'), 'route' => 'manager.hub-memberships.index', 'active' => 'manager.hub-memberships.*', 'dusk' => 'nav-manager-hub-memberships'];
                $accountLinks[] = ['label' => __('listing-verification.nav', [], 'id'), 'route' => 'manager.listing-verification.index', 'active' => 'manager.listing-verification.*', 'dusk' => 'nav-listing-verification'];
            }
        }
        $accountLinks[] = ['label' => 'Profil', 'route' => 'profil.index', 'active' => 'profil.*', 'dusk' => 'nav-profil'];
        if ($isAdmin) {
            // Admin sebagai peninjau cadangan verifikasi listing (FR-011).
            $accountLinks[] = ['label' => __('listing-verification.nav', [], 'id'), 'route' => 'manager.listing-verification.index', 'active' => 'manager.listing-verification.*', 'dusk' => 'nav-listing-verification'];
        }
        $accountLinks[] = ['label' => 'Aktivitas Sirkular', 'route' => 'circular-activity.index', 'active' => 'circular-activity.*', 'dusk' => 'nav-circular-activity'];
        $links[] = ['label' => __('reference-prices.nav.public'), 'route' => 'reference-prices.index', 'active' => 'reference-prices.*', 'dusk' => 'nav-reference-prices'];
        $actions[] = ['label' => 'Notifikasi', 'route' => 'notifications.index', 'active' => 'notifications.*', 'dusk' => 'nav-notifications', 'badge' => $unreadNotificationCount ?? 0];

        if ($isAdmin) {
            $adminSections = [
                [
                    'heading' => 'Utama',
                    'items' => [
                        ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'home'],
                    ],
                ],
                [
                    'heading' => 'Data Master',
                    'items' => [
                        ['label' => __('master-data.categories.nav'), 'route' => 'admin.categories.index', 'active' => 'admin.categories.*', 'dusk' => 'nav-categories', 'icon' => 'tag'],
                        ['label' => __('master-data.materials.nav'), 'route' => 'admin.materials.index', 'active' => 'admin.materials.*', 'dusk' => 'nav-materials', 'icon' => 'cube'],
                        ['label' => 'Hub', 'route' => 'admin.hubs.index', 'active' => 'admin.hubs.*', 'dusk' => 'nav-hubs', 'icon' => 'building'],
                    ],
                ],
                [
                    'heading' => 'Konten & Referensi',
                    'items' => [
                        ['label' => __('reference-prices.nav.admin'), 'route' => 'admin.reference-prices.index', 'active' => 'admin.reference-prices.*', 'dusk' => 'nav-admin-reference-prices', 'icon' => 'chart'],
                        ['label' => 'Panduan & Edukasi', 'route' => 'admin.guides.index', 'active' => 'admin.guides.*', 'dusk' => 'nav-guides', 'icon' => 'book'],
                    ],
                ],
                [
                    'heading' => __('listing-moderation.nav.section'),
                    'items' => [
                        ['label' => __('listing-moderation.nav.admin'), 'route' => 'admin.listings.index', 'active' => 'admin.listings.*', 'dusk' => 'nav-admin-listings', 'icon' => 'shield'],
                        ['label' => __('listing-verification.nav', [], 'id'), 'route' => 'manager.listing-verification.index', 'active' => 'manager.listing-verification.*', 'dusk' => 'nav-admin-listing-verification', 'icon' => 'shield'],
                    ],
                ],
                [
                    'heading' => 'Pengguna',
                    'items' => [
                        ['label' => 'Kelola Akun', 'route' => 'admin.users.index', 'active' => 'admin.users.*', 'dusk' => 'nav-users', 'icon' => 'users'],
                        ['label' => 'Log Audit', 'route' => 'admin.audit-logs.index', 'active' => 'admin.audit-logs.*', 'dusk' => 'nav-audit-logs', 'icon' => 'clipboard'],
                    ],
                ],
            ];
        }
    }
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => $pageTitle ?? $title])
    </head>
    <body class="min-h-screen bg-gray-50 font-sans text-gray-900 antialiased">
        <a href="#konten" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-3 focus:py-2 focus:shadow">
            Lewati ke konten utama
        </a>

        @if ($isAdminPanel)
            {{-- Layout Sidebar Penuh untuk Admin saat berada di halaman /admin* --}}
            <header
                dusk="admin-sidebar"
                class="border-b border-gray-200 bg-white md:fixed md:inset-y-0 md:left-0 md:z-40 md:flex md:w-64 md:flex-col md:border-b-0 md:border-r md:border-gray-200/90 md:bg-white"
            >
                <nav
                    aria-label="Navigasi utama"
                    class="flex flex-wrap items-center justify-between px-4 py-3 md:h-full md:flex-col md:flex-nowrap md:items-stretch md:justify-start md:overflow-y-auto md:px-4 md:py-5"
                >
                    {{-- Judul / Brand Sirkula di puncak Sidebar --}}
                    <div class="flex items-center justify-between md:px-1">
                        <a
                            href="{{ url('/') }}"
                            dusk="nav-brand"
                            class="inline-flex items-center gap-2.5 text-xl font-bold tracking-tight text-gray-900"
                        >
                            <img
                                src="{{ asset('images/sirkula-icon.png') }}"
                                alt=""
                                width="28"
                                height="28"
                                class="h-7 w-7 shrink-0 object-contain"
                                aria-hidden="true"
                            >
                            <span>{{ config('app.name') }}</span>
                        </a>
                    </div>

                    {{-- Tombol buka/tutup menu seluler (muncul saat JS aktif di layar < md) --}}
                    <button
                        type="button"
                        hidden
                        data-nav-toggle
                        aria-controls="nav-menu-panel"
                        aria-expanded="false"
                        dusk="nav-toggle"
                        class="ms-auto inline-flex items-center justify-center rounded-md border border-gray-300 bg-white p-2 text-gray-700 hover:bg-gray-50 md:hidden"
                    >
                        <span class="sr-only" data-nav-toggle-label>Buka menu navigasi</span>
                        <svg data-nav-icon-open class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                        <svg data-nav-icon-close class="hidden h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>

                    <div
                        id="nav-menu-panel"
                        dusk="nav-menu-panel"
                        class="w-full max-md:mt-3 max-md:border-t max-md:border-gray-100 max-md:pt-3 md:mt-4 md:flex md:flex-1 md:flex-col"
                    >
                        {{-- Kartu Workspace / Konteks Role dengan pintasan Beralih ke tampilan warga --}}
                        <div class="mb-5 rounded-2xl border border-gray-200/90 bg-gray-50/70 p-1.5 shadow-2xs">
                            <div class="flex items-center justify-between px-2.5 py-2">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-900 text-xs font-bold text-white">
                                        A
                                    </span>
                                    <span class="truncate text-sm font-semibold text-gray-900">Panel Admin</span>
                                </div>
                                <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-[10px] font-semibold text-brand-700 ring-1 ring-brand-600/20">
                                    Aktif
                                </span>
                            </div>

                            <div class="mx-2 my-1 border-t border-gray-200/80"></div>

                            <a
                                href="{{ route('dashboard') }}"
                                dusk="switch-to-warga"
                                class="flex items-center justify-between gap-2 rounded-xl px-2.5 py-2 text-xs font-medium text-gray-600 transition hover:bg-gray-100 hover:text-gray-900"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <svg class="h-3.5 w-3.5 shrink-0 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                    </svg>
                                    <span class="truncate">Beralih ke tampilan warga</span>
                                </span>
                                <svg class="h-3.5 w-3.5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                </svg>
                            </a>
                        </div>

                        {{-- Grup Menu Pengelolaan Admin --}}
                        <div class="space-y-5">
                            @foreach ($adminSections as $section)
                                <div>
                                    <p class="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-wider text-gray-400">
                                        {{ $section['heading'] }}
                                    </p>
                                    <ul class="space-y-0.5 text-sm font-medium">
                                        @foreach ($section['items'] as $link)
                                            @php($isCurrent = request()->routeIs($link['active'] ?? $link['route']))
                                            <li>
                                                <a
                                                    href="{{ route($link['route']) }}"
                                                    @class([
                                                        'flex items-center gap-3 rounded-xl px-3 py-2 transition',
                                                        'bg-gray-100 font-semibold text-gray-900' => $isCurrent,
                                                        'text-gray-600 hover:bg-gray-100/70 hover:text-gray-900' => ! $isCurrent,
                                                    ])
                                                    @if ($isCurrent) aria-current="page" @endif
                                                    @isset($link['dusk']) dusk="{{ $link['dusk'] }}" @endisset
                                                >
                                                    @switch($link['icon'] ?? null)
                                                        @case('home')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                                                            </svg>
                                                            @break
                                                        @case('tag')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z" />
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6Z" />
                                                            </svg>
                                                            @break
                                                        @case('cube')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                                                            </svg>
                                                            @break
                                                        @case('building')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Z" />
                                                            </svg>
                                                            @break
                                                        @case('chart')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                                            </svg>
                                                            @break
                                                        @case('book')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                                                            </svg>
                                                            @break
                                                        @case('shield')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                                                            </svg>
                                                            @break
                                                        @case('users')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                                            </svg>
                                                            @break
                                                        @case('clipboard')
                                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z" />
                                                            </svg>
                                                            @break
                                                    @endswitch
                                                    <span class="truncate">{{ $link['label'] }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>

                        {{-- Bagian bawah Sidebar: Profil Akun & Tombol Keluar --}}
                        <div class="mt-6 flex items-center justify-between gap-2 border-t border-gray-200/80 pt-4 text-sm md:mt-auto">
                            <div class="flex min-w-0 items-center gap-2.5 px-1">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-100 text-xs font-semibold text-brand-800">
                                    {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                                </span>
                                <span class="max-w-28 truncate font-medium text-gray-700" dusk="nav-user-name">{{ $user->name }}</span>
                            </div>

                            {{-- Logout hanya lewat POST + CSRF --}}
                            <form method="POST" action="{{ route('logout') }}" data-submit-once>
                                @csrf
                                <button
                                    type="submit"
                                    class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50 disabled:opacity-60"
                                    dusk="logout-button"
                                >
                                    Keluar
                                </button>
                            </form>
                        </div>
                    </div>
                </nav>
            </header>
        @else
            {{-- Navbar Horizontal Standar untuk Warga dan Tamu --}}
            <header class="border-b border-gray-200 bg-white">
                <nav aria-label="Navigasi utama" class="mx-auto flex max-w-6xl flex-wrap lg:flex-nowrap items-center gap-x-6 gap-y-3 px-4 py-3">
                    <a
                        href="{{ url('/') }}"
                        dusk="nav-brand"
                        class="inline-flex items-center gap-2 text-lg font-semibold text-brand-700"
                    >
                        <img
                            src="{{ asset('images/sirkula-icon.png') }}"
                            alt=""
                            width="28"
                            height="28"
                            class="h-7 w-7 shrink-0 object-contain"
                            aria-hidden="true"
                        >
                        <span>{{ config('app.name') }}</span>
                    </a>

                    {{-- Tombol buka/tutup menu seluler (muncul saat JS aktif di layar < lg) --}}
                    <button
                        type="button"
                        hidden
                        data-nav-toggle
                        data-horizontal
                        aria-controls="nav-menu-panel"
                        aria-expanded="false"
                        dusk="nav-toggle"
                        class="ms-auto inline-flex items-center justify-center rounded-md border border-gray-300 bg-white p-2 text-gray-700 hover:bg-gray-50 lg:hidden"
                    >
                        <span class="sr-only" data-nav-toggle-label>Buka menu navigasi</span>
                        <svg data-nav-icon-open class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                        <svg data-nav-icon-close class="hidden h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>

                    <div
                        id="nav-menu-panel"
                        dusk="nav-menu-panel"
                        class="w-full max-lg:border-t max-lg:border-gray-100 max-lg:pt-2 lg:flex lg:w-auto lg:flex-1 lg:items-center lg:justify-between lg:gap-x-6"
                    >
                        <ul class="flex flex-col gap-y-1 text-sm font-medium lg:flex-row lg:whitespace-nowrap lg:items-center lg:gap-x-1 lg:gap-y-2">
                            @auth
                                @foreach ($links as $link)
                                    @php($isCurrent = request()->routeIs($link['active'] ?? $link['route']))
                                    <li>
                                        <a
                                            href="{{ route($link['route']) }}"
                                            @class([
                                                'block rounded-lg px-3 py-2 transition-colors',
                                                'bg-brand-50 text-brand-700 font-semibold' => $isCurrent,
                                                'text-gray-700 hover:bg-gray-50 hover:text-brand-700' => ! $isCurrent,
                                            ])
                                            @if ($isCurrent) aria-current="page" @endif
                                            @isset($link['dusk']) dusk="{{ $link['dusk'] }}" @endisset
                                        >
                                            {{ $link['label'] }}
                                        </a>
                                    </li>
                                @endforeach
                            @else
                                <li>
                                    <a
                                        href="{{ route('catalog.index') }}"
                                        @class([
                                            'block rounded-lg px-3 py-2 transition-colors',
                                            'bg-brand-50 text-brand-700 font-semibold' => request()->routeIs('catalog.*'),
                                            'text-gray-700 hover:bg-gray-50 hover:text-brand-700' => ! request()->routeIs('catalog.*'),
                                        ])
                                        @if (request()->routeIs('catalog.*')) aria-current="page" @endif
                                        dusk="nav-catalog"
                                    >
                                        Katalog
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href="{{ route('reference-prices.index') }}"
                                        @class([
                                            'block rounded-lg px-3 py-2 transition-colors',
                                            'bg-brand-50 text-brand-700 font-semibold' => request()->routeIs('reference-prices.*'),
                                            'text-gray-700 hover:bg-gray-50 hover:text-brand-700' => ! request()->routeIs('reference-prices.*'),
                                        ])
                                        @if (request()->routeIs('reference-prices.*')) aria-current="page" @endif
                                        dusk="nav-reference-prices"
                                    >
                                        {{ __('reference-prices.nav.public') }}
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href="{{ route('guides.index') }}"
                                        @class([
                                            'block rounded-lg px-3 py-2 transition-colors',
                                            'bg-brand-50 text-brand-700 font-semibold' => request()->routeIs('guides.*'),
                                            'text-gray-700 hover:bg-gray-50 hover:text-brand-700' => ! request()->routeIs('guides.*'),
                                        ])
                                        @if (request()->routeIs('guides.*')) aria-current="page" @endif
                                        dusk="nav-guides-public"
                                    >
                                        Panduan
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href="{{ route('hubs.index') }}"
                                        @class([
                                            'block rounded-lg px-3 py-2 transition-colors',
                                            'bg-brand-50 text-brand-700 font-semibold' => request()->routeIs('hubs.*'),
                                            'text-gray-700 hover:bg-gray-50 hover:text-brand-700' => ! request()->routeIs('hubs.*'),
                                        ])
                                        @if (request()->routeIs('hubs.*')) aria-current="page" @endif
                                        dusk="nav-hubs-directory"
                                    >
                                        {{ __('hub.directory.nav', [], 'id') }}
                                    </a>
                                </li>
                            @endauth
                        </ul>

                        @auth
                            <div class="mt-2 flex flex-col gap-1 border-t border-gray-100 pt-2 text-sm font-medium lg:ms-auto lg:mt-0 lg:flex-row lg:items-center lg:border-0 lg:pt-0">
                                @foreach ($actions as $action)
                                    @php($current = request()->routeIs($action['active']))
                                    <a href="{{ route($action['route']) }}" title="{{ $action['label'] }}"
                                        dusk="{{ $action['dusk'] }}"
                                        @if ($current) aria-current="page" @endif
                                        @class([
                                            'relative flex items-center gap-3 rounded-lg px-3 py-2 lg:size-10 lg:justify-center lg:p-0',
                                            'bg-brand-50 text-brand-700' => $current,
                                            'text-gray-700 hover:bg-gray-50 hover:text-brand-700' => ! $current,
                                        ])>
                                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                                            @if ($action['route'] === 'cart.index')
                                                <path d="M2 3h3l3 13h11l3-9H6M10 20a1 1 0 1 1-2 0 1 1 0 0 1 2 0m10 0a1 1 0 1 1-2 0 1 1 0 0 1 2 0"/>
                                            @else
                                                <path d="M18 9a6 6 0 0 0-12 0c0 5-3 6-3 8h18c0-2-3-3-3-8M10 20a2.4 2.4 0 0 0 4 0"/>
                                            @endif
                                        </svg>
                                        <span class="lg:sr-only">{{ $action['label'] }}</span>
                                        @if (($action['badge'] ?? 0) > 0)
                                            <span class="rounded-full bg-brand-700 px-1.5 text-xs text-white lg:absolute lg:-top-1 lg:-right-1"
                                                aria-label="{{ $action['badge'] }} notifikasi belum dibaca">{{ $action['badge'] > 99 ? '99+' : $action['badge'] }}</span>
                                        @endif
                                    </a>
                                @endforeach
                                @if ($isAdmin)
                                    <a
                                        href="{{ route('admin.dashboard') }}"
                                        dusk="switch-to-admin"
                                        class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 bg-gray-50 px-3 py-1.5 text-xs font-semibold text-gray-800 shadow-2xs transition hover:bg-gray-100"
                                    >
                                        <span class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-gray-900 text-[9px] font-bold text-white">
                                            A
                                        </span>
                                        <span>Panel Admin</span>
                                        <svg class="h-3.5 w-3.5 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                        </svg>
                                    </a>
                                @endif

                                <details data-account-menu class="group relative mt-2 border-t border-gray-100 pt-2 lg:mt-0 lg:ms-3 lg:border-t-0 lg:border-s lg:ps-4 lg:pt-0">
                                    <summary dusk="nav-account" class="flex cursor-pointer list-none items-center gap-2 rounded-full p-1 pe-3 text-gray-800 hover:bg-gray-50 group-open:bg-brand-50 [&::-webkit-details-marker]:hidden">
                                        <span aria-hidden="true" class="grid size-8 place-items-center rounded-full bg-brand-100 font-semibold text-brand-800">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                                        <span class="max-w-40 truncate lg:max-w-24" dusk="nav-user-name">{{ $user->name }}</span>
                                        <svg class="ms-auto size-4 text-gray-500 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
                                    </summary>
                                    <div class="mt-2 bg-white p-2 lg:absolute lg:right-0 lg:z-50 lg:w-64 lg:rounded-xl lg:border lg:border-gray-200 lg:shadow-lg">
                                        @foreach ($accountLinks as $link)
                                            @php($current = request()->routeIs($link['active']))
                                            <a href="{{ route($link['route']) }}"
                                                @isset($link['dusk']) dusk="{{ $link['dusk'] }}" @endisset
                                                @if ($current) aria-current="page" @endif
                                                class="block rounded-lg px-3 py-2.5 {{ $current ? 'bg-brand-50 text-brand-700' : 'text-gray-700 hover:bg-gray-50' }}">
                                                {{ $link['label'] }}
                                            </a>
                                        @endforeach
                                        <form method="POST" action="{{ route('logout') }}" data-submit-once class="mt-1 border-t border-gray-100 pt-1">
                                            @csrf
                                            <button type="submit" dusk="logout-button" class="w-full rounded-lg px-3 py-2.5 text-start text-red-700 hover:bg-red-50 disabled:opacity-60">Keluar</button>
                                        </form>
                                    </div>
                                </details>
                            </div>
                        @else
                            <div class="mt-3 flex items-center gap-3 border-t border-gray-100 pt-3 text-sm lg:ms-auto lg:mt-0 lg:border-t-0 lg:pt-0">
                                <a href="{{ route('login') }}" class="font-medium text-gray-700 hover:text-brand-700">
                                    Masuk
                                </a>
                                <a href="{{ route('register') }}" class="rounded-md bg-brand-700 px-3 py-1.5 font-medium text-white hover:opacity-90">
                                    Daftar
                                </a>
                            </div>
                        @endauth
                    </div>
                </nav>
            </header>
        @endif

        <div @class(['md:pl-64' => $isAdminPanel])>
            <main id="konten" @class(['mx-auto px-4 py-8', 'max-w-7xl' => $isAdminPanel, 'max-w-6xl' => ! $isAdminPanel])>
                <x-alert class="mb-6" />

                @if ($title)
                    <h1 class="mb-6 text-2xl font-semibold">{{ $title }}</h1>
                @endif

                {{ $slot }}
            </main>
        </div>
    </body>
</html>
