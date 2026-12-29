@php
    use App\Enums\ListingType;

    $pillars = [
        [
            'type' => ListingType::Preloved,
            'badge_bg' => 'bg-[#e3f0ff] text-[#1f52c7]',
            'image' => 'images/landing/barang-bekas.webp',
            'description' => 'Perpanjang usia pakai perabot, buku, elektronik, dan perlengkapan harian layak pakai dari warga sekitar.',
            'dusk' => 'pillar-preloved',
        ],
        [
            'type' => ListingType::Recyclable,
            'badge_bg' => 'bg-[#e0f5e8] text-[#127345]',
            'image' => 'images/landing/material-daur-ulang.webp',
            'description' => 'Salurkan plastik PET, kardus, kaca, dan kaleng aluminium terpilah siap olah dalam satuan lot maupun kilogram.',
            'dusk' => 'pillar-recyclable',
        ],
        [
            'type' => ListingType::Upcycle,
            'badge_bg' => 'bg-[#ffedd6] text-[#bf610a]',
            'image' => 'images/landing/produk-upcycle.webp',
            'description' => 'Temukan produk kreatif bernilai tambah hasil daur ulang komunitas dan etalase UMKM pengrajin lokal.',
            'dusk' => 'pillar-upcycle',
        ],
    ];

    $showcaseListings = [
        [
            'type' => ListingType::Preloved,
            'badge' => ListingType::Preloved->label(),
            'badge_bg' => 'bg-[#e3f0ff] text-[#1f52c7]',
            'image' => 'images/landing/sepeda-lipat.webp',
            'title' => 'Sepeda Lipat Bekas',
            'price' => 'Rp850.000',
            'meta' => 'Kondisi baik · Hub Bank Sampah Melati',
        ],
        [
            'type' => ListingType::Recyclable,
            'badge' => ListingType::Recyclable->label(),
            'badge_bg' => 'bg-[#e0f5e8] text-[#127345]',
            'image' => 'images/landing/botol-pet.webp',
            'title' => 'Botol PET Terpilah (lot 25 kg)',
            'price' => 'Rp112.500 / lot',
            'meta' => 'Acuan Rp4.500/kg · Hub Komunitas RW 05',
        ],
        [
            'type' => ListingType::Upcycle,
            'badge' => ListingType::Upcycle->label(),
            'badge_bg' => 'bg-[#ffedd6] text-[#bf610a]',
            'image' => 'images/landing/tas-banner.webp',
            'title' => 'Tas dari Banner Bekas',
            'price' => 'Rp135.000',
            'meta' => 'Etalase Kriya Nusantara',
        ],
        [
            'type' => ListingType::Preloved,
            'badge' => ListingType::Preloved->label(),
            'badge_bg' => 'bg-[#e3f0ff] text-[#1f52c7]',
            'image' => 'images/landing/rak-buku.webp',
            'title' => 'Rak Buku Kayu 4 Susun',
            'price' => 'Rp275.000',
            'meta' => 'Kondisi baik · Hub Komunitas Lestari',
        ],
    ];

    $modules = [
        [
            'title' => 'Hub Komunitas',
            'status' => 'Titik Verifikasi & Penyaluran',
            'description' => 'Warga dapat bergabung dengan Hub Komunitas terdekat untuk memverifikasi kondisi barang bekas dan menyalurkan material daur ulang terpilah.',
        ],
        [
            'title' => 'Harga Acuan Material',
            'status' => 'Transparansi Nilai Material',
            'description' => 'Acuan harga per kilogram untuk plastik PET, kardus, kaca, dan logam membantu penjual serta pengumpul menentukan harga lot yang wajar.',
        ],
        [
            'title' => 'Etalase UMKM & Panduan',
            'status' => 'Edukasi & Kreasi Upcycle',
            'description' => 'Panduan pemilahan material dari rumah serta etalase khusus bagi pengrajin lokal untuk memasarkan produk hasil upcycle.',
        ],
    ];
@endphp

<x-layouts.app>
    <div class="space-y-12 sm:space-y-16">
        {{-- Bagian 1: Hero Section --}}
        <section
            aria-labelledby="hero-heading"
            class="relative isolate overflow-hidden rounded-2xl border border-[#cde7d8] bg-linear-to-br from-[#f6fbef] via-[#eef9f2] to-[#dcf3e7] shadow-xs"
            dusk="landing-hero"
        >
            {{-- Latar pattern dot-grid & lengkung geometris sirkular --}}
            <svg
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10 h-full w-full select-none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <defs>
                    <pattern id="sirkula-hero-dots" width="24" height="24" patternUnits="userSpaceOnUse">
                        <circle cx="2" cy="2" r="1.2" fill="#178c5c" fill-opacity="0.16" />
                    </pattern>
                    <linearGradient id="sirkula-hero-fade" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="white" stop-opacity="0.35" />
                        <stop offset="55%" stop-color="white" stop-opacity="0.85" />
                        <stop offset="100%" stop-color="white" stop-opacity="1" />
                    </linearGradient>
                    <mask id="sirkula-hero-mask">
                        <rect width="100%" height="100%" fill="url(#sirkula-hero-fade)" />
                    </mask>
                </defs>
                <rect width="100%" height="100%" fill="url(#sirkula-hero-dots)" mask="url(#sirkula-hero-mask)" />
                <circle cx="94%" cy="14%" r="170" fill="none" stroke="#178c5c" stroke-opacity="0.11" stroke-width="1.5" stroke-dasharray="6 8" />
                <circle cx="94%" cy="14%" r="115" fill="none" stroke="#178c5c" stroke-opacity="0.14" stroke-width="1.25" />
                <circle cx="6%" cy="98%" r="120" fill="none" stroke="#178c5c" stroke-opacity="0.09" stroke-width="1.25" />
            </svg>

            <div class="relative z-10 grid items-center gap-8 p-6 sm:p-10 lg:grid-cols-12 lg:p-12">
                <div class="lg:col-span-7">
                    <span class="inline-flex items-center rounded-full border border-[#cde7d8] bg-white/85 px-3.5 py-1 text-xs font-semibold text-[#127345]">
                        Pasar Sirkular Berbasis Komunitas Kota &amp; Desa
                    </span>

                    <h1
                        id="hero-heading"
                        class="mt-4 text-2xl font-bold tracking-tight text-[#171c1a] sm:text-4xl"
                    >
                        Ubah Barang Bekas &amp; Material Daur Ulang Menjadi Nilai Baru
                    </h1>

                    <p class="mt-4 text-sm leading-relaxed text-[#445d51] sm:text-base">
                        Barang bekas layak pakai, material daur ulang terpilah, dan produk upcycle dari jejaring warga serta Hub Komunitas di berbagai wilayah Indonesia.
                    </p>

                    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                        <a
                            href="{{ route('catalog.index') }}"
                            dusk="hero-catalog-cta"
                            class="inline-flex items-center justify-center rounded-lg bg-[#178c5c] px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-800"
                        >
                            Jelajahi Katalog
                        </a>

                        @auth
                            <a
                                href="{{ route('dashboard') }}"
                                dusk="hero-dashboard-cta"
                                class="inline-flex items-center justify-center rounded-lg border border-[#e3e8e5] bg-white px-5 py-3 text-sm font-semibold text-[#171c1a] transition hover:bg-gray-50"
                            >
                                Buka Beranda
                            </a>
                        @else
                            <a
                                href="{{ route('register') }}"
                                dusk="hero-register-cta"
                                class="inline-flex items-center justify-center rounded-lg border border-[#178c5c] bg-white px-5 py-3 text-sm font-semibold text-[#178c5c] transition hover:bg-brand-50"
                            >
                                Daftar Sebagai Warga
                            </a>

                            <a
                                href="{{ route('login') }}"
                                dusk="hero-login-cta"
                                class="inline-flex items-center justify-center rounded-lg border border-[#e3e8e5] bg-white px-5 py-3 text-sm font-semibold text-[#171c1a] transition hover:bg-gray-50"
                            >
                                Masuk
                            </a>
                        @endauth
                    </div>
                </div>

                {{-- Elemen vektor sirkular 3 pilar Sirkula --}}
                <div class="hidden lg:col-span-5 lg:flex lg:justify-end" aria-hidden="true">
                    <svg
                        viewBox="0 0 380 340"
                        fill="none"
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-auto w-full max-w-[350px] select-none"
                    >
                        <defs>
                            <radialGradient id="sirkula-orb-glow" cx="50%" cy="50%" r="50%">
                                <stop offset="0%" stop-color="#178c5c" stop-opacity="0.16" />
                                <stop offset="70%" stop-color="#178c5c" stop-opacity="0.05" />
                                <stop offset="100%" stop-color="#178c5c" stop-opacity="0" />
                            </radialGradient>
                            <filter id="sirkula-node-shadow" x="-20%" y="-20%" width="140%" height="140%">
                                <feDropShadow dx="0" dy="6" stdDeviation="8" flood-color="#127345" flood-opacity="0.10" />
                            </filter>
                        </defs>

                        {{-- Soft ambient glow & orbit rings --}}
                        <circle cx="195" cy="170" r="142" fill="url(#sirkula-orb-glow)" />
                        <circle cx="195" cy="170" r="134" stroke="#178c5c" stroke-opacity="0.18" stroke-width="1.25" stroke-dasharray="5 8" />
                        <circle cx="195" cy="170" r="74" stroke="#178c5c" stroke-opacity="0.14" stroke-width="1.25" />

                        {{-- 3 lengkung aliran sirkular searah jarum jam --}}
                        <path d="M 240.6 72.1 A 108 108 0 0 1 302.6 179.4" stroke="#178c5c" stroke-opacity="0.65" stroke-width="2.5" stroke-linecap="round" />
                        <path d="M 297.2 172.8 L 302.6 179.4 L 307.6 172.1" stroke="#178c5c" stroke-opacity="0.65" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" />

                        <path d="M 256.9 258.5 A 108 108 0 0 1 133.1 258.5" stroke="#bf610a" stroke-opacity="0.55" stroke-width="2.5" stroke-linecap="round" />
                        <path d="M 140.4 254.2 L 133.1 258.5 L 139.2 264.5" stroke="#bf610a" stroke-opacity="0.55" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" />

                        <path d="M 87.4 179.4 A 108 108 0 0 1 149.4 72.1" stroke="#1f52c7" stroke-opacity="0.55" stroke-width="2.5" stroke-linecap="round" />
                        <path d="M 141.4 72.9 L 149.4 72.1 L 147.2 80.0" stroke="#1f52c7" stroke-opacity="0.55" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" />

                        {{-- Aksen geometris kecil --}}
                        <circle cx="54" cy="112" r="5" fill="#178c5c" fill-opacity="0.22" />
                        <circle cx="332" cy="118" r="4" fill="#1f52c7" fill-opacity="0.25" />
                        <circle cx="326" cy="276" r="6" fill="#bf610a" fill-opacity="0.22" />
                        <circle cx="72" cy="278" r="4.5" stroke="#178c5c" stroke-opacity="0.35" stroke-width="1.5" />
                        <path d="M 314 58 L 316.5 63.5 L 322 66 L 316.5 68.5 L 314 74 L 311.5 68.5 L 306 66 L 311.5 63.5 Z" fill="#178c5c" fill-opacity="0.32" />
                        <path d="M 62 204 L 63.8 208.2 L 68 210 L 63.8 211.8 L 62 216 L 60.2 211.8 L 56 210 L 60.2 208.2 Z" fill="#127345" fill-opacity="0.25" />

                        {{-- Node Pusat: Emblem Sirkular + Daun --}}
                        <g filter="url(#sirkula-node-shadow)">
                            <circle cx="195" cy="170" r="42" fill="#ffffff" stroke="#cde7d8" stroke-width="1.5" />
                            <circle cx="195" cy="170" r="32" fill="#eef9f2" />
                            {{-- Ikon daun sirkular --}}
                            <path d="M 183 179 C 183 164 195 154 209 155 C 209 169 200 181 183 179 Z" fill="#178c5c" fill-opacity="0.18" stroke="#178c5c" stroke-width="2.2" stroke-linejoin="round" />
                            <path d="M 181 183 C 187 175 194 169 203 163" stroke="#178c5c" stroke-width="2.2" stroke-linecap="round" />
                        </g>

                        {{-- Node 1 (Atas): Material Daur Ulang --}}
                        <g filter="url(#sirkula-node-shadow)">
                            <circle cx="195" cy="62" r="27" fill="#ffffff" stroke="#bde8cf" stroke-width="1.5" />
                            <circle cx="195" cy="62" r="20" fill="#e0f5e8" />
                            <path d="M 195 52 L 201 61 H 197.5 M 203 66 L 198 71 H 191 M 187 66 L 190 58 L 192.5 60" stroke="#127345" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </g>

                        {{-- Node 2 (Kanan Bawah): Produk Upcycle --}}
                        <g filter="url(#sirkula-node-shadow)">
                            <circle cx="288.5" cy="224" r="27" fill="#ffffff" stroke="#fad9b4" stroke-width="1.5" />
                            <circle cx="288.5" cy="224" r="20" fill="#ffedd6" />
                            <path d="M 288.5 213 L 291.2 221.3 L 299.5 224 L 291.2 226.7 L 288.5 235 L 285.8 226.7 L 277.5 224 L 285.8 221.3 Z" stroke="#bf610a" stroke-width="2" stroke-linejoin="round" />
                        </g>

                        {{-- Node 3 (Kiri Bawah): Barang Bekas --}}
                        <g filter="url(#sirkula-node-shadow)">
                            <circle cx="101.5" cy="224" r="27" fill="#ffffff" stroke="#c3dcff" stroke-width="1.5" />
                            <circle cx="101.5" cy="224" r="20" fill="#e3f0ff" />
                            <path d="M 93 220 L 101.5 215.5 L 110 220 V 229.5 L 101.5 234 L 93 229.5 Z" stroke="#1f52c7" stroke-width="2" stroke-linejoin="round" />
                            <path d="M 93 220 L 101.5 224.5 L 110 220 M 101.5 224.5 V 234" stroke="#1f52c7" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        </g>
                    </svg>
                </div>
            </div>
        </section>

        {{-- Bagian 2: Tiga Kategori Listing Utama (Sesuai Badge & Warna Figma) --}}
        <section id="pilar-sirkula" aria-labelledby="pillars-heading" dusk="landing-pillars">
            <div class="mb-6">
                <h2 id="pillars-heading" class="text-xl font-bold text-[#171c1a] sm:text-2xl">
                    Tiga Kategori Utama di Sirkula
                </h2>
                <p class="mt-1 text-sm text-[#6b7570]">
                    Pilih jenis listing sesuai kebutuhan rumah tangga, pengumpulan material komunitas, maupun kreasi daur ulang.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                @foreach ($pillars as $pillar)
                    <article class="flex flex-col overflow-hidden rounded-xl border border-[#e3e8e5] bg-white shadow-2xs">
                        <img
                            src="{{ asset($pillar['image']) }}"
                            alt=""
                            loading="lazy"
                            class="aspect-16/10 w-full object-cover"
                        >
                        <div class="flex-1 p-5">
                            <h3 class="inline-block rounded-md px-2.5 py-1 text-sm font-bold {{ $pillar['badge_bg'] }}">
                                {{ $pillar['type']->label() }}
                            </h3>

                            <p class="mt-2 text-sm leading-relaxed text-[#6b7570]">
                                {{ $pillar['description'] }}
                            </p>
                        </div>

                        <div class="mx-5 border-t border-[#e3e8e5] py-4">
                            <a
                                href="#pratinjau-katalog"
                                dusk="{{ $pillar['dusk'] }}"
                                data-pillar-filter="{{ $pillar['type']->value }}"
                                class="inline-flex items-center text-xs font-semibold text-[#178c5c] hover:underline"
                            >
                                Lihat contoh {{ strtolower($pillar['type']->label()) }} &rarr;
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- Bagian 3: Pratinjau Katalog Sirkula (Sesuai Desain Kartu Figma FR-012) --}}
        <section id="pratinjau-katalog" aria-labelledby="showcase-heading" class="scroll-mt-6" dusk="landing-showcase">
            <div class="mb-6 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 id="showcase-heading" class="text-xl font-bold text-[#171c1a] sm:text-2xl">
                            Pratinjau Katalog Sirkula
                        </h2>
                        <span class="inline-flex items-center rounded-full border border-[#e3e8e5] bg-[#f7faf7] px-2.5 py-0.5 text-xs font-semibold text-[#6b7570]">
                            Contoh
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-[#6b7570]">
                        Contoh tampilan produk terverifikasi dari Hub Komunitas dan Etalase UMKM pada ekosistem Sirkula.
                    </p>
                </div>

                <div class="flex shrink-0 flex-wrap gap-2" role="group" aria-label="Kategori listing">
                    <button
                        type="button"
                        data-showcase-filter="ALL"
                        dusk="showcase-filter-all"
                        aria-pressed="true"
                        class="inline-flex cursor-pointer items-center whitespace-nowrap rounded-full border border-[#178c5c] bg-[#178c5c] px-4 py-1.5 text-xs font-semibold text-white transition"
                    >
                        Semua
                    </button>
                    <button
                        type="button"
                        data-showcase-filter="{{ ListingType::Preloved->value }}"
                        dusk="showcase-filter-preloved"
                        aria-pressed="false"
                        class="inline-flex cursor-pointer items-center whitespace-nowrap rounded-full border border-[#e3e8e5] bg-white px-4 py-1.5 text-xs font-semibold text-[#171c1a] transition hover:border-[#178c5c]"
                    >
                        Barang Bekas
                    </button>
                    <button
                        type="button"
                        data-showcase-filter="{{ ListingType::Recyclable->value }}"
                        dusk="showcase-filter-recyclable"
                        aria-pressed="false"
                        class="inline-flex cursor-pointer items-center whitespace-nowrap rounded-full border border-[#e3e8e5] bg-white px-4 py-1.5 text-xs font-semibold text-[#171c1a] transition hover:border-[#178c5c]"
                    >
                        Material Daur Ulang
                    </button>
                    <button
                        type="button"
                        data-showcase-filter="{{ ListingType::Upcycle->value }}"
                        dusk="showcase-filter-upcycle"
                        aria-pressed="false"
                        class="inline-flex cursor-pointer items-center whitespace-nowrap rounded-full border border-[#e3e8e5] bg-white px-4 py-1.5 text-xs font-semibold text-[#171c1a] transition hover:border-[#178c5c]"
                    >
                        Produk Upcycle
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($showcaseListings as $item)
                    <article
                        data-showcase-card="{{ $item['type']->value }}"
                        class="flex flex-col overflow-hidden rounded-xl border border-[#e3e8e5] bg-white"
                    >
                        <img
                            src="{{ asset($item['image']) }}"
                            alt="{{ $item['title'] }}"
                            loading="lazy"
                            class="aspect-4/3 w-full object-cover"
                        >

                        <div class="flex flex-1 flex-col gap-2 p-3.5">
                            <div class="flex flex-wrap items-center justify-between gap-1.5">
                                <span class="inline-block rounded-md px-2.5 py-1 text-[11px] font-semibold {{ $item['badge_bg'] }}">
                                    {{ $item['badge'] }}
                                </span>
                                <span class="inline-block rounded-md border border-[#e3e8e5] bg-[#f7faf7] px-2 py-0.5 text-[10px] font-semibold text-[#6b7570]">
                                    Contoh
                                </span>
                            </div>

                            <h3 class="text-[15px] font-semibold text-[#171c1a]">
                                {{ $item['title'] }}
                            </h3>

                            <p class="text-base font-bold text-[#178c5c]">
                                {{ $item['price'] }}
                            </p>

                            <p class="mt-auto text-xs text-[#6b7570]">
                                {{ $item['meta'] }}
                            </p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- Bagian 4: Ekosistem & Modul Sirkula --}}
        <section
            id="ekosistem-sirkula"
            aria-labelledby="ecosystem-heading"
            class="rounded-2xl border border-[#e3e8e5] bg-white p-6 sm:p-8"
            dusk="landing-ecosystem"
        >
            <div class="mb-6">
                <h2 id="ecosystem-heading" class="text-xl font-bold text-[#171c1a] sm:text-2xl">
                    Ekosistem Komunitas Kota &amp; Desa
                </h2>
                <p class="mt-1 text-sm text-[#6b7570]">
                    Fitur terpadu yang menghubungkan warga, pengelola hub, dan pelaku UMKM daur ulang.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                @foreach ($modules as $mod)
                    <div class="rounded-xl border border-[#e3e8e5] bg-[#f7faf7] p-5">
                        <span class="text-xs font-semibold text-[#178c5c]">
                            {{ $mod['status'] }}
                        </span>
                        <h3 class="mt-1.5 text-base font-bold text-[#171c1a]">
                            {{ $mod['title'] }}
                        </h3>
                        <p class="mt-2 text-sm leading-relaxed text-[#6b7570]">
                            {{ $mod['description'] }}
                        </p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Bagian 5: Bottom Call-to-Action --}}
        <section
            aria-labelledby="cta-heading"
            class="rounded-2xl bg-[#178c5c] p-6 text-white sm:p-10"
            dusk="landing-bottom-cta"
        >
            <div class="flex flex-col items-start justify-between gap-6 lg:flex-row lg:items-center">
                <div class="max-w-2xl">
                    <h2 id="cta-heading" class="text-xl font-bold sm:text-2xl">
                        Siap Berkontribusi dalam Ekonomi Sirkular?
                    </h2>
                    <p class="mt-2 text-sm leading-relaxed text-brand-50 sm:text-base">
                        Daftarkan akun warga Anda untuk mulai menjual barang bekas layak pakai, menyalurkan material terpilah, atau berbelanja produk sirkular.
                    </p>
                </div>

                <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                    @auth
                        <a
                            href="{{ route('dashboard') }}"
                            dusk="bottom-dashboard-cta"
                            class="inline-flex items-center justify-center rounded-lg bg-white px-5 py-3 text-sm font-semibold text-[#178c5c] transition hover:bg-brand-50"
                        >
                            Ke Beranda Warga
                        </a>
                    @else
                        <a
                            href="{{ route('register') }}"
                            dusk="bottom-register-cta"
                            class="inline-flex items-center justify-center rounded-lg bg-white px-5 py-3 text-sm font-semibold text-[#178c5c] transition hover:bg-brand-50"
                        >
                            Buat Akun Gratis
                        </a>

                        <a
                            href="{{ route('login') }}"
                            dusk="bottom-login-cta"
                            class="inline-flex items-center justify-center rounded-lg border border-white/80 px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-700"
                        >
                            Masuk ke Akun
                        </a>
                    @endauth
                </div>
            </div>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const filterButtons = document.querySelectorAll('[data-showcase-filter]');
            const showcaseCards = document.querySelectorAll('[data-showcase-card]');
            const pillarLinks = document.querySelectorAll('[data-pillar-filter]');

            const activeClasses = ['border-[#178c5c]', 'bg-[#178c5c]', 'text-white'];
            const inactiveClasses = ['border-[#e3e8e5]', 'bg-white', 'text-[#171c1a]', 'hover:border-[#178c5c]'];

            function applyShowcaseFilter(selectedType) {
                filterButtons.forEach((btn) => {
                    const isActive = btn.dataset.showcaseFilter === selectedType;
                    btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');

                    if (isActive) {
                        btn.classList.remove(...inactiveClasses);
                        btn.classList.add(...activeClasses);
                    } else {
                        btn.classList.remove(...activeClasses);
                        btn.classList.add(...inactiveClasses);
                    }
                });

                showcaseCards.forEach((card) => {
                    const match = selectedType === 'ALL' || card.dataset.showcaseCard === selectedType;
                    card.classList.toggle('hidden', !match);
                });
            }

            filterButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    applyShowcaseFilter(btn.dataset.showcaseFilter);
                });
            });

            pillarLinks.forEach((link) => {
                link.addEventListener('click', () => {
                    applyShowcaseFilter(link.dataset.pillarFilter);
                });
            });
        });
    </script>
</x-layouts.app>
