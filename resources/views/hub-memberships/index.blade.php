<x-layouts.app :title="__('hub-membership.title', [], 'id')">
    <div class="space-y-6">
        <p class="max-w-3xl text-sm text-gray-600">
            {{ __('hub-membership.description', [], 'id') }}
        </p>

        @if ($user->region_id === null)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900" role="status">
                {{ __('hub-membership.profile_required', [], 'id') }}
                <a href="{{ route('profil.edit') }}" class="font-semibold underline underline-offset-4">
                    Buka profil
                </a>
            </div>
        @elseif ($hubs->isEmpty())
            <div class="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-600">
                {{ __('hub-membership.empty', [], 'id') }}
            </div>
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($hubs as $hub)
                    @php($membership = $hub->memberships->first())
                    <article class="flex h-full flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <h2 class="text-lg font-semibold text-gray-900">{{ $hub->name }}</h2>
                            <span class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700">
                                {{ __('hub.types.' . $hub->type, [], 'id') }}
                            </span>
                        </div>

                        <dl class="mt-4 space-y-3 text-sm">
                            <div>
                                <dt class="font-medium text-gray-500">{{ __('hub.fields.region', [], 'id') }}</dt>
                                <dd class="mt-1 text-gray-900">{{ $hub->region?->name ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-gray-500">{{ __('hub.fields.public_address', [], 'id') }}</dt>
                                <dd class="mt-1 whitespace-pre-line text-gray-900">{{ $hub->public_address }}</dd>
                            </div>
                        </dl>

                        <div class="mt-auto pt-5">
                            @if ($membership)
                                <div class="mb-3 rounded-lg bg-gray-50 p-3 text-sm text-gray-700">
                                    <p class="font-semibold">{{ $membership->status->label() }}</p>
                                    <p class="mt-1 text-xs text-gray-500">
                                        {{ __('hub-membership.requested_at', ['date' => $membership->requested_at->translatedFormat('d M Y H:i')], 'id') }}
                                    </p>
                                    @if ($membership->review_reason)
                                        <p class="mt-2 text-xs text-red-700">
                                            {{ __('hub-membership.review_reason', ['reason' => $membership->review_reason], 'id') }}
                                        </p>
                                    @endif
                                </div>
                            @endif

                            @if (! $membership || $membership->status === \App\Enums\HubMembershipStatus::Rejected)
                                <form method="POST" action="{{ route('hub-memberships.store', $hub) }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="w-full rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                    >
                                        {{ $membership ? __('hub-membership.request_again', [], 'id') : __('hub-membership.request', [], 'id') }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            {{ $hubs->links() }}
        @endif
    </div>
</x-layouts.app>
