@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Grade assignment')

@section('content')
@php
    $penalty = $submission->is_late ? (int) $assignment->late_penalty_percent : 0;
    $marksValue = old('marks', $submission->marks_awarded !== null ? rtrim(rtrim(number_format((float) $submission->marks_awarded, 2), '0'), '.') : '');
@endphp
<div class="max-w-5xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500 flex flex-wrap items-center gap-x-2">
        <a href="{{ route('admin.assignments.index') }}" class="hover:text-primary-600">Assignment grading</a>
        <span>/</span>
        <a href="{{ route('admin.assignments.index', ['assignment' => $assignment->id, 'status' => 'all']) }}" class="hover:text-primary-600">{{ $assignment->title }}</a>
        <span>/</span>
        <span class="text-gray-700 font-medium">{{ $submission->user->name ?? 'Student' }}</span>
    </nav>

    <!-- Summary -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ $submission->user->name ?? 'Deleted user' }}</h1>
                <p class="text-sm text-gray-500">{{ $submission->user->email ?? '' }}</p>
                <p class="mt-2 text-sm text-gray-600">
                    {{ $assignment->title }} · {{ $assignment->course->title }}
                    @if($submission->attempt > 1) · attempt {{ $submission->attempt }} @endif
                </p>
                <p class="mt-1 text-sm text-gray-600">
                    Submitted {{ \App\Support\Regional::format($submission->submitted_at, 'M j, Y g:i A') }}
                    @if($assignment->due_at)
                        · due {{ \App\Support\Regional::format($assignment->due_at, 'M j, Y g:i A') }}
                    @endif
                    @if($submission->is_late)
                        <span class="ml-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                            Late by {{ $submission->submitted_at->diffForHumans($assignment->due_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) }}
                        </span>
                    @endif
                </p>
            </div>
            <div class="text-left md:text-right">
                <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $submission->status_color }}">{{ $submission->status_label }}</span>
                @if($submission->score_label)
                    <p class="mt-2 text-3xl font-bold text-gray-900">{{ $submission->score_label }}</p>
                    <p class="text-sm text-gray-500">
                        {{ rtrim(rtrim(number_format((float) $submission->percentage, 1), '0'), '.') }}%
                        @if($assignment->pass_marks !== null) · pass mark {{ $assignment->pass_marks }} @endif
                        @if($submission->penalty_percent) · {{ $submission->penalty_percent }}% late penalty @endif
                    </p>
                @endif
                @if($submission->grader)
                    <p class="mt-1 text-xs text-gray-400">{{ $submission->isReturned() ? 'Returned' : 'Graded' }} by {{ $submission->grader->name }} {{ ($submission->graded_at ?? $submission->returned_at)?->diffForHumans() }}</p>
                @endif
            </div>
        </div>
    </div>

    <form id="ai-submission" method="POST" action="{{ route('admin.grading.ai.submission', $submission) }}" class="hidden">@csrf</form>

    <div class="grid grid-cols-1 lg:grid-cols-[1fr_22rem] gap-6 items-start">
        <!-- The work -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100">
                <h2 class="font-semibold text-gray-900">Submitted work</h2>
                <p class="text-xs text-gray-500">{{ $assignment->submission_type_label }}</p>
            </div>
            <div class="p-6 space-y-5">
                @if($submission->text_answer)
                    <div class="p-4 bg-gray-50 rounded-lg text-gray-800 whitespace-pre-line break-words">{{ $submission->text_answer }}</div>
                @endif

                @if($submission->link_url)
                    <a href="{{ $submission->link_url }}" target="_blank" rel="noopener noreferrer nofollow" class="flex items-center gap-2 p-4 bg-gray-50 rounded-lg text-primary-700 hover:bg-gray-100 break-all">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        {{ $submission->link_url }}
                    </a>
                @endif

                @if($files = $submission->fileList())
                    <ul class="divide-y divide-gray-100 border border-gray-200 rounded-lg">
                        @foreach($files as $file)
                        <li class="flex items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0 flex items-center gap-3">
                                <span class="shrink-0 w-10 h-10 rounded-lg bg-primary-50 text-primary-700 text-xs font-bold flex items-center justify-center uppercase">{{ \Illuminate\Support\Str::limit(pathinfo($file['name'], PATHINFO_EXTENSION), 4, '') }}</span>
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900 truncate">{{ $file['name'] }}</p>
                                    <p class="text-xs text-gray-500">{{ \App\Models\Assignment::formatKb(max(1, (int) round($file['size'] / 1024))) }}</p>
                                </div>
                            </div>
                            <a href="{{ route('assignments.submissions.file', [$submission, $file['index']]) }}" class="shrink-0 px-3 py-1.5 text-sm font-medium text-primary-700 border border-primary-200 rounded-lg hover:bg-primary-50">Download</a>
                        </li>
                        @endforeach
                    </ul>
                @endif

                @if($submission->text_answer)
                    @include('orgadmin.grading._ai-review', [
                        'similarity' => $similarity,
                        'review' => $submission->ai_review,
                        'formId' => 'ai-submission',
                        'pointsField' => '#marks',
                        'feedbackField' => '#feedback',
                        'unit' => 'marks',
                    ])
                @elseif($aiGrading && ($files || $submission->link_url))
                    <p class="text-xs text-gray-500">The AI grading assistant reads typed answers only, not attached files or links.</p>
                @endif

                @if(! $submission->text_answer && ! $submission->link_url && ! $files)
                    <p class="text-sm text-gray-500">Nothing was attached.</p>
                @endif

                @if($assignment->instructions)
                <details class="text-sm">
                    <summary class="cursor-pointer text-gray-600 hover:text-gray-900">Assignment instructions</summary>
                    <div class="mt-2 p-4 bg-gray-50 rounded-lg text-gray-700 whitespace-pre-line">{{ $assignment->instructions }}</div>
                </details>
                @endif
            </div>
        </section>

        <!-- Grade form -->
        <form method="POST" action="{{ route('admin.assignments.submissions.grade', $submission) }}" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-5 lg:sticky lg:top-6"
            x-data="{ marks: @js($marksValue), waive: @js((bool) old('waive_penalty', $submission->is_late && $submission->isGraded() && ! $submission->penalty_percent && $penalty)), max: {{ $assignment->max_marks }}, penalty: {{ $penalty }} }">
            <h2 class="font-semibold text-gray-900">{{ $submission->isGraded() ? 'Change grade' : 'Grade' }}</h2>
            @csrf
            @method('PUT')

            @if($errors->any())
                <div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
            @endif

            <div>
                <label for="marks" class="block text-sm font-medium text-gray-700 mb-1">Marks (out of {{ $assignment->max_marks }})</label>
                <input type="number" id="marks" name="marks" step="0.5" min="0" max="{{ $assignment->max_marks }}" x-model="marks"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
            </div>

            @if($penalty)
            <div class="p-3 rounded-lg bg-red-50 text-sm text-red-800 space-y-2">
                <p>Submitted late: <strong>{{ $penalty }}%</strong> penalty.</p>
                <p x-show="marks !== '' && !waive">Final: <strong x-text="(Math.round(marks * (100 - penalty)) / 100).toString()"></strong> / {{ $assignment->max_marks }}</p>
                <label class="flex items-center gap-2 text-gray-700">
                    <input type="checkbox" name="waive_penalty" value="1" x-model="waive" class="rounded text-primary-600 focus:ring-primary-500">
                    Waive the late penalty
                </label>
            </div>
            @endif

            <div>
                <label for="feedback" class="block text-sm font-medium text-gray-700 mb-1">Feedback for the student</label>
                <textarea id="feedback" name="feedback" rows="7" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500" placeholder="What went well, what to improve…">{{ old('feedback', $submission->feedback) }}</textarea>
            </div>

            <div class="space-y-2">
                <button type="submit" name="action" value="grade" class="w-full px-4 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Save grade</button>
                @if($nextId)
                <button type="submit" name="action" value="grade" onclick="this.form.querySelector('[name=next]').value=1" class="w-full px-4 py-2.5 bg-white border border-primary-200 text-primary-700 rounded-lg font-medium hover:bg-primary-50">Save &amp; grade next</button>
                @endif
                <input type="hidden" name="next" value="0">
                @unless($submission->isReturned())
                <button type="submit" name="action" value="return" class="w-full px-4 py-2.5 bg-white border border-gray-300 text-gray-700 rounded-lg font-medium hover:bg-gray-50"
                    onclick="return document.getElementById('feedback').value.trim() !== '' || (alert('Write feedback explaining what to change.'), false)">
                    Return for changes
                </button>
                <p class="text-xs text-gray-500">Returning sends your feedback and lets the student resubmit, even after the deadline.</p>
                @endunless
            </div>
        </form>
    </div>
</div>
@endsection
