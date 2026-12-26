@use('App\Enums\ListingType')
@use('App\Services\ListingVerificationService')
@use('App\Support\IndonesianFormat')
@use('Illuminate\Support\Facades\Storage')

@php
    $primaryImage = $listing->images->firstWhere('is_primary', true) ?? $listing->images->first();
    $otherImages = $primaryImage ? $listing->images->where('id', '!=', $primaryImage->id) : collect();
    $listingType = ListingType::tryFrom((string) $listing->listing_type);
    $isLot = $listing->sale_unit === 'LOT';
    $sectionClass = 'rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200';
@endphp

<x-layouts.app :title="$listing->title">
    <div class="space-y-6">
        <a
            href="{{ route('manager.listing-verification.index') }}"
            class="inline-flex items-center text-sm font-semibold text-brand-700 underline-offset-4 hover:underline"
        >
            &larr; {{ __('listing-verification.back', [], 'id') }}
        </a>

        <div class="grid gap-6 lg:grid-cols-3">
            <section class="{{ $sectionClass }} lg:col-span-2" aria-labelledby="listing-information">
                <h2 id="listing-information" class="mb-5 text-lg font-semibold text-gray-900">Informasi listing</h2>

                <div class="flex flex-col gap-6 sm:flex-row">
                    <div class="sm:w-48 sm:shrink-0">
                        @if ($primaryImage)
                            <img
                                src="{{ Storage::url($primaryImage->path_foto) }}"
                                alt="{{ __('listing-verification.fields.photo', ['title' => $listing->title], 'id') }}"
                                class="aspect-4/3 w-full rounded-lg object-cover ring-1 ring-gray-200"
                            >
                            @if ($otherImages->isNotEmpty())
                                <div class="mt-2 grid grid-cols-4 gap-2">
                                    @foreach ($otherImages as $image)
                                        <img
                                            src="{{ Storage::url($image->path_foto) }}"
                                            alt="{{ __('listing-verification.fields.photo', ['title' => $listing->title], 'id') }}"
                                            class="aspect-square w-full rounded object-cover ring-1 ring-gray-200"
                                        >
                                    @endforeach
                                </div>
                            @endif
                        @else
                            <div class="flex aspect-4/3 items-center justify-center rounded-lg bg-gray-100 text-sm text-gray-500">
                                {{ __('listing-verification.fields.no_photo', [], 'id') }}
                            </div>
                        @endif
                    </div>

                    <dl class="grid min-w-0 flex-1 gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-gray-500">{{ __('listing-verification.fields.type', [], 'id') }}</dt>
                            <dd class="text-gray-900">{{ $listingType?->label() ?? ($listing->listing_type ?: '-') }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">{{ __('listing-verification.fields.category', [], 'id') }}</dt>
                            <dd class="text-gray-900">{{ $listing->category?->name ?? '-' }}</dd>
                        </div>
                        @if ($listing->material)
                            <div>
                                <dt class="text-gray-500">{{ __('listing-verification.fields.material', [], 'id') }}</dt>
                                <dd class="text-gray-900">{{ $listing->material->name }}</dd>
                            </div>
                        @endif
                        @if ($listing->weight_per_lot_kg !== null)
                            <div>
                                <dt class="text-gray-500">{{ __('listing-verification.fields.weight_per_lot', [], 'id') }}</dt>
                                <dd class="text-gray-900">{{ rtrim(rtrim(number_format((float) $listing->weight_per_lot_kg, 2, ',', '.'), '0'), ',') }} kg</dd>
                            </div>
                        @endif
                        @if ($listing->storefront)
                            <div>
                                <dt class="text-gray-500">{{ __('listing-verification.fields.storefront', [], 'id') }}</dt>
                                <dd class="text-gray-900">{{ $listing->storefront->name }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-gray-500">{{ __('listing-verification.fields.condition', [], 'id') }}</dt>
                            <dd class="text-gray-900">{{ $listing->item_condition ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">{{ __('listing-verification.fields.price', [], 'id') }}</dt>
                            <dd class="text-gray-900">{{ IndonesianFormat::rupiah((int) $listing->price) }} / {{ $isLot ? 'lot' : 'item' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">{{ __('listing-verification.fields.stock', [], 'id') }}</dt>
                            <dd class="text-gray-900">{{ (int) $listing->stock }} {{ $isLot ? 'lot' : 'item' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">{{ __('listing-verification.fields.seller', [], 'id') }}</dt>
                            <dd class="text-gray-900">{{ $listing->seller?->name ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">{{ __('listing-verification.fields.hub', [], 'id') }}</dt>
                            <dd class="text-gray-900">{{ $listing->hub?->name ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">{{ __('listing-verification.fields.region', [], 'id') }}</dt>
                            <dd class="text-gray-900">{{ $listing->region?->name ?? '-' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-gray-500">{{ __('listing-verification.fields.description', [], 'id') }}</dt>
                            <dd class="mt-1 whitespace-pre-line wrap-break-word text-gray-900">{{ $listing->description ?: '-' }}</dd>
                        </div>
                    </dl>
                </div>
            </section>

            <section class="{{ $sectionClass }}" aria-labelledby="verification-action">
                <h2 id="verification-action" class="text-lg font-semibold text-gray-900">
                    {{ __('listing-verification.form.title', [], 'id') }}
                </h2>
                <p class="mt-1 text-sm text-gray-600">
                    {{ __('listing-verification.form.description', [], 'id') }}
                </p>

                <form
                    method="POST"
                    action="{{ route('manager.listing-verification.update', $listing) }}"
                    class="mt-5 space-y-4"
                    data-submit-once
                >
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="revision_token" value="{{ $revisionToken }}">

                    <x-form.textarea
                        name="reason"
                        :label="__('listing-verification.form.reason', [], 'id')"
                        :hint="__('listing-verification.form.reason_hint', ['min' => ListingVerificationService::REASON_MIN, 'max' => ListingVerificationService::REASON_MAX], 'id')"
                        rows="4"
                        maxlength="{{ ListingVerificationService::REASON_MAX }}"
                    />

                    @error('action')
                        <p class="text-sm text-red-700" role="alert">{{ $message }}</p>
                    @enderror
                    @error('revision_token')
                        <p class="text-sm text-red-700" role="alert">{{ $message }}</p>
                    @enderror

                    <div class="flex flex-col gap-2">
                        <button
                            type="submit"
                            name="action"
                            value="APPROVED"
                            class="rounded-md bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700"
                        >
                            {{ __('listing-verification.form.approve', [], 'id') }}
                        </button>
                        <button
                            type="submit"
                            name="action"
                            value="REJECTED"
                            class="rounded-md border border-red-300 bg-white px-4 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50"
                        >
                            {{ __('listing-verification.form.reject', [], 'id') }}
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <section class="space-y-3" aria-labelledby="verification-history">
            <h2 id="verification-history" class="text-lg font-semibold text-gray-900">
                {{ __('listing-verification.history.title', [], 'id') }}
            </h2>
            <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.history.time', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.history.action', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.history.manager', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('listing-verification.history.reason', [], 'id') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse ($listing->reviews as $review)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-800">{{ IndonesianFormat::dateTimeWib($review->created_at) }}</td>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $review->action->label() }}</td>
                                <td class="px-4 py-3 text-gray-800">{{ $review->manager?->name ?? '-' }}</td>
                                <td class="max-w-md whitespace-pre-line wrap-break-word px-4 py-3 text-gray-800">{{ $review->reason ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-gray-600">
                                    {{ __('listing-verification.history.empty', [], 'id') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
