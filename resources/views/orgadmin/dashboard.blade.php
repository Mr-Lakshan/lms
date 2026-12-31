@extends('layouts.orgadmin')

@section('title', 'Dashboard')

@section('content')
<div class="space-y-6">
    <!-- Page Header -->
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-4">
            <div class="flex items-center gap-4">
                @if($organization->logo_url)
                    <img loading="lazy" decoding="async" src="{{ $organization->logo_url }}" alt="{{ $organization->name }} logo" class="h-12 w-12 rounded-lg object-contain border border-gray-200 bg-white">
                @endif
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Welcome back, {{ auth()->user()->name }}!</h2>
                    <p class="mt-1 text-sm text-gray-600">Here's what's happening with your organization today.</p>
                    <a href="{{ route('admin.analytics') }}" class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-primary-600 hover:text-primary-700">
                        View analytics &amp; reports
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>
            </div>
            <div class="sm:text-right">
                <p class="text-sm text-gray-500">Organization</p>
                <p class="text-lg font-semibold text-gray-900">{{ $organization->name }}</p>
            </div>
        </div>
    </div>

    @if($stats['pending_grading'] > 0)
    <a href="{{ route('admin.grading.index') }}" class="flex items-center justify-between bg-amber-50 border border-amber-200 text-amber-900 rounded-lg px-5 py-4 hover:bg-amber-100 transition">
        <span class="flex items-center">
            <svg class="w-5 h-5 mr-3 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span class="text-sm font-medium">{{ $stats['pending_grading'] }} quiz {{ Str::plural('attempt', $stats['pending_grading']) }} waiting for manual grading</span>
        </span>
        <span class="text-sm font-semibold">Grade now &rarr;</span>
    </a>
    @endif

    @include('partials.announcements-panel')

    <!-- People stats -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
        @foreach([
            ['label' => 'Total Users', 'value' => $stats['total_users'], 'sub' => $stats['active_users'] . ' active', 'bg' => 'bg-primary-600', 'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
            ['label' => 'Teachers', 'value' => $stats['total_teachers'], 'sub' => $stats['total_admins'] . ' admins', 'bg' => 'bg-mahogany-700', 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
            ['label' => 'Students', 'value' => $stats['total_students'], 'sub' => $stats['inactive_users'] . ' inactive users', 'bg' => 'bg-green-600', 'icon' => 'M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z'],
            ['label' => 'Courses', 'value' => $stats['total_courses'], 'sub' => $stats['published_courses'] . ' published · ' . $stats['draft_courses'] . ' draft', 'bg' => 'bg-primary-500', 'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'],
        ] as $card)
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-5 sm:p-6">
            <div class="flex items-center">
                <div class="flex-shrink-0 {{ $card['bg'] }} rounded-md p-3">
                    <svg class="h-6 w-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $card['icon'] }}"/></svg>
                </div>
                <div class="ml-4 min-w-0">
                    <p class="text-sm font-medium text-gray-500">{{ $card['label'] }}</p>
                    <p class="text-2xl font-semibold text-gray-900">{{ $card['value'] }}</p>
                    <p class="text-xs text-gray-400 truncate">{{ $card['sub'] }}</p>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    <!-- Learning stats -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
        <div class="bg-white shadow-sm sm:rounded-lg p-5">
            <p class="text-sm font-medium text-gray-500">Enrollments</p>
            <p class="text-2xl font-semibold text-gray-900">{{ $stats['total_enrollments'] }}</p>
            <p class="text-xs text-gray-400">{{ $stats['active_enrollments'] }} active · {{ $stats['completed_enrollments'] }} completed</p>
        </div>
        <div class="bg-white shadow-sm sm:rounded-lg p-5">
            <p class="text-sm font-medium text-gray-500">Quiz Attempts</p>
            <p class="text-2xl font-semibold text-gray-900">{{ $stats['quiz_attempts'] }}</p>
            <p class="text-xs text-gray-400">{{ $stats['pending_grading'] }} awaiting review</p>
        </div>
        <div class="bg-white shadow-sm sm:rounded-lg p-5">
            <p class="text-sm font-medium text-gray-500">Average Score</p>
            <p class="text-2xl font-semibold text-gray-900">{{ $stats['average_score'] }}%</p>
            <div class="mt-2 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                <div class="h-full bg-primary-600 rounded-full" style="width: {{ min(100, $stats['average_score']) }}%"></div>
            </div>
        </div>
        <div class="bg-white shadow-sm sm:rounded-lg p-5">
            <p class="text-sm font-medium text-gray-500">Pass Rate</p>
            <p class="text-2xl font-semibold text-gray-900">{{ $stats['pass_rate'] }}%</p>
            <div class="mt-2 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                <div class="h-full bg-green-600 rounded-full" style="width: {{ min(100, $stats['pass_rate']) }}%"></div>
            </div>
        </div>
    </div>

    <!-- Quick Actions & Recent Courses -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Quick Actions</h3>
            <div class="space-y-3">
                <a href="{{ route('admin.users.create') }}" class="flex items-center p-3 bg-primary-50 hover:bg-primary-100 rounded-lg transition">
                    <svg class="h-5 w-5 text-primary-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                    <span class="text-sm font-medium text-gray-700">Add New User</span>
                </a>
                <a href="{{ route('admin.courses.create') }}" class="flex items-center p-3 bg-mahogany-50 hover:bg-mahogany-100 rounded-lg transition">
                    <svg class="h-5 w-5 text-mahogany-700 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    <span class="text-sm font-medium text-gray-700">Create Course</span>
                </a>
                <a href="{{ route('admin.grading.index') }}" class="flex items-center p-3 bg-amber-50 hover:bg-amber-100 rounded-lg transition">
                    <svg class="h-5 w-5 text-amber-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    <span class="text-sm font-medium text-gray-700">Grade Quiz Attempts</span>
                </a>
                <a href="{{ route('admin.media.index') }}" class="flex items-center p-3 bg-gray-50 hover:bg-gray-100 rounded-lg transition">
                    <svg class="h-5 w-5 text-gray-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span class="text-sm font-medium text-gray-700">Media &amp; Storage</span>
                </a>
                <a href="{{ route('admin.settings.index') }}" class="flex items-center p-3 bg-green-50 hover:bg-green-100 rounded-lg transition">
                    <svg class="h-5 w-5 text-green-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span class="text-sm font-medium text-gray-700">Organization Settings</span>
                </a>
            </div>
        </div>

        <!-- Recent Courses -->
        <div class="lg:col-span-2 bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold text-gray-800">Recent Courses</h3>
                <a href="{{ route('admin.courses.index') }}" class="text-sm text-primary-600 hover:text-mahogany-950">View All</a>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($recent_courses as $course)
                <div class="py-3 flex items-center justify-between gap-4">
                    <div class="flex items-center min-w-0">
                        @if($course->thumbnail_url)
                            <img loading="lazy" decoding="async" src="{{ $course->thumbnail_url }}" alt="" class="h-10 w-14 rounded object-cover flex-shrink-0">
                        @else
                            <div class="h-10 w-14 rounded bg-primary-100 flex-shrink-0"></div>
                        @endif
                        <div class="ml-3 min-w-0">
                            <a href="{{ route('admin.courses.content', $course) }}" class="text-sm font-medium text-gray-900 hover:text-primary-600 truncate block">{{ $course->title }}</a>
                            <p class="text-xs text-gray-500 truncate">{{ $course->teacher->name ?? '—' }} · {{ $course->chapters_count }} {{ Str::plural('chapter', $course->chapters_count) }} · {{ $course->enrollments_count }} {{ Str::plural('student', $course->enrollments_count) }}</p>
                        </div>
                    </div>
                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full flex-shrink-0
                        @if($course->status === 'published') bg-green-100 text-green-800
                        @elseif($course->status === 'draft') bg-gray-100 text-gray-700
                        @else bg-red-100 text-red-800 @endif">
                        {{ ucfirst($course->status) }}
                    </span>
                </div>
                @empty
                <p class="py-8 text-center text-sm text-gray-500">No courses yet. <a href="{{ route('admin.courses.create') }}" class="text-primary-600 hover:underline">Create your first course</a>.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Enrollments & Student Performance -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Recent Enrollments</h3>
            <div class="divide-y divide-gray-100">
                @forelse($recent_enrollments as $enrollment)
                <div class="py-3 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">{{ $enrollment->user->name ?? 'Deleted user' }}</p>
                        <p class="text-xs text-gray-500 truncate">
                            <a href="{{ route('admin.courses.students', $enrollment->course_id) }}" class="hover:text-primary-600">{{ $enrollment->course->title ?? '—' }}</a>
                        </p>
                    </div>
                    <div class="text-right flex-shrink-0">
                        <p class="text-xs text-gray-500">{{ optional($enrollment->enrolled_at)->diffForHumans() }}</p>
                        <span class="text-xs font-medium {{ $enrollment->status === 'completed' ? 'text-green-700' : ($enrollment->status === 'dropped' ? 'text-red-600' : 'text-primary-700') }}">{{ ucfirst($enrollment->status) }}</span>
                    </div>
                </div>
                @empty
                <p class="py-8 text-center text-sm text-gray-500">No enrollments yet. Open a course and use <span class="font-medium">Students</span> to enroll learners.</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold text-gray-800">Student Performance</h3>
                <a href="{{ route('admin.grading.index', ['status' => 'graded']) }}" class="text-sm text-primary-600 hover:text-mahogany-950">All attempts</a>
            </div>
            @if($top_students->isEmpty())
                <p class="py-8 text-center text-sm text-gray-500">No graded quiz attempts yet.</p>
            @else
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-xs font-medium text-gray-500 uppercase">
                        <th class="pb-2">Student</th>
                        <th class="pb-2 text-right">Attempts</th>
                        <th class="pb-2 text-right">Passed</th>
                        <th class="pb-2 text-right">Avg score</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($top_students as $student)
                    <tr>
                        <td class="py-2.5">
                            <a href="{{ route('admin.users.show', $student->id) }}" class="font-medium text-gray-900 hover:text-primary-600">{{ $student->name }}</a>
                        </td>
                        <td class="py-2.5 text-right text-gray-600">{{ $student->attempts_count }}</td>
                        <td class="py-2.5 text-right text-gray-600">{{ $student->passed_count }}</td>
                        <td class="py-2.5 text-right font-semibold {{ $student->avg_score >= 60 ? 'text-green-700' : 'text-red-600' }}">{{ round($student->avg_score, 1) }}%</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif
        </div>
    </div>

    <!-- Pending grading & Recent users -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Awaiting Review</h3>
            <div class="divide-y divide-gray-100">
                @forelse($pending_attempts as $attempt)
                <a href="{{ route('admin.grading.show', $attempt) }}" class="py-3 flex items-center justify-between gap-3 hover:bg-gray-50 -mx-2 px-2 rounded">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">{{ $attempt->user->name ?? '—' }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $attempt->quiz->title ?? '—' }}</p>
                    </div>
                    <span class="text-xs text-gray-400 flex-shrink-0">{{ optional($attempt->completed_at)->diffForHumans() }}</span>
                </a>
                @empty
                <p class="py-8 text-center text-sm text-gray-500">Nothing to grade.</p>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-2 bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold text-gray-800">Recent Users</h3>
                <a href="{{ route('admin.users.index') }}" class="text-sm text-primary-600 hover:text-mahogany-950">View All</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Email</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Role</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @forelse($recent_users as $user)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="h-8 w-8 rounded-full bg-gray-200 flex items-center justify-center">
                                            <span class="text-gray-600 text-xs font-semibold">{{ strtoupper(substr($user->name, 0, 2)) }}</span>
                                        </div>
                                        <p class="ml-3 text-sm font-medium text-gray-900">{{ $user->name }}</p>
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">{{ $user->email }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-primary-100 text-primary-800">
                                        {{ ucfirst(str_replace('_', ' ', $user->role)) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full {{ $user->is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                                        {{ $user->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-sm text-gray-500">No users found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Organization Info -->
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-4">Organization Information</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <p class="text-sm text-gray-500">License Key</p>
                <p class="text-sm font-mono bg-gray-100 px-2 py-1 rounded mt-1 break-all">{{ $organization->license_key }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500">Status</p>
                <p class="mt-1">
                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full {{ $organization->status === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                        {{ ucfirst($organization->status) }}
                    </span>
                </p>
            </div>
            <div>
                <p class="text-sm text-gray-500">Email</p>
                <p class="text-sm text-gray-900 mt-1">{{ $organization->email ?? 'Not set' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500">Phone</p>
                <p class="text-sm text-gray-900 mt-1">{{ $organization->phone ?? 'Not set' }}</p>
            </div>
        </div>
    </div>
</div>
@endsection
