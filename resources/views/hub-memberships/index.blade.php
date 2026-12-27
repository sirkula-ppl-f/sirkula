<x-layouts.app :title="__('hub-membership.title', [], 'id')">
    <div class="space-y-6">
        <p class="max-w-3xl text-sm text-gray-600">
            {{ __('hub-membership.description', [], 'id') }}
        </p>

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($myMemberships->isNotEmpty())
            <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm" aria-labelledby="my-memberships-heading">
                <h2 id="my-memberships-heading" class="text-base font-semibold text-gray-900">
                    {{ __('hub-membership.my_section', [], 'id') }}
                </h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($myMemberships as $membership)
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5 text-sm">
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-semibold text-gray-900">{{ $membership->hub?->name ?? '-' }}</p>
                                <span @class([
                                    'shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold',
                                    'bg-amber-100 text-amber-800' => $membership->status === \App\Enums\HubMembershipStatus::Pending,
                                    'bg-brand-100 text-brand-800' => $membership->status === \App\Enums\HubMembershipStatus::Approved,
                                    'bg-red-100 text-red-800' => $membership->status === \App\Enums\HubMembershipStatus::Rejected,
                                ])>
                                    {{ $membership->status->label() }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-gray-600">
                                {{ $membership->hub?->region?->name ?? '-' }}
                            </p>
                            <p class="mt-1 text-xs text-gray-500">
                                {{ __('hub-membership.requested_at', ['date' => $membership->requested_at->translatedFormat('d M Y H:i')], 'id') }}
                            </p>
                            @if ($membership->hub?->status === 'ARCHIVED')
                                <p class="mt-1 text-xs font-medium text-amber-700">
                                    {{ __('hub-membership.hub_archived_note', [], 'id') }}
                                </p>
                            @endif
                            @if ($membership->review_reason)
                                <p @class([
                                    'mt-2 text-xs',
                                    'text-red-700' => $membership->status === \App\Enums\HubMembershipStatus::Rejected,
                                    'text-gray-700' => $membership->status !== \App\Enums\HubMembershipStatus::Rejected,
                                ])>
                                    {{ __('hub-membership.review_reason', ['reason' => $membership->review_reason], 'id') }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <form method="GET" action="{{ route('hub-memberships.index') }}" class="flex flex-wrap gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <input
                type="text"
                name="search"
                value="{{ $search }}"
                placeholder="{{ __('hub-membership.search_placeholder', [], 'id') }}"
                class="min-w-48 flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:ring-brand-600"
            >
            <select
                name="region_id"
                aria-label="Filter wilayah Hub"
                class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:ring-brand-600"
            >
                <option value="">{{ __('hub-membership.all_regions', [], 'id') }}</option>
                @foreach ($regions as $region)
                    <option value="{{ $region->id }}" @selected($regionId === $region->id)>{{ $region->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-lg bg-gray-800 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">
                {{ __('hub-membership.filter_button', [], 'id') }}
            </button>
            @if ($search !== '' || $regionId !== null)
                <a href="{{ route('hub-memberships.index') }}" class="inline-flex items-center px-2 text-sm font-medium text-gray-600 hover:underline">
                    Reset
                </a>
            @endif
        </form>

        @if ($hubs->isEmpty())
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
                            <span class="shrink-0 rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700">
                                {{ __('hub.types.' . $hub->type, [], 'id') }}
                            </span>
                        </div>

                        @if ($user->region_id !== null && $hub->region_id === $user->region_id)
                            <span class="mt-2 inline-block w-fit rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">
                                {{ __('hub-membership.same_region_badge', [], 'id') }}
                            </span>
                        @endif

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
                                        <p @class([
                                            'mt-2 text-xs',
                                            'text-red-700' => $membership->status === \App\Enums\HubMembershipStatus::Rejected,
                                            'text-gray-700' => $membership->status !== \App\Enums\HubMembershipStatus::Rejected,
                                        ])>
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
