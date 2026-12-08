<x-layouts.app :title="__('hub.directory.title', [], 'id')">
    <div class="space-y-6">
        <div class="max-w-3xl">
            <p class="text-sm leading-relaxed text-gray-600">
                {{ __('hub.directory.description', [], 'id') }}
            </p>
        </div>

        @if ($hubs->isEmpty())
            <div class="rounded-xl border border-gray-200 bg-white p-8 text-center shadow-sm">
                <p class="font-medium text-gray-900">
                    {{ __('hub.directory.empty', [], 'id') }}
                </p>
                <p class="mt-1 text-sm text-gray-600">
                    {{ __('hub.directory.empty_description', [], 'id') }}
                </p>
            </div>
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($hubs as $hub)
                    <article class="flex h-full flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <h2 class="text-lg font-semibold text-gray-900">
                                {{ $hub->name }}
                            </h2>
                            <span class="shrink-0 rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700 ring-1 ring-brand-600/20">
                                {{ __('hub.types.' . $hub->type, [], 'id') }}
                            </span>
                        </div>

                        <dl class="mt-5 space-y-4 text-sm">
                            <div>
                                <dt class="font-medium text-gray-500">
                                    {{ __('hub.fields.region', [], 'id') }}
                                </dt>
                                <dd class="mt-1 text-gray-900">
                                    {{ $hub->region?->name ?? __('hub.directory.region_unavailable', [], 'id') }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-gray-500">
                                    {{ __('hub.fields.public_address', [], 'id') }}
                                </dt>
                                <dd class="mt-1 whitespace-pre-line text-gray-900">
                                    {{ $hub->public_address }}
                                </dd>
                            </div>
                        </dl>
                    </article>
                @endforeach
            </div>

            <div>
                {{ $hubs->links() }}
            </div>
        @endif
    </div>
</x-layouts.app>
