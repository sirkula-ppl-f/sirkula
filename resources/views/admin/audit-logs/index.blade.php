@use('App\Models\AuditLog')
@use('App\Support\IndonesianFormat')
@use('Illuminate\Support\Str')

@php
    $hasFilters = collect($filters)->contains(fn ($value) => $value !== null);
@endphp

<x-layouts.app title="Log Audit Aktivitas">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <p class="max-w-2xl text-sm text-gray-700">
            Catatan tetap (append-only) seluruh aksi sensitif di platform beserta aktor, target, hasil, alasan, dan ID permintaan.
            Log audit tidak dapat diubah atau dihapus melalui aplikasi.
        </p>

        <a
            href="{{ route('admin.users.index') }}"
            class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 hover:bg-gray-50"
            dusk="audit-back-users"
        >Kelola Akun</a>
    </div>

    <form
        method="GET"
        action="{{ route('admin.audit-logs.index') }}"
        role="search"
        aria-label="Cari dan filter log audit"
        class="mb-6 grid gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 xl:items-end"
        dusk="audit-filter-form"
    >
        <div class="sm:col-span-2 lg:col-span-3 xl:col-span-2">
            <x-form.input
                name="cari"
                type="search"
                label="Cari (aktor, alasan, ID permintaan, ID target)"
                :value="$filters['cari']"
                maxlength="100"
                dusk="audit-search-input"
            />
        </div>

        <x-form.select
            name="aksi"
            label="Aksi"
            placeholder="Semua aksi"
            :options="$options['actions']"
            :value="$filters['aksi']"
            dusk="audit-action-filter"
        />

        <x-form.select
            name="target"
            label="Target"
            placeholder="Semua target"
            :options="$options['targets']"
            :value="$filters['target']"
            dusk="audit-target-filter"
        />

        <x-form.select
            name="hasil"
            label="Hasil"
            placeholder="Semua hasil"
            :options="$options['results']"
            :value="$filters['hasil']"
            dusk="audit-result-filter"
        />

        <x-form.input
            name="dari"
            type="date"
            label="Dari tanggal (WIB)"
            :value="$filters['dari']"
            dusk="audit-from-filter"
        />

        <x-form.input
            name="sampai"
            type="date"
            label="Sampai tanggal (WIB)"
            :value="$filters['sampai']"
            dusk="audit-until-filter"
        />

        <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-3 xl:col-span-4">
            <button
                type="submit"
                class="inline-flex items-center rounded-md bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700"
                dusk="audit-filter-submit"
            >Terapkan</button>

            @if ($hasFilters)
                <a
                    href="{{ route('admin.audit-logs.index') }}"
                    class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 hover:bg-gray-50"
                    dusk="audit-filter-reset"
                >Reset</a>
            @endif
        </div>
    </form>

    {{-- Di layar sempit tabel di-scroll di dalam wadah ini agar halaman tidak ikut bergeser horizontal. --}}
    <div
        class="relative overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
        role="region"
        aria-label="Tabel log audit aktivitas"
        tabindex="0"
        dusk="audit-table-region"
    >
        <table class="min-w-full divide-y divide-gray-200 text-sm" dusk="audit-table">
            <caption class="sr-only">
                Log audit aktivitas, halaman {{ $auditLogs->currentPage() }} dari {{ max($auditLogs->lastPage(), 1) }}
            </caption>

            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                <tr>
                    <th scope="col" class="px-3 py-3">Waktu (WIB)</th>
                    <th scope="col" class="px-3 py-3">Aktor</th>
                    <th scope="col" class="px-3 py-3">Aksi</th>
                    <th scope="col" class="px-3 py-3">Target</th>
                    <th scope="col" class="px-3 py-3">Hasil</th>
                    <th scope="col" class="px-3 py-3">Alasan / Keterangan</th>
                    <th scope="col" class="px-3 py-3">ID Permintaan</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
                @forelse ($auditLogs as $log)
                    @php
                        $isSuccess = $log->result === AuditLog::RESULT_SUCCESS;
                    @endphp
                    <tr dusk="audit-row-{{ $log->id }}">
                        <td class="whitespace-nowrap px-3 py-3 text-gray-800">
                            {{ $log->created_at ? IndonesianFormat::dateTimeWib($log->created_at) : '—' }}
                        </td>
                        <td class="min-w-36 px-3 py-3 text-gray-900">
                            @if ($log->user)
                                <span class="font-medium">{{ $log->user->name }}</span>
                                <span class="block wrap-break-word text-xs text-gray-500">{{ $log->user->email }}</span>
                            @else
                                <span class="text-gray-500">Sistem</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-3">
                            <span class="font-medium text-gray-900">{{ $log->actionLabel() }}</span>
                            <code class="mt-0.5 block text-xs text-gray-500">{{ $log->action }}</code>
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-gray-800">
                            <span>{{ $log->entityLabel() }}</span>
                            @if ($log->entity_id !== null)
                                <span class="block text-xs text-gray-500">#{{ $log->entity_id }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-3">
                            <span
                                @class([
                                    'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset',
                                    'bg-brand-50 text-brand-800 ring-brand-100' => $isSuccess,
                                    'bg-red-50 text-red-700 ring-red-200' => ! $isSuccess,
                                ])
                            >
                                {{ $log->resultLabel() }}
                            </span>
                        </td>
                        <td class="min-w-44 max-w-sm px-3 py-3 wrap-break-word text-gray-800">
                            {{ $log->reason ? Str::limit($log->reason, 120) : '—' }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-3">
                            @if ($log->request_id)
                                <code
                                    class="rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-800"
                                    title="{{ $log->request_id }}"
                                >{{ Str::limit($log->request_id, 12, '…') }}</code>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-gray-600" dusk="audit-empty">
                            @if ($hasFilters)
                                Tidak ada catatan log audit yang cocok dengan filter.
                                <a href="{{ route('admin.audit-logs.index') }}" class="font-semibold text-brand-700 underline underline-offset-4" dusk="audit-empty-reset">Reset filter</a>
                            @else
                                Belum ada catatan log audit.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $auditLogs->links() }}
    </div>
</x-layouts.app>
