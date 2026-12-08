@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Reports')

@section('content')
@php
    $statusColor = fn ($s) => match ($s) {
        'published' => 'bg-green-100 text-green-800',
        'draft' => 'bg-amber-100 text-amber-800',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Reports</h2>
            <p class="mt-1 text-sm text-gray-600">Course performance and student progress for {{ auth()->user()->isOrgAdmin() ? 'every course' : 'the courses you teach' }}.</p>
        </div>
        @if(auth()->user()->isOrgAdmin())
            <a href="{{ route('admin.analytics') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">Organization analytics →</a>
        @endif
    </div>

    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-3 text-left">Course</th>
                        <th class="px-4 py-3 text-right">Students</th>
                        <th class="px-4 py-3 text-right">Avg progress</th>
                        <th class="px-4 py-3 text-right">Completion</th>
                        <th class="px-4 py-3 text-right">Quiz avg</th>
                        <th class="px-4 py-3 text-right">Inactive 7d+</th>
                        <th class="px-6 py-3 text-right">Reports</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($courses as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 min-w-[14rem]">
                            <a href="{{ route('admin.reports.course', $c) }}" class="font-medium text-gray-900 hover:text-primary-700">{{ $c->title }}</a>
                            <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-gray-500">
                                <span class="px-2 py-0.5 rounded-full font-semibold {{ $statusColor($c->status) }}">{{ ucfirst($c->status) }}</span>
                                @if(auth()->user()->isOrgAdmin())<span>{{ $c->teacher?->name ?? 'No teacher' }}</span>@endif
                            </div>
                        </td>
                        <td class="px-4 py-4 text-right tabular-nums font-semibold text-gray-900">{{ $c->students }}</td>
                        <td class="px-4 py-4 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <div class="w-16 h-1.5 bg-gray-200 rounded-full overflow-hidden" aria-hidden="true"><div class="h-1.5 bg-[#257de0] rounded-full" style="width: {{ $c->avg_progress }}%"></div></div>
                                <span class="tabular-nums text-gray-700 w-12 text-right">{{ $c->students ? $c->avg_progress . '%' : '—' }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-4 text-right tabular-nums text-gray-700">{{ $c->students ? $c->completion_rate . '%' : '—' }}</td>
                        <td class="px-4 py-4 text-right tabular-nums text-gray-700">{{ $c->quiz_avg !== null ? $c->quiz_avg . '%' : '—' }}</td>
                        <td class="px-4 py-4 text-right tabular-nums {{ $c->inactive ? 'text-amber-700 font-semibold' : 'text-gray-700' }}">{{ $c->inactive }}</td>
                        <td class="px-6 py-4 text-right whitespace-nowrap">
                            <a href="{{ route('admin.reports.course', $c) }}" class="font-medium text-primary-600 hover:underline">Performance</a>
                            <span class="text-gray-300 mx-1">|</span>
                            <a href="{{ route('admin.reports.students', $c) }}" class="font-medium text-primary-600 hover:underline">Students</a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-6 py-12 text-center text-gray-500">No courses yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
