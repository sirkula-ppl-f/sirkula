<x-layouts.app :title="__('hub-membership.manager.title', [], 'id')">
    <div class="space-y-6">
        <p class="text-sm text-gray-600">
            {{ __('hub-membership.manager.description', [], 'id') }}
        </p>

        @if ($memberships->isEmpty())
            <div class="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-600">
                {{ __('hub-membership.manager.empty', [], 'id') }}
            </div>
        @else
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">{{ __('hub-membership.manager.resident', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('hub-membership.manager.hub', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('hub-membership.manager.region', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('hub-membership.manager.requested_at', [], 'id') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('hub-membership.manager.decision', [], 'id') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($memberships as $membership)
                            <tr>
                                <td class="px-4 py-4 font-medium text-gray-900">{{ $membership->user->name }}</td>
                                <td class="px-4 py-4 text-gray-700">{{ $membership->hub->name }}</td>
                                <td class="px-4 py-4 text-gray-700">{{ $membership->user->region?->name ?? '-' }}</td>
                                <td class="px-4 py-4 text-gray-700">{{ $membership->requested_at->translatedFormat('d M Y H:i') }}</td>
                                <td class="min-w-72 px-4 py-4">
                                    <form method="POST" action="{{ route('manager.hub-memberships.update', $membership) }}" class="space-y-2">
                                        @csrf
                                        @method('PATCH')
                                        <label class="sr-only" for="reason-{{ $membership->id }}">
                                            {{ __('hub-membership.manager.reason_placeholder', [], 'id') }}
                                        </label>
                                        <textarea
                                            id="reason-{{ $membership->id }}"
                                            name="reason"
                                            rows="2"
                                            maxlength="1000"
                                            placeholder="{{ __('hub-membership.manager.reason_placeholder', [], 'id') }}"
                                            class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:ring-brand-600"
                                        ></textarea>
                                        <div class="flex gap-2">
                                            <button name="decision" value="APPROVED" class="rounded-md bg-brand-600 px-3 py-2 text-xs font-semibold text-white hover:bg-brand-700">
                                                {{ __('hub-membership.manager.approve', [], 'id') }}
                                            </button>
                                            <button name="decision" value="REJECTED" class="rounded-md border border-red-300 bg-white px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50">
                                                {{ __('hub-membership.manager.reject', [], 'id') }}
                                            </button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $memberships->links() }}
        @endif
    </div>
</x-layouts.app>
