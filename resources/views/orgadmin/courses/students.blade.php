@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Students - ' . $course->title)

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <!-- Breadcrumb -->
    <nav class="text-sm text-gray-500">
        <a href="{{ route('admin.courses.index') }}" class="hover:text-primary-600">Courses</a>
        <span class="mx-2">/</span>
        <a href="{{ route('admin.courses.content', $course) }}" class="hover:text-primary-600">{{ $course->title }}</a>
        <span class="mx-2">/</span>
        <span class="text-gray-700 font-medium">Students</span>
    </nav>

    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Students</h1>
            <p class="text-sm text-gray-500 mt-1">
                {{ $course->title }}
                @if($course->max_students)
                    · {{ ($counts['active'] ?? 0) + ($counts['completed'] ?? 0) }} / {{ $course->max_students }} seats used
                @endif
                · <a href="{{ route('admin.reports.course', $course) }}" class="text-primary-600 hover:underline">Full report</a>
            </p>
        </div>
        <div class="flex flex-wrap gap-2 text-sm">
            <a href="{{ route('admin.courses.students', $course) }}" class="px-3 py-1.5 rounded-full {{ request('status') ? 'bg-gray-100 text-gray-700' : 'bg-primary-600 text-white' }}">All ({{ $counts->sum() }})</a>
            @foreach(\App\Models\Enrollment::STATUSES as $s)
            <a href="{{ route('admin.courses.students', [$course, 'status' => $s]) }}" class="px-3 py-1.5 rounded-full {{ request('status') === $s ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}">{{ ucfirst($s) }} ({{ $counts[$s] ?? 0 }})</a>
            @endforeach
        </div>
    </div>

    <!-- Completion -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4"><p class="text-xs text-gray-500">Enrolled</p><p class="text-2xl font-semibold text-gray-900">{{ $stats['enrolled'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4"><p class="text-xs text-gray-500">Completed</p><p class="text-2xl font-semibold text-green-700">{{ $stats['completed'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <p class="text-xs text-gray-500">Completion rate</p>
            <p class="text-2xl font-semibold text-gray-900">{{ $stats['completion_rate'] }}%</p>
            <div class="mt-2 h-1.5 bg-gray-100 rounded-full overflow-hidden"><div class="h-full bg-green-600" style="width: {{ $stats['completion_rate'] }}%"></div></div>
        </div>
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <p class="text-xs text-gray-500">Average progress</p>
            <p class="text-2xl font-semibold text-gray-900">{{ $stats['average_progress'] }}%</p>
            <div class="mt-2 h-1.5 bg-gray-100 rounded-full overflow-hidden"><div class="h-full bg-primary-600" style="width: {{ $stats['average_progress'] }}%"></div></div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Enrolled list -->
        <div class="lg:col-span-2 bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Student</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Enrolled</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Progress</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Activity</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        @if($canEditAmount && $showPaid)
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Paid</th>
                        @endif
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($enrollments as $enrollment)
                    <tr>
                        <td class="px-4 py-3">
                            @if($enrollment->user)
                            <a href="{{ route('admin.courses.students.show', [$course, $enrollment->user]) }}" class="font-medium text-gray-900 hover:text-primary-600">{{ $enrollment->user->name }}</a>
                            @else
                            <p class="font-medium text-gray-900">Deleted user</p>
                            @endif
                            <p class="text-xs text-gray-500">{{ $enrollment->user->email ?? '' }}</p>
                        </td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ \App\Support\Regional::format($enrollment->enrolled_at, 'M j, Y') }}</td>
                        <td class="px-4 py-3 w-32">
                            <div class="h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                <div class="h-full bg-primary-600" style="width: {{ (float) $enrollment->progress_percentage }}%"></div>
                            </div>
                            <span class="text-xs text-gray-500">{{ rtrim(rtrim(number_format((float) $enrollment->progress_percentage, 1), '0'), '.') }}%</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">
                            @php $ls = $lessonStats[$enrollment->user_id] ?? null; @endphp
                            {{ (int) ($ls->done ?? 0) }} {{ Str::plural('lesson', (int) ($ls->done ?? 0)) }} done<br>
                            {{ \App\Services\ProgressService::formatDuration((int) ($ls->seconds ?? 0)) }} spent
                            @if($enrollment->last_accessed_at)<br><span class="text-gray-400">seen {{ $enrollment->last_accessed_at->diffForHumans() }}</span>@endif
                            @if(isset($certificates[$enrollment->user_id]))<br><span class="text-amber-700 font-medium">Certificate {{ $certificates[$enrollment->user_id]->certificate_number }}</span>@endif
                        </td>
                        <td class="px-4 py-3">
                            @if($canEnroll)
                            <form method="POST" action="{{ route('admin.courses.enrollments.update', [$course, $enrollment]) }}">
                                @csrf
                                @method('PATCH')
                                <select name="status" onchange="this.form.submit()" class="text-sm border-gray-300 rounded-lg py-1.5">
                                    @foreach(\App\Models\Enrollment::STATUSES as $s)
                                    <option value="{{ $s }}" @selected($enrollment->status === $s)>{{ ucfirst($s) }}</option>
                                    @endforeach
                                </select>
                            </form>
                            @else
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $enrollment->status === 'completed' ? 'bg-green-100 text-green-800' : ($enrollment->status === 'dropped' ? 'bg-gray-100 text-gray-600' : 'bg-primary-100 text-primary-800') }}">{{ ucfirst($enrollment->status) }}</span>
                            @endif
                        </td>
                        @if($canEditAmount && $showPaid)
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('admin.courses.enrollments.update', [$course, $enrollment]) }}" class="flex items-center gap-1" x-data="{ changed: false }">
                                @csrf
                                @method('PATCH')
                                <span class="text-sm text-gray-500">{{ config('lms.currency_symbol', '$') }}</span>
                                <input type="number" name="amount_paid" step="0.01" min="0" value="{{ number_format((float) $enrollment->amount_paid, 2, '.', '') }}"
                                    x-on:input="changed = true" aria-label="Amount paid by {{ $enrollment->user->name ?? 'student' }}"
                                    class="w-24 text-sm border-gray-300 rounded-lg py-1.5 px-2">
                                <button type="submit" x-show="changed" x-cloak class="text-xs font-medium text-primary-700 hover:underline">Save</button>
                            </form>
                        </td>
                        @endif
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($enrollment->user)
                            <a href="{{ route('admin.courses.students.show', [$course, $enrollment->user]) }}" class="text-primary-600 hover:text-primary-800 text-sm font-medium mr-3">Progress</a>
                            <a href="{{ route('messages.create', ['to' => $enrollment->user_id, 'course' => $course->id]) }}" class="text-gray-600 hover:text-primary-600 text-sm font-medium mr-3">Message</a>
                            @endif
                            @if($canEnroll)
                            <form method="POST" action="{{ route('admin.courses.enrollments.destroy', [$course, $enrollment]) }}" class="inline" onsubmit="return confirm('Remove this student from the course?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-600 hover:text-red-800 text-sm font-medium">Remove</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-gray-500">No students enrolled yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            @if($enrollments->hasPages())
            <div class="px-4 py-3 border-t border-gray-100">{{ $enrollments->links() }}</div>
            @endif
        </div>

        @if(! $canEnroll)
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-3 self-start">
            <h2 class="text-lg font-semibold text-gray-900">Reach your students</h2>
            <p class="text-sm text-gray-500">Students are enrolled by an administrator or enroll themselves from the catalog.</p>
            @if(auth()->user()->hasPermission('announcements.send'))
            <a href="{{ route('admin.announcements.create', ['course' => $course->id]) }}" class="block text-center px-4 py-2.5 bg-primary-600 text-white rounded-lg hover:bg-primary-700 font-medium text-sm">Post an announcement</a>
            @endif
            <a href="{{ route('messages.create', ['course' => $course->id, 'to' => 'all']) }}" class="block text-center px-4 py-2.5 bg-white border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 font-medium text-sm">Message all students</a>
        </div>
        @else
        <!-- Enroll form -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6" x-data="{ all: false }">
            <h2 class="text-lg font-semibold text-gray-900">Enroll Students</h2>
            <form method="GET" action="{{ route('admin.courses.students', $course) }}" class="mt-3">
                <input type="hidden" name="status" value="{{ request('status') }}">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search students…"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500">
            </form>

            @if($available->isEmpty())
                <p class="mt-6 text-sm text-gray-500">
                    @if(request('q')) No matching students. @else Every student in your organization is already enrolled. @endif
                    @if(auth()->user()->isOrgAdmin())<a href="{{ route('admin.users.create') }}" class="text-primary-600 hover:underline">Add a student</a>@endif
                </p>
            @else
            <form method="POST" action="{{ route('admin.courses.enroll', $course) }}" class="mt-4">
                @csrf
                <label class="flex items-center text-xs text-gray-500 mb-2">
                    <input type="checkbox" x-model="all" @change="$el.closest('form').querySelectorAll('input[name=\'user_ids[]\']').forEach(c => c.checked = all)" class="rounded border-gray-300 text-primary-600 mr-2">
                    Select all ({{ $available->count() }})
                </label>
                <div class="max-h-96 overflow-y-auto border border-gray-100 rounded-lg divide-y divide-gray-50">
                    @foreach($available as $student)
                    <label class="flex items-start px-3 py-2 hover:bg-gray-50 cursor-pointer">
                        <input type="checkbox" name="user_ids[]" value="{{ $student->id }}" class="mt-1 rounded border-gray-300 text-primary-600" @checked(in_array($student->id, old('user_ids', [])))>
                        <span class="ml-3">
                            <span class="block text-sm font-medium text-gray-900">{{ $student->name }} @unless($student->is_active)<span class="text-xs text-red-500">(inactive)</span>@endunless</span>
                            <span class="block text-xs text-gray-500">{{ $student->email }}</span>
                        </span>
                    </label>
                    @endforeach
                </div>
                @error('user_ids') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                <button type="submit" class="mt-4 w-full px-4 py-2.5 bg-primary-600 text-white rounded-lg hover:bg-primary-700 font-medium text-sm">Enroll Selected</button>
            </form>
            @endif
        </div>
        @endif
    </div>

    <!-- Quiz results -->
    @if($stats['quizzes']->isNotEmpty())
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h2 class="text-lg font-semibold text-gray-900">Quiz results</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Quiz</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Students</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Attempts</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Average</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Pass rate</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($stats['quizzes'] as $row)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-900">{{ $row['quiz']->title }}</p>
                            <p class="text-xs text-gray-500">{{ $row['quiz']->lesson ? 'Lesson: ' . $row['quiz']->lesson->title : 'Course quiz' }} · {{ $row['quiz']->questions_count }} questions{{ $row['quiz']->is_published ? '' : ' · draft' }}</p>
                        </td>
                        <td class="px-4 py-3 text-right text-gray-700">{{ $row['students'] }}</td>
                        <td class="px-4 py-3 text-right text-gray-700">{{ $row['attempts'] }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-900">{{ $row['attempts'] ? $row['average'] . '%' : '—' }}</td>
                        <td class="px-4 py-3 text-right text-gray-700">{{ $row['pass_rate'] === null ? '—' : $row['pass_rate'] . '%' }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.grading.index', ['status' => 'all', 'quiz' => $row['quiz']->id]) }}" class="text-primary-600 hover:underline text-sm font-medium">Attempts</a>
                            @if($row['pending'])<span class="ml-2 px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">{{ $row['pending'] }} to grade</span>@endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <!-- Assignment results -->
    @if($stats['assignments']->isNotEmpty())
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h2 class="text-lg font-semibold text-gray-900">Assignment results</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Assignment</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Submitted</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Missing</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Late</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Average</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Pass rate</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($stats['assignments'] as $row)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-900">{{ $row['assignment']->title }}</p>
                            <p class="text-xs text-gray-500">
                                {{ $row['assignment']->due_at ? 'Due ' . \App\Support\Regional::format($row['assignment']->due_at, 'M j, g:i A') : 'No deadline' }}
                                · {{ $row['assignment']->max_marks }} marks{{ $row['assignment']->is_published ? '' : ' · draft' }}
                            </p>
                        </td>
                        <td class="px-4 py-3 text-right text-gray-700">{{ $row['submitted'] }}</td>
                        <td class="px-4 py-3 text-right {{ $row['missing'] && $row['assignment']->isPastDue() ? 'text-red-600 font-semibold' : 'text-gray-700' }}">{{ $row['missing'] }}</td>
                        <td class="px-4 py-3 text-right text-gray-700">{{ $row['late'] }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-900">{{ $row['graded'] ? $row['average'] . '%' : '—' }}</td>
                        <td class="px-4 py-3 text-right text-gray-700">{{ $row['graded'] ? $row['pass_rate'] . '%' : '—' }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.assignments.index', ['status' => 'all', 'assignment' => $row['assignment']->id]) }}" class="text-primary-600 hover:underline text-sm font-medium">Submissions</a>
                            @if($row['pending'])<span class="ml-2 px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">{{ $row['pending'] }} to grade</span>@endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
