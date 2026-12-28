<x-layouts.app title="Panduan SIRKULA">
    <div class="max-w-4xl mx-auto px-4 py-8 space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Panduan & Edukasi SIRKULA</h1>
            <p class="text-sm text-gray-600 mt-1">
                Kumpulan panduan lengkap untuk menggunakan SIRKULA secara aman dan optimal.
            </p>
        </div>

        @if ($guides->isEmpty())
            <div class="bg-white border border-gray-200 rounded-lg p-6 text-center text-sm text-gray-500">
                Belum ada panduan yang dipublikasikan.
            </div>
        @else
            <div class="space-y-4">
                @foreach ($guides as $guide)
                    <article class="bg-white border border-gray-200 rounded-xl p-6 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-lg font-semibold text-gray-900">{{ $guide->title }}</h2>
                            @if ($guide->placement)
                                <span class="text-xs px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-medium">
                                    {{ $guide->placement }}
                                </span>
                            @endif
                        </div>
                        <div class="text-sm text-gray-700 leading-relaxed">
                            {!! nl2br(e($guide->content)) !!}
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.app>
