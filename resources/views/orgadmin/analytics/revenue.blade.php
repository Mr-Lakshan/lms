@extends('layouts.orgadmin')

@section('title', 'Analytics - Revenue')

@section('content')
@php
    $money = fn ($v) => $currency . number_format((float) $v, 2);
@endphp
<div class="space-y-6">
    @include('orgadmin.analytics._header')

    @if(! $data['has_paid'])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-10 text-center">
            <h3 class="text-lg font-semibold text-gray-900">No paid courses yet</h3>
            <p class="mt-2 text-sm text-gray-600 max-w-xl mx-auto">All your courses are free. Set a price on a course (Courses → Edit) and revenue will show here for each student enrolled in it.</p>
        </div>
    @else
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            @include('orgadmin.analytics._kpi', ['label' => 'Revenue this period', 'metric' => ['value' => $data['total'], 'previous' => $data['previous'], 'delta' => $data['delta']], 'money' => $currency])
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
                <p class="text-sm text-gray-500">Paid enrollments</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format($data['paid_enrollments']) }}</p>
                <p class="mt-1 text-xs text-gray-500">this period</p>
            </div>
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
                <p class="text-sm text-gray-500">Average per enrollment</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $money($data['average']) }}</p>
                <p class="mt-1 text-xs text-gray-500">paid enrollments only</p>
            </div>
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
                <p class="text-sm text-gray-500">All-time revenue</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $money($data['all_time']) }}</p>
                <p class="mt-1 text-xs text-gray-500">since the start</p>
            </div>
        </div>

        @include('orgadmin.analytics._chart', ['title' => 'Revenue', 'chart' => $data['trend'], 'type' => 'bar', 'money' => $currency, 'subtitle' => 'Amount from new enrollments per ' . $range['granularity']])

        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100"><h3 class="text-base font-semibold text-gray-900">Revenue by course</h3></div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr class="text-xs font-medium text-gray-500 uppercase">
                            <th class="px-6 py-2 text-left">Course</th>
                            <th class="px-6 py-2 text-right">Current price</th>
                            <th class="px-6 py-2 text-right">Paid enrollments</th>
                            <th class="px-6 py-2 text-right">Revenue (period)</th>
                            <th class="px-6 py-2 text-right">Revenue (all time)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($data['by_course'] as $c)
                        <tr>
                            <td class="px-6 py-3 text-gray-900">{{ $c->title }}@if($c->deleted_at)<span class="ml-1 text-xs text-gray-400">(deleted)</span>@endif</td>
                            <td class="px-6 py-3 text-right tabular-nums text-gray-700">{{ (float) $c->price > 0 ? $money($c->price) : 'Free' }}</td>
                            <td class="px-6 py-3 text-right tabular-nums text-gray-700">{{ $c->paid_enrollments }}</td>
                            <td class="px-6 py-3 text-right tabular-nums font-semibold text-gray-900">{{ $money($c->period_revenue) }}</td>
                            <td class="px-6 py-3 text-right tabular-nums text-gray-700">{{ $money($c->total_revenue) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-gray-500">No revenue yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <p class="text-xs text-gray-500">
            Revenue is the amount recorded on each enrollment: the course price when the student was enrolled. Admins can change it per student
            (for discounts or scholarships) on the course's Students page.
        </p>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/analytics.js')
@endpush
