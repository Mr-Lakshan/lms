@extends('layouts.orgadmin')

@section('title', 'Analytics - Courses')

@section('content')
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';
    $money = fn ($v) => $currency . number_format((float) $v, fmod((float) $v, 1) ? 2 : 0);
    $statusColor = fn ($s) => match ($s) {
        'published' => 'bg-green-100 text-green-800',
        'draft' => 'bg-amber-100 text-amber-800',
        default => 'bg-gray-100 text-gray-700',
    };
    $rows = $data['rows'];
@endphp
<div class="space-y-6">
    @include('orgadmin.analytics._header')

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([
            ['Courses', $rows->count()],
            ['Published', $data['status']['published']],
            ['Draft', $data['status']['draft']],
            ['Archived', $data['status']['archived']],
        ] as [$label, $value])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format($value) }}</p>
        </div>
        @endforeach
    </div>

    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h3 class="text-base font-semibold text-gray-900">Course performance</h3>
                <p class="text-xs text-gray-500">"Period" columns use the selected dates; the rest are all-time. Click a course for its full report.</p>
            </div>
            <form method="GET" action="{{ route('admin.analytics', 'courses') }}" class="no-print flex items-center gap-2">
                @foreach(request()->only('range', 'from', 'to') as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <label for="sort" class="text-sm text-gray-600">Sort by</label>
                <select id="sort" name="sort" onchange="this.form.submit()" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
                    @foreach(\App\Services\AnalyticsService::COURSE_SORTS as $key => $label)
                        <option value="{{ $key }}" @selected($data['sort'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-4 py-2 text-left">Course</th>
                        <th class="px-4 py-2 text-right">Enrolled<br><span class="normal-case font-normal">period</span></th>
                        <th class="px-4 py-2 text-right">Completed<br><span class="normal-case font-normal">period</span></th>
                        <th class="px-4 py-2 text-right">Students</th>
                        <th class="px-4 py-2 text-right">Completion</th>
                        <th class="px-4 py-2 text-right">Avg progress</th>
                        <th class="px-4 py-2 text-right">Quiz avg</th>
                        <th class="px-4 py-2 text-right">Assignment avg</th>
                        <th class="px-4 py-2 text-right">Dropped</th>
                        <th class="px-4 py-2 text-right">Revenue<br><span class="normal-case font-normal">period</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 min-w-[14rem]">
                            <a href="{{ route('admin.reports.course', $r['id']) }}" class="font-medium text-gray-900 hover:text-primary-700">{{ $r['title'] }}</a>
                            <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-gray-500">
                                <span class="px-2 py-0.5 rounded-full font-semibold {{ $statusColor($r['status']) }}">{{ ucfirst($r['status']) }}</span>
                                <span>{{ $r['teacher'] ?? 'No teacher' }}</span>
                                <span>· {{ $r['lessons'] }} lessons</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums font-semibold text-gray-900">{{ $r['period_enrollments'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $r['period_completions'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $r['students'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-900">{{ $r['students'] ? $pct($r['completion_rate']) : '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <div class="w-16 h-1.5 bg-gray-200 rounded-full overflow-hidden" aria-hidden="true"><div class="h-1.5 bg-[#257de0] rounded-full" style="width: {{ $r['avg_progress'] }}%"></div></div>
                                <span class="tabular-nums text-gray-700 w-12 text-right">{{ $r['students'] ? $pct($r['avg_progress']) : '—' }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $pct($r['quiz_score']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $pct($r['assignment_score']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $r['dropped'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-900">{{ $r['price'] > 0 || $r['period_revenue'] > 0 ? $money($r['period_revenue']) : 'Free' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="10" class="px-6 py-10 text-center text-gray-500">No courses yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
