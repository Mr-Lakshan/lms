@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Student progress - ' . $course->title)

@section('content')
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';
    $dur = fn ($s) => $s <= 0 ? '—' : ($s >= 3600 ? floor($s / 3600) . 'h ' . round(($s % 3600) / 60) . 'm' : max(1, round($s / 60)) . 'm');
    $statusColor = fn ($s) => match ($s) {
        'completed' => 'bg-green-100 text-green-800',
        'dropped' => 'bg-gray-100 text-gray-600',
        default => 'bg-blue-100 text-blue-800',
    };
    $t = $data['totals'];
    $keep = fn (array $extra = []) => array_merge(['course' => $course], request()->only('filter', 'sort', 'q'), $extra);
@endphp
<div class="space-y-6">
    @include('orgadmin.reports._header', ['active' => 'students'])

    <!-- Filters -->
    <div class="no-print flex flex-wrap gap-2">
        @foreach($filters as $key => $label)
            <a href="{{ route('admin.reports.students', $keep(['filter' => $key])) }}"
                class="px-3 py-1.5 rounded-full text-sm font-medium border {{ $data['filter'] === $key ? 'bg-primary-600 text-white border-primary-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' }}">
                {{ $label }} <span class="opacity-75">({{ $data['counts'][$key] }})</span>
            </a>
        @endforeach
    </div>

    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <form method="GET" action="{{ route('admin.reports.students', $course) }}" class="no-print p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
            <input type="hidden" name="filter" value="{{ $data['filter'] }}">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search student name or email…" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <label for="sort" class="sr-only">Sort by</label>
            <select id="sort" name="sort" onchange="this.form.submit()" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
                @foreach($sorts as $key => $label)
                    <option value="{{ $key }}" @selected($data['sort'] === $key)>Sort: {{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm">Search</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-2 text-left">Student</th>
                        <th class="px-4 py-2 text-left w-44">Progress</th>
                        <th class="px-4 py-2 text-right">Lessons</th>
                        <th class="px-4 py-2 text-right">Time</th>
                        @if($t['quizzes'])<th class="px-4 py-2 text-right">Quizzes</th>@endif
                        @if($t['assignments'])<th class="px-4 py-2 text-right">Assignments</th>@endif
                        <th class="px-4 py-2 text-left">Last active</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($data['rows'] as $r)
                    @php $quiet = $r['status'] === 'active' && (! $r['last_active'] || $r['last_active']->lt(now()->subDays(7))); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3 min-w-[13rem]">
                            <a href="{{ route('admin.courses.students.show', [$course, $r['user_id']]) }}" class="font-medium text-gray-900 hover:text-primary-700">{{ $r['name'] }}</a>
                            <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-gray-500">
                                <span class="px-2 py-0.5 rounded-full font-semibold {{ $statusColor($r['status']) }}">{{ ucfirst($r['status']) }}</span>
                                @if($r['certificate'])<span class="text-green-700 font-medium">Certificate</span>@endif
                                <span class="truncate">{{ $r['email'] }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2 min-w-[9rem]">
                                <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden" aria-hidden="true"><div class="h-2 bg-[#257de0] rounded-full" style="width: {{ $r['progress'] }}%"></div></div>
                                <span class="tabular-nums text-gray-900 font-medium w-11 text-right">{{ $pct($r['progress']) }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700 whitespace-nowrap">{{ $r['lessons_done'] }}/{{ $r['lessons_total'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700 whitespace-nowrap">{{ $dur($r['seconds']) }}</td>
                        @if($t['quizzes'])
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <span class="tabular-nums font-medium text-gray-900">{{ $pct($r['quiz_avg']) }}</span>
                            <span class="block text-xs text-gray-500">{{ $r['quizzes_passed'] }}/{{ $r['quizzes_total'] }} passed</span>
                        </td>
                        @endif
                        @if($t['assignments'])
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <span class="tabular-nums font-medium text-gray-900">{{ $pct($r['assignment_avg']) }}</span>
                            <span class="block text-xs text-gray-500">{{ $r['assignments_submitted'] }}/{{ $r['assignments_total'] }} handed in</span>
                        </td>
                        @endif
                        <td class="px-4 py-3 whitespace-nowrap {{ $quiet ? 'text-amber-700' : 'text-gray-600' }}">
                            {{ $r['last_active'] ? $r['last_active']->diffForHumans() : 'Not started' }}
                        </td>
                        <td class="no-print px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.courses.students.show', [$course, $r['user_id']]) }}" class="text-primary-600 hover:underline font-medium">Details</a>
                            <a href="{{ route('admin.reports.student', $r['user_id']) }}" class="ml-3 text-primary-600 hover:underline font-medium">Report</a>
                            @if($r['status'] !== 'dropped')
                            <a href="{{ route('messages.create', ['to' => $r['user_id'], 'course' => $course->id]) }}" class="ml-3 text-primary-600 hover:underline font-medium">Message</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-6 py-12 text-center text-gray-500">No students match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-3 border-t border-gray-100 text-xs text-gray-500">
            {{ $data['rows']->count() }} {{ \Illuminate\Support\Str::plural('student', $data['rows']->count()) }}
            · {{ $t['lessons'] }} published lessons
            @if($t['quizzes'])
                · {{ $t['quizzes'] }} quizzes
            @endif
            @if($t['assignments'])
                · {{ $t['assignments'] }} assignments
            @endif
        </div>
    </section>
</div>
@endsection
