<x-layouts.app title="Notifikasi">
    <div class="max-w-7xl w-full mx-auto px-6 lg:px-12 pt-8 pb-16">

        <div class="mb-4">
            <a class="inline-flex items-center text-sm font-semibold text-brand-600 hover:text-brand-700 transition-colors"
               href="{{ route('profil.edit') }}">
                &larr; Kembali ke Profil Publik
            </a>
        </div>

        <h1 class="text-3xl font-bold text-gray-900">Notifikasi</h1>
        <p class="mt-1 text-gray-500">Keputusan keanggotaan, verifikasi listing, dan status pembayaran</p>

        {{-- Filter --}}
        <div class="mt-5 flex items-center gap-2">
            <a href="{{ route('notifications.index') }}"
               class="px-4 py-1.5 rounded-full text-sm font-semibold border
                      {{ $filter === 'unread' ? 'bg-white text-gray-900 border-gray-200' : 'bg-brand-600 text-white border-brand-600' }}">
                Semua
            </a>
            <a href="{{ route('notifications.index', ['filter' => 'unread']) }}"
               class="px-4 py-1.5 rounded-full text-sm font-semibold border
                      {{ $filter === 'unread' ? 'bg-brand-600 text-white border-brand-600' : 'bg-white text-gray-900 border-gray-200' }}">
                Belum dibaca ({{ $unreadCount }})
            </a>

            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}" class="ml-auto">
                    @csrf
                    <button type="submit" class="text-sm font-semibold text-brand-600 hover:text-brand-700">
                        Tandai semua dibaca
                    </button>
                </form>
            @endif
        </div>

        {{-- Daftar --}}
        <div class="mt-5 space-y-3">
            @forelse ($notifications as $n)
                <a href="{{ route('notifications.read', $n->id) }}"
                   class="flex items-start justify-between gap-4 bg-white border border-gray-200 rounded-xl px-5 py-4 hover:shadow-sm transition">
                    <div class="flex gap-3">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $n->read_at ? 'bg-gray-200' : 'bg-brand-600' }}"></span>
                        <div>
                            <p class="font-semibold text-sm text-gray-900">{{ $n->data['title'] ?? '-' }}</p>
                            <p class="text-sm text-gray-500">{{ $n->data['message'] ?? '' }}</p>
                        </div>
                    </div>
                    <span class="text-xs text-gray-500 whitespace-nowrap">
                        {{ $n->created_at->locale('id')->diffForHumans() }}
                    </span>
                </a>
            @empty
                <p class="text-center text-gray-500 py-10">
                    {{ $filter === 'unread' ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi.' }}
                </p>
            @endforelse
        </div>

        <div class="mt-6">{{ $notifications->links() }}</div>
    </div>
</x-layouts.app>