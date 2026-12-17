@extends('layouts.orgadmin')

@section('title', 'Analytics - Enrollments')

@section('content')
@php
    $p = $data['period'];
    $st = $data['status'];
    $share = fn ($n) => $st['total'] ? round($n / $st['total'] * 100) : 0;
@endphp
<div class="space-y-6">
    @include('orgadmin.analytics._header')

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        @foreach([
            ['Enrollments', number_format($p['enrollments']), 'this period'],
            ['Completions', number_format($p['completions']), 'this period'],
            ['Self-enrolled', number_format($p['self']), 'joined from the catalog'],
            ['Added by staff', number_format($p['added']), 'enrolled by an admin'],
            ['Avg time to complete', $p['avg_days_to_complete'] !== null ? $p['avg_days_to_complete'] . ' days' : '—', 'for completions this period'],
        ] as [$label, $value, $hint])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $value }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
        </div>
        @endforeach
    </div>

    @include('orgadmin.analytics._chart', ['title' => 'Enrollment trend', 'chart' => $data['trend'], 'subtitle' => 'New enrollments and completions per ' . $range['granularity']])

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <h3 class="text-base font-semibold text-gray-900">All enrollments by status</h3>
            <p class="text-xs text-gray-500">{{ number_format($st['total']) }} enrollments in total</p>
            <div class="mt-5 space-y-4">
                @foreach(['active' => 'Active', 'completed' => 'Completed', 'dropped' => 'Dropped'] as $key => $label)
                <div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-700">{{ $label }}</span>
                        <span class="tabular-nums text-gray-900 font-medium">{{ number_format($st[$key]) }} <span class="text-gray-500 font-normal">({{ $share($st[$key]) }}%)</span></span>
                    </div>
                    <div class="mt-1 h-2 bg-gray-100 rounded-full overflow-hidden" aria-hidden="true">
                        <div class="h-2 rounded-full bg-[#257de0]" style="width: {{ $share($st[$key]) }}%"></div>
                    </div>
                </div>
                @endforeach
            </div>
        </section>

        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100"><h3 class="text-base font-semibold text-gray-900">Enrollments by course</h3><p class="text-xs text-gray-500">This period, top 10</p></div>
            <ul class="divide-y divide-gray-100">
                @php $max = max(1, (int) $data['by_course']->max('period_enrollments')); @endphp
                @forelse($data['by_course'] as $course)
                <li class="px-6 py-3">
                    <div class="flex justify-between gap-3 text-sm">
                        <span class="text-gray-900 truncate">{{ $course->title }}</span>
                        <span class="tabular-nums font-semibold text-gray-900">{{ $course->period_enrollments }}</span>
                    </div>
                    <div class="mt-1 h-1.5 bg-gray-100 rounded-full overflow-hidden" aria-hidden="true">
                        <div class="h-1.5 rounded-full bg-[#257de0]" style="width: {{ round($course->period_enrollments / $max * 100) }}%"></div>
                    </div>
                </li>
                @empty
                <li class="px-6 py-10 text-center text-sm text-gray-500">No enrollments in this period.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h3 class="text-base font-semibold text-gray-900">Latest enrollments</h3></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-2 text-left">Student</th>
                        <th class="px-6 py-2 text-left">Course</th>
                        <th class="px-6 py-2 text-left">How</th>
                        <th class="px-6 py-2 text-left">Date</th>
                        <th class="px-6 py-2 text-right">Progress</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($data['recent'] as $e)
                    <tr>
                        <td class="px-6 py-3"><p class="font-medium text-gray-900">{{ $e->user?->name }}</p><p class="text-xs text-gray-500">{{ $e->user?->email }}</p></td>
                        <td class="px-6 py-3 text-gray-700">{{ $e->course?->title }}</td>
                        <td class="px-6 py-3 text-gray-600">{{ $e->enrolledBy ? 'Added by ' . $e->enrolledBy->name : 'Self-enrolled' }}</td>
                        <td class="px-6 py-3 text-gray-600 whitespace-nowrap">{{ \App\Support\Regional::format($e->enrolled_at, 'M j, Y') }}</td>
                        <td class="px-6 py-3 text-right tabular-nums text-gray-900">{{ (int) round($e->progress_percentage) }}%</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-6 py-10 text-center text-gray-500">No enrollments in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection

@push('scripts')
    @vite('resources/js/analytics.js')
@endpush
