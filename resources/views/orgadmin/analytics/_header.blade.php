{{-- Shared analytics header: title, tabs, date range filter, CSV export. --}}
@php
    $query = array_filter([
        'range' => $range['key'],
        'from' => $range['key'] === 'custom' ? $range['from']->format('Y-m-d') : null,
        'to' => $range['key'] === 'custom' ? $range['to']->format('Y-m-d') : null,
    ]);
@endphp
<div class="space-y-5" x-data="{ custom: @js($range['key'] === 'custom') }">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Analytics</h2>
            <p class="mt-1 text-sm text-gray-600">
                {{ $organization->name }} · {{ $range['label'] }}
                <span class="text-gray-400">({{ \App\Support\Regional::format($range['from'], 'M j, Y') }} – {{ \App\Support\Regional::format($range['to'], 'M j, Y') }}, by {{ $range['granularity'] }})</span>
            </p>
            <p class="print-only text-xs text-gray-500">{{ $tabs[$tab] }} · printed {{ \App\Support\Regional::format(now(), 'M j, Y g:i A') }}</p>
        </div>
        <div class="flex flex-wrap gap-2 self-start md:self-auto">
        <a href="{{ route('admin.reports.index') }}" class="no-print inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Course reports</a>
        @include('partials.export-menu', ['url' => route('admin.analytics.export', array_merge(['tab' => $tab], $query, request()->only('sort')))])
        </div>
    </div>

    <!-- Filters: one row above the content -->
    <div class="no-print bg-white rounded-lg shadow-sm border border-gray-200 p-3 flex flex-col lg:flex-row lg:items-center gap-3">
        <nav class="flex flex-wrap gap-1" aria-label="Analytics sections">
            @foreach($tabs as $key => $label)
                <a href="{{ route('admin.analytics', array_merge(['tab' => $key], $query)) }}"
                    class="px-3 py-2 rounded-md text-sm font-medium {{ $tab === $key ? 'bg-primary-600 text-white' : 'text-gray-700 hover:bg-gray-100' }}"
                    @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.analytics', $tab) }}" class="lg:ml-auto flex flex-wrap items-center gap-2">
            @if(request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}">@endif
            <label for="range" class="sr-only">Date range</label>
            <select id="range" name="range" x-on:change="custom = $event.target.value === 'custom'; if (!custom) $el.form.submit()"
                class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
                @foreach($ranges as $key => $label)
                    <option value="{{ $key }}" @selected($range['key'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <template x-if="custom">
                <span class="flex flex-wrap items-center gap-2">
                    <input type="date" name="from" value="{{ $range['from']->format('Y-m-d') }}" aria-label="From" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <span class="text-gray-400 text-sm">to</span>
                    <input type="date" name="to" value="{{ $range['to']->format('Y-m-d') }}" aria-label="To" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <button type="submit" class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm">Apply</button>
                </span>
            </template>
            <noscript><button type="submit" class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm">Apply</button></noscript>
        </form>
    </div>
</div>
