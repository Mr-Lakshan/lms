@extends('layouts.orgadmin')

@section('title', 'Analytics - Users')

@section('content')
@php
    $e = $data['engagement'];
    $hours = fn ($s) => $s >= 3600 ? round($s / 3600, 1) . ' h' : max(1, round($s / 60)) . ' min';
@endphp
<div class="space-y-6">
    @include('orgadmin.analytics._header')

    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h3 class="text-base font-semibold text-gray-900">Users by role</h3></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase">Role</th>
                        <th class="px-6 py-2 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                        <th class="px-6 py-2 text-right text-xs font-medium text-gray-500 uppercase">Active accounts</th>
                        <th class="px-6 py-2 text-right text-xs font-medium text-gray-500 uppercase">Deactivated</th>
                        <th class="px-6 py-2 text-right text-xs font-medium text-gray-500 uppercase">New this period</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($data['roles'] as $r)
                    <tr>
                        <td class="px-6 py-3 font-medium text-gray-900">{{ $r['role'] }}</td>
                        <td class="px-6 py-3 text-right tabular-nums font-semibold text-gray-900">{{ number_format($r['total']) }}</td>
                        <td class="px-6 py-3 text-right tabular-nums text-gray-700">{{ number_format($r['active']) }}</td>
                        <td class="px-6 py-3 text-right tabular-nums text-gray-700">{{ number_format($r['inactive']) }}</td>
                        <td class="px-6 py-3 text-right tabular-nums text-gray-700">{{ number_format($r['new']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        @foreach([
            ['Students', $e['students'], 'all accounts'],
            ['Learning in last 30 days', $e['active_30d'], 'opened a course'],
            ['Quiet for 30+ days', $e['inactive_30d'], 'enrolled, not active'],
            ['Never enrolled', $e['never_enrolled'], 'no course yet'],
            ['Courses per student', $e['avg_courses'], 'average'],
        ] as [$label, $value, $hint])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ is_float($value) ? $value : number_format($value) }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        @include('orgadmin.analytics._chart', ['title' => 'New users', 'chart' => $data['signups'], 'type' => 'bar', 'subtitle' => 'Accounts created per ' . $range['granularity']])
        @include('orgadmin.analytics._chart', ['title' => 'Active learners', 'chart' => $data['active'], 'subtitle' => 'Students who opened a lesson, per ' . $range['granularity']])
    </div>

    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="text-base font-semibold text-gray-900">Most engaged students</h3>
            <p class="text-xs text-gray-500">Time spent in lessons opened during this period.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase">Student</th>
                        <th class="px-6 py-2 text-right text-xs font-medium text-gray-500 uppercase">Time spent</th>
                        <th class="px-6 py-2 text-right text-xs font-medium text-gray-500 uppercase">Lessons completed</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($data['top_learners'] as $s)
                    <tr>
                        <td class="px-6 py-3"><p class="font-medium text-gray-900">{{ $s->name }}</p><p class="text-xs text-gray-500">{{ $s->email }}</p></td>
                        <td class="px-6 py-3 text-right tabular-nums text-gray-900">{{ $hours((int) $s->seconds) }}</td>
                        <td class="px-6 py-3 text-right tabular-nums text-gray-700">{{ (int) $s->lessons_done }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="px-6 py-10 text-center text-gray-500">No learning activity in this period.</td></tr>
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
