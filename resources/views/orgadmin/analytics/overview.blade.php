@extends('layouts.orgadmin')

@section('title', 'Analytics')

@section('content')
@php $k = $data['kpis']; $t = $data['totals']; @endphp
<div class="space-y-6">
    @include('orgadmin.analytics._header')

    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        @include('orgadmin.analytics._kpi', ['label' => 'New students', 'metric' => $k['new_students']])
        @include('orgadmin.analytics._kpi', ['label' => 'Enrollments', 'metric' => $k['enrollments']])
        @include('orgadmin.analytics._kpi', ['label' => 'Completions', 'metric' => $k['completions']])
        @include('orgadmin.analytics._kpi', ['label' => 'Active learners', 'metric' => $k['active_learners']])
        @include('orgadmin.analytics._kpi', ['label' => 'Revenue', 'metric' => $k['revenue'], 'money' => $currency])
        @include('orgadmin.analytics._kpi', ['label' => 'Avg quiz score', 'metric' => $k['avg_score'], 'suffix' => '%'])
    </div>

    @include('orgadmin.analytics._chart', ['title' => 'Enrollments & completions', 'chart' => $data['trend'], 'subtitle' => 'New enrollments and course completions per ' . $range['granularity']])

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-base font-semibold text-gray-900">Top courses this period</h3>
                <a href="{{ route('admin.analytics', ['tab' => 'courses'] + request()->only('range', 'from', 'to')) }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">All courses</a>
            </div>
            <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase">Course</th>
                        <th class="px-6 py-2 text-right text-xs font-medium text-gray-500 uppercase">Enrollments</th>
                        <th class="px-6 py-2 text-right text-xs font-medium text-gray-500 uppercase">Completions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($data['top_courses'] as $course)
                    <tr>
                        <td class="px-6 py-3 text-gray-900">{{ $course->title }}</td>
                        <td class="px-6 py-3 text-right tabular-nums font-semibold text-gray-900">{{ $course->period_enrollments }}</td>
                        <td class="px-6 py-3 text-right tabular-nums text-gray-700">{{ $course->period_completions }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="px-6 py-10 text-center text-gray-500">No enrollments in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </section>

        <section class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <h3 class="text-base font-semibold text-gray-900">All-time totals</h3>
            <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-5">
                <div><dt class="text-sm text-gray-500">Users</dt><dd class="text-xl font-semibold text-gray-900">{{ number_format($t['users']) }} <span class="text-sm font-normal text-gray-500">({{ number_format($t['students']) }} students)</span></dd></div>
                <div><dt class="text-sm text-gray-500">Courses</dt><dd class="text-xl font-semibold text-gray-900">{{ number_format($t['courses']) }} <span class="text-sm font-normal text-gray-500">({{ $t['published'] }} published)</span></dd></div>
                <div><dt class="text-sm text-gray-500">Enrollments</dt><dd class="text-xl font-semibold text-gray-900">{{ number_format($t['enrollments']) }}</dd></div>
                <div><dt class="text-sm text-gray-500">Certificates issued</dt><dd class="text-xl font-semibold text-gray-900">{{ number_format($t['certificates']) }}</dd></div>
                <div class="col-span-2"><dt class="text-sm text-gray-500">Revenue</dt><dd class="text-xl font-semibold text-gray-900">{{ $currency }}{{ number_format($t['revenue'], 2) }}</dd></div>
            </dl>
        </section>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/analytics.js')
@endpush
