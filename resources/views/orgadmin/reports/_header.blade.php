{{-- Course report header: breadcrumb, title, Performance/Students tabs, optional date range, CSV. Needs $course, $active. --}}
@php
    $range ??= null;
    $exportType = $active === 'students' ? 'students' : 'lessons';
@endphp
<div class="space-y-4" x-data="{ custom: @js(($range['key'] ?? null) === 'custom') }">
    <nav class="text-sm text-gray-500 flex flex-wrap items-center gap-x-2">
        <a href="{{ route('admin.reports.index') }}" class="hover:text-primary-600">Reports</a>
        <span>/</span>
        <span class="text-gray-700 font-medium">{{ $course->title }}</span>
    </nav>

    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">{{ $course->title }}</h2>
            <p class="mt-1 text-sm text-gray-600">
                {{ ucfirst($course->status) }}@if($course->teacher) · {{ $course->teacher->name }}@endif
                @if($range) · {{ $range['label'] }} <span class="text-gray-400">({{ \App\Support\Regional::format($range['from'], 'M j') }} – {{ \App\Support\Regional::format($range['to'], 'M j, Y') }})</span>@endif
            </p>
            <p class="print-only text-xs text-gray-500">{{ $active === 'students' ? 'Student progress' : 'Course performance' }} · printed {{ \App\Support\Regional::format(now(), 'M j, Y g:i A') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.courses.students', $course) }}" class="no-print px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Manage students</a>
            @include('partials.export-menu', ['url' => route('admin.reports.export', array_merge(['course' => $course, 'type' => $exportType], request()->only('range', 'from', 'to', 'filter', 'sort', 'q')))])
        </div>
    </div>

    <div class="no-print bg-white rounded-lg shadow-sm border border-gray-200 p-3 flex flex-col lg:flex-row lg:items-center gap-3">
        <nav class="flex flex-wrap gap-1">
            @foreach(['course' => 'Course performance', 'students' => 'Student progress'] as $key => $label)
                <a href="{{ route('admin.reports.' . $key, array_merge(['course' => $course], request()->only('range', 'from', 'to'))) }}"
                    class="px-3 py-2 rounded-md text-sm font-medium {{ $active === $key ? 'bg-primary-600 text-white' : 'text-gray-700 hover:bg-gray-100' }}"
                    @if($active === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        @if($range)
        <form method="GET" action="{{ route('admin.reports.course', $course) }}" class="lg:ml-auto flex flex-wrap items-center gap-2">
            <label for="range" class="sr-only">Date range</label>
            <select id="range" name="range" x-on:change="custom = $event.target.value === 'custom'; if (!custom) $el.form.submit()" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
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
        </form>
        @endif
    </div>
</div>
