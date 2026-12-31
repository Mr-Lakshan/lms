@extends('layouts.student')

@section('title', $course->title)

@section('content')
@php
    $aiChatCourse = $course; // study assistant context
@endphp
@php
    $enrolled = $enrollment && $enrollment->grantsAccess();
    $pct = $enrolled ? (int) round((float) $enrollment->progress_percentage) : 0;
    $byChapter = $items->where('type', 'lesson')->groupBy(fn ($i) => $i['chapter']->id);
    $courseQuizzes = $items->where('type', 'quiz');
    $lessonCount = $items->where('type', 'lesson')->count();
    $typeIcon = [
        'video' => 'M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'pdf' => 'M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z',
        'text' => 'M4 6h16M4 12h16M4 18h7',
        'link' => 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1',
        'quiz' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
        'assignment' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z',
    ];
@endphp
<div class="space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('student.courses.index') }}" class="hover:text-primary-600">Courses</a>
        <span class="mx-2">/</span>
        <span class="text-gray-700 font-medium">{{ $course->title }}</span>
    </nav>

    <!-- Header -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="grid grid-cols-1 lg:grid-cols-3">
            <div class="lg:col-span-2 p-6 sm:p-8">
                <p class="text-xs font-semibold uppercase tracking-wide text-primary-600">{{ ucfirst($course->level) }}</p>
                <h1 class="mt-1 text-3xl font-bold text-gray-900">{{ $course->title }}</h1>
                @if($course->teacher)
                <p class="mt-2 text-sm text-gray-600">Taught by <span class="font-medium text-gray-900">{{ $course->teacher->name }}</span>
                    @if($teacherMessageUrl) · <a href="{{ $teacherMessageUrl }}" class="text-primary-600 hover:underline">Message teacher</a>@endif
                </p>
                @endif
                <div class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm text-gray-600">
                    <span>{{ $lessonCount }} {{ Str::plural('lesson', $lessonCount) }}</span>
                    @if($totalMinutes)<span>{{ $totalMinutes >= 60 ? floor($totalMinutes / 60) . 'h ' . ($totalMinutes % 60) . 'm' : $totalMinutes . 'm' }} of content</span>@endif
                    @if($courseQuizzes->count())<span>{{ $courseQuizzes->count() }} final {{ Str::plural('assessment', $courseQuizzes->count()) }}</span>@endif
                    @if($course->duration_hours)<span>~{{ $course->duration_hours }} hours</span>@endif
                </div>
                @if($course->description)
                <div class="mt-6 text-gray-700 leading-relaxed whitespace-pre-line">{{ $course->description }}</div>
                @endif
            </div>

            <!-- Action panel -->
            <div class="bg-cream-100 lg:border-l border-gray-200 p-6 sm:p-8 flex flex-col">
                @if($course->thumbnail_url)
                    <img loading="lazy" decoding="async" src="{{ $course->thumbnail_url }}" alt="" class="w-full h-40 object-cover rounded-lg mb-5">
                @endif

                @if($enrolled)
                    <p class="text-sm font-medium text-gray-700">{{ $enrollment->isCompleted() ? 'Course completed' : 'Your progress' }}</p>
                    <div class="mt-2 flex items-center gap-3">
                        <div class="flex-1 h-2.5 bg-white rounded-full overflow-hidden border border-gray-200">
                            <div class="h-full rounded-full {{ $enrollment->isCompleted() ? 'bg-green-600' : 'bg-primary-600' }}" style="width: {{ $pct }}%"></div>
                        </div>
                        <span class="text-sm font-semibold text-gray-900">{{ $pct }}%</span>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">{{ count(array_filter($status)) }} of {{ count($status) }} items done</p>

                    @if($resume)
                    <a href="{{ \App\Http\Controllers\Student\CourseController::itemUrl($course, $resume) }}"
                        class="mt-5 block text-center px-5 py-3 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">
                        {{ $enrollment->isCompleted() ? 'Review course' : ($pct > 0 ? 'Continue learning' : 'Start course') }}
                    </a>
                    @if(! $enrollment->isCompleted())
                    <p class="mt-2 text-xs text-gray-500 text-center truncate">Next: {{ $resume['model']->title }}</p>
                    @endif
                    @endif

                    @php
                        $nextLive = $enrolled ? $course->liveClasses()->upcoming()->orderBy('starts_at')->get()->first(fn ($c) => ! $c->hasEnded()) : null;
                    @endphp
                    @if($nextLive)
                    <a href="{{ route('student.live-classes.show', $nextLive) }}" class="mt-3 block p-3 rounded-lg border {{ $nextLive->isLive() ? 'border-red-300 bg-red-50' : 'border-gray-200 bg-gray-50' }} hover:bg-white">
                        <span class="block text-xs font-semibold uppercase tracking-wide {{ $nextLive->isLive() ? 'text-red-700' : 'text-gray-500' }}">{{ $nextLive->isLive() ? 'Live now' : 'Next live class' }}</span>
                        <span class="block text-sm font-semibold text-gray-900">{{ $nextLive->title }}</span>
                        <span class="block text-xs text-gray-600">@datetime($nextLive->starts_at) · {{ $nextLive->platformName() }}</span>
                    </a>
                    @endif

                    @if($course->forum_enabled)
                    <a href="{{ route('forum.index', $course) }}" class="mt-3 block text-center px-5 py-3 bg-white border border-gray-300 text-gray-700 rounded-lg font-semibold hover:bg-gray-50">
                        Course discussion
                    </a>
                    @endif

                    @if($certificate)
                    <a href="{{ route('student.certificates.show', $certificate) }}" class="mt-3 block text-center px-5 py-3 bg-white border border-amber-300 text-amber-800 rounded-lg font-semibold hover:bg-amber-50">
                        View certificate
                    </a>
                    @endif

                    @if(! $enrollment->isCompleted())
                    <form method="POST" action="{{ route('student.courses.unenroll', $course) }}" class="mt-auto pt-6 text-center"
                        onsubmit="return confirm('Leave this course? Your progress is kept if you come back later.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-xs text-gray-500 hover:text-red-600 underline">Leave course</button>
                    </form>
                    @endif
                @else
                    <p class="text-2xl font-bold {{ $course->isFree() ? 'text-green-700' : 'text-gray-900' }}">{{ $course->isFree() ? 'Free' : config('lms.currency_symbol', '$') . number_format((float) $course->price, 2) }}</p>
                    @if($canEnroll['ok'])
                        <form method="POST" action="{{ route('student.courses.enroll', $course) }}" class="mt-4">
                            @csrf
                            <button type="submit" class="w-full px-5 py-3 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">
                                {{ $enrollment && $enrollment->status === 'dropped' ? 'Rejoin course' : 'Enroll now' }}
                            </button>
                        </form>
                        @if($enrollment && $enrollment->status === 'dropped')
                            <p class="mt-2 text-xs text-gray-500 text-center">Your earlier progress will be restored.</p>
                        @endif
                    @elseif(! empty($canEnroll['paid']) && ! $course->isFull())
                        {{-- Paid course: plan, buy, or see plans (Phase 13.3) --}}
                        @if($enrollment?->needsRenewal())
                            <p class="mt-4 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-3">Your plan has ended. Renew it to continue where you left off.</p>
                        @endif
                        @if($buy['plan'])
                            <form method="POST" action="{{ route('student.courses.enroll-plan', $course) }}" class="mt-4">
                                @csrf
                                <button type="submit" class="w-full px-5 py-3 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Enroll with your plan</button>
                            </form>
                            <p class="mt-2 text-xs text-gray-500 text-center">Included in {{ $buy['plan']->plan_name }} (until @date($buy['plan']->ends_at))</p>
                        @elseif($buy['can_pay'])
                            <form method="POST" action="{{ route('student.courses.buy', $course) }}" class="mt-4">
                                @csrf
                                <button type="submit" class="w-full px-5 py-3 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Buy for {{ \App\Support\Money::format($course->price, auth()->user()->organization->currencyCode()) }}</button>
                            </form>
                            <p class="mt-2 text-xs text-gray-500 text-center">Secure online payment · invoice included</p>
                        @else
                            <p class="mt-4 text-sm text-gray-600 bg-white border border-gray-200 rounded-lg p-3">This is a paid course. Online payment isn't set up yet; please ask your school to enroll you.</p>
                        @endif
                        @if(! $buy['plan'] && $buy['plans']->isNotEmpty() && $buy['can_pay'])
                            @php $cheapest = $buy['plans']->first(); @endphp
                            <a href="{{ route('student.plans') }}" class="mt-3 block text-center text-sm text-primary-700 hover:underline">Or get it with a plan, from {{ \App\Support\Money::format($cheapest->price, auth()->user()->organization->currencyCode()) }} {{ $cheapest->perLabel() }}</a>
                        @endif
                    @else
                        <p class="mt-4 text-sm text-gray-600 bg-white border border-gray-200 rounded-lg p-3">{{ $canEnroll['reason'] }}</p>
                    @endif
                    @if($errors->has('payment'))
                        <p class="mt-3 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg p-3">{{ $errors->first('payment') }}</p>
                    @endif
                    @if($course->max_students)
                        <p class="mt-3 text-xs text-gray-500 text-center">Limited to {{ $course->max_students }} students</p>
                    @endif
                @endif
            </div>
        </div>
    </div>

    @if($announcements->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h2 class="text-xl font-bold text-gray-900">Announcements</h2></div>
        <div class="divide-y divide-gray-100">
            @foreach($announcements as $announcement)
                @include('partials.announcement-card', ['announcement' => $announcement, 'showCourse' => false])
            @endforeach
        </div>
    </div>
    @endif

    <!-- Outline -->
    <div class="bg-white rounded-xl shadow-sm p-6 sm:p-8">
        <h2 class="text-xl font-bold text-gray-900">Course content</h2>

        @if($items->isEmpty())
            <p class="mt-4 text-sm text-gray-500">Lessons will appear here soon.</p>
        @endif

        <div class="mt-4 space-y-4">
            @foreach($byChapter as $chapterItems)
            @php $chapter = $chapterItems->first()['chapter']; @endphp
            <div class="border border-gray-200 rounded-lg overflow-hidden" x-data="{ open: true }">
                <button type="button" @click="open = !open" class="w-full flex items-center justify-between px-5 py-3 bg-gray-50 text-left">
                    <span class="font-semibold text-gray-900">{{ $chapter->title }}</span>
                    <span class="text-xs text-gray-500">
                        @if($enrolled){{ collect($chapterItems)->filter(fn ($i) => $status[$i['key']] ?? false)->count() }}/@endif{{ $chapterItems->count() }} lessons
                    </span>
                </button>
                <ul x-show="open" class="divide-y divide-gray-100">
                    @foreach($chapterItems as $item)
                    @php
                        $lesson = $item['model'];
                        $done = $status[$item['key']] ?? false;
                        $open = $enrolled || $lesson->is_free;
                    @endphp
                    <li>
                        @if($open)<a href="{{ route('student.courses.lesson', [$course, $lesson]) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-gray-50">@else<div class="flex items-center gap-3 px-5 py-3 text-gray-400">@endif
                            @if($done)
                                <svg class="w-5 h-5 text-green-600 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                            @else
                                <svg class="w-5 h-5 {{ $open ? 'text-gray-400' : 'text-gray-300' }} flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $typeIcon[$lesson->content_type] ?? $typeIcon['text'] }}"/></svg>
                            @endif
                            <span class="flex-1 text-sm {{ $open ? 'text-gray-800' : '' }}">{{ $lesson->title }}</span>
                            @if($lesson->is_free && ! $enrolled)<span class="text-xs font-medium text-green-700 bg-green-50 px-2 py-0.5 rounded-full">Free preview</span>@endif
                            @if($lesson->isAssignment() && $lesson->assignment?->is_published && $lesson->assignment->due_at)<span class="text-xs {{ ! $done && $lesson->assignment->isPastDue() ? 'text-red-600' : 'text-gray-400' }}">Due {{ \App\Support\Regional::format($lesson->assignment->due_at, 'M j') }}</span>@endif
                            @if($lesson->duration_minutes)<span class="text-xs text-gray-400">{{ $lesson->formatted_duration }}</span>@endif
                            @unless($open)
                                <svg class="w-4 h-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            @endunless
                        @if($open)</a>@else</div>@endif
                    </li>
                    @endforeach
                </ul>
            </div>
            @endforeach

            @if($courseQuizzes->count())
            <div class="border border-gray-200 rounded-lg overflow-hidden">
                <div class="px-5 py-3 bg-gray-50 font-semibold text-gray-900">Final assessment</div>
                <ul class="divide-y divide-gray-100">
                    @foreach($courseQuizzes as $item)
                    @php $done = $status[$item['key']] ?? false; @endphp
                    <li>
                        @if($enrolled)<a href="{{ route('student.courses.quiz', [$course, $item['model']]) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-gray-50">@else<div class="flex items-center gap-3 px-5 py-3 text-gray-400">@endif
                            @if($done)
                                <svg class="w-5 h-5 text-green-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                            @else
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $typeIcon['quiz'] }}"/></svg>
                            @endif
                            <span class="flex-1 text-sm {{ $enrolled ? 'text-gray-800' : '' }}">{{ $item['model']->title }}</span>
                            <span class="text-xs text-gray-400">{{ $item['model']->passing_score }}% to pass</span>
                        @if($enrolled)</a>@else</div>@endif
                    </li>
                    @endforeach
                </ul>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
