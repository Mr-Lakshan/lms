@extends('layouts.student')

@section('title', 'Assignments')

@section('content')
@php
    $url = fn ($a) => route('student.courses.lesson', [$a->course_id, $a->lesson_id]) . '#submission';
@endphp
<div class="space-y-8">
    <div>
        <h1 class="text-3xl font-bold text-gray-900">Assignments</h1>
        <p class="mt-2 text-sm text-gray-600">Work to hand in for your courses, and your grades.</p>
    </div>

    <!-- To do -->
    <section>
        <h2 class="text-lg font-semibold text-gray-900 mb-3">To do <span class="text-gray-400 font-normal">({{ $todo->count() }})</span></h2>
        <div class="bg-white rounded-xl shadow-sm divide-y divide-gray-100 overflow-hidden">
            @forelse($todo as $a)
            @php
                $sub = $a->mySubmission;
                $returned = $sub?->isReturned();
                $closed = ! $returned && $a->isClosed();
                $overdue = ! $returned && ! $closed && $a->isPastDue();
                $soon = ! $returned && $a->due_at && ! $a->isPastDue() && $a->due_at->lt(now()->addDays(2));
            @endphp
            <a href="{{ $url($a) }}" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-4 hover:bg-cream-100 {{ $closed ? 'opacity-70' : '' }}">
                <div class="min-w-0">
                    <p class="font-semibold text-gray-900 truncate">{{ $a->title }}</p>
                    <p class="text-sm text-gray-500 truncate">{{ $a->course->title }}</p>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    @if($returned)
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">Returned for changes</span>
                    @elseif($closed)
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">Missed · closed</span>
                    @elseif($overdue)
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">Overdue · late work accepted</span>
                    @elseif($soon)
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Due {{ $a->due_at->diffForHumans() }}</span>
                    @endif
                    <span class="text-sm text-gray-600 whitespace-nowrap">{{ $a->due_at ? 'Due ' . \App\Support\Regional::format($a->due_at, 'M j, g:i A') : 'No deadline' }}</span>
                </div>
            </a>
            @empty
            <p class="px-5 py-10 text-center text-sm text-gray-500">Nothing to hand in right now.</p>
            @endforelse
        </div>
    </section>

    <!-- Submitted -->
    @if($submitted->isNotEmpty())
    <section>
        <h2 class="text-lg font-semibold text-gray-900 mb-3">Waiting for grading <span class="text-gray-400 font-normal">({{ $submitted->count() }})</span></h2>
        <div class="bg-white rounded-xl shadow-sm divide-y divide-gray-100 overflow-hidden">
            @foreach($submitted as $a)
            <a href="{{ $url($a) }}" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-4 hover:bg-cream-100">
                <div class="min-w-0">
                    <p class="font-semibold text-gray-900 truncate">{{ $a->title }}</p>
                    <p class="text-sm text-gray-500 truncate">{{ $a->course->title }}</p>
                </div>
                <span class="text-sm text-gray-600 shrink-0">
                    Submitted {{ $a->mySubmission->submitted_at?->diffForHumans() }}
                    @if($a->mySubmission->is_late)<span class="ml-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">Late</span>@endif
                </span>
            </a>
            @endforeach
        </div>
    </section>
    @endif

    <!-- Graded -->
    @if($graded->isNotEmpty())
    <section>
        <h2 class="text-lg font-semibold text-gray-900 mb-3">Graded <span class="text-gray-400 font-normal">({{ $graded->count() }})</span></h2>
        <div class="bg-white rounded-xl shadow-sm divide-y divide-gray-100 overflow-hidden">
            @foreach($graded as $a)
            @php $sub = $a->mySubmission->setRelation('assignment', $a); @endphp
            <a href="{{ $url($a) }}" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-4 hover:bg-cream-100">
                <div class="min-w-0">
                    <p class="font-semibold text-gray-900 truncate">{{ $a->title }}</p>
                    <p class="text-sm text-gray-500 truncate">{{ $a->course->title }} · graded {{ $sub->graded_at?->diffForHumans() }}</p>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $sub->status_color }}">{{ $sub->passed === false ? 'Not passed' : 'Passed' }}</span>
                    <span class="text-lg font-bold text-gray-900">{{ $sub->score_label }}</span>
                </div>
            </a>
            @endforeach
        </div>
    </section>
    @endif
</div>
@endsection
