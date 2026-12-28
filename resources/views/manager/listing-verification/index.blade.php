@use('App\Support\IndonesianFormat')

<x-layouts.app :title="__('listing-verification.title', [], 'id')">
    <div class="space-y-6">
        <p class="max-w-3xl text-sm text-gray-600">
            {{ __('listing-verification.description', [], 'id') }}
        </p>

        @if ($listings->isEmpty())
            <div class="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-600">
                {{ __('listing-verification.empty', [], 'id') }}
            </div>
        @else
            <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-200" role="region" aria-label="Antrean verifikasi listing" tabindex="0">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.columns.listing', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.columns.seller', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.columns.hub', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.columns.region', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.columns.submitted', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.columns.action', [], 'id') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($listings as $listing)
                            <tr dusk="verification-row-{{ $listing->id }}">
                                <th scope="row" class="max-w-xs px-4 py-3 text-left font-medium text-gray-900">
                                    <span class="wrap-break-word">{{ $listing->title }}</span>
                                    <span class="block text-xs font-normal text-gray-500">
                                        {{ __('listing-verification.listing_id', ['id' => $listing->id], 'id') }}
                                    </span>
                                </th>
                                <td class="px-4 py-3 text-gray-800">{{ $listing->seller?->name ?? '-' }}</td>
                                <td class="px-4 py-3 text-gray-800">{{ $listing->hub?->name ?? '-' }}</td>
                                <td class="px-4 py-3 text-gray-800">{{ $listing->region?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-800">
                                    {{ IndonesianFormat::dateTimeWib($listing->created_at) }}
                                </td>
                                <td class="px-4 py-3">
                                    <a
                                        href="{{ route('manager.listing-verification.show', $listing) }}"
                                        class="font-semibold text-brand-700 underline-offset-4 hover:underline"
                                    >
                                        {{ __('listing-verification.detail', [], 'id') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $listings->links() }}
        @endif
    </div>
</x-layouts.app>
