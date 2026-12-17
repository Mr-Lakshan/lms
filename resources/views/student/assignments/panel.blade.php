{{-- Submission panel in the lesson player. Needs $assignment, $submission (nullable), $course, $lesson, $isPreview. --}}
@php
    $check = $assignment->canSubmit($submission);
    $files = $submission ? $submission->fileList() : [];
    $extensions = $assignment->extensions();
    $showForm = ! $isPreview && $check['ok'];
    $kb = fn ($bytes) => \App\Models\Assignment::formatKb(max(1, (int) round($bytes / 1024)));
@endphp

<div class="rounded-xl border border-gray-200 overflow-hidden" id="submission">
    <div class="px-6 py-4 bg-gray-50 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold text-gray-900">Your submission</h2>
        @if($submission)
            <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $submission->status_color }}">{{ $submission->status_label }}</span>
        @elseif($assignment->isClosed())
            <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">Missed</span>
        @elseif($assignment->isPastDue())
            <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">Overdue</span>
        @elseif($assignment->due_at)
            <span class="text-xs text-gray-600">Due {{ $assignment->due_at->diffForHumans() }}</span>
        @endif
    </div>

    <div class="p-6 space-y-5">
        @if($errors->any())
            <div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif

        {{-- Grade / feedback --}}
        @if($submission && ($submission->isGraded() || $submission->isReturned()))
            <div class="p-4 rounded-lg {{ $submission->isReturned() ? 'bg-blue-50 border border-blue-100' : ($submission->passed === false ? 'bg-red-50 border border-red-100' : 'bg-green-50 border border-green-100') }}">
                @if($submission->isGraded())
                    <p class="text-2xl font-bold text-gray-900">{{ $submission->score_label }}
                        <span class="text-base font-medium text-gray-600">({{ rtrim(rtrim(number_format((float) $submission->percentage, 1), '0'), '.') }}%)</span>
                    </p>
                    <p class="text-sm text-gray-700">
                        {{ $submission->passed === false ? 'Not passed' . ($assignment->pass_marks !== null ? " — the pass mark is {$assignment->pass_marks}." : '.') : 'Passed' }}
                        @if($submission->penalty_percent) · includes a {{ $submission->penalty_percent }}% late penalty @endif
                    </p>
                @else
                    <p class="font-semibold text-blue-900">Your teacher has returned this work for changes.</p>
                    <p class="text-sm text-blue-800">Read the feedback below, update your work and submit again.</p>
                @endif
                @if($submission->feedback)
                    <div class="mt-3 pt-3 border-t border-black/5">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Feedback{{ $submission->grader ? ' from ' . $submission->grader->name : '' }}</p>
                        <p class="mt-1 text-gray-800 whitespace-pre-line">{{ $submission->feedback }}</p>
                    </div>
                @endif
            </div>
        @endif

        {{-- What was handed in --}}
        @if($submission)
            <div class="text-sm text-gray-600">
                Submitted {{ \App\Support\Regional::format($submission->submitted_at, 'M j, Y g:i A') }}
                @if($submission->is_late)<span class="ml-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">Late</span>@endif
                @if($submission->attempt > 1) · attempt {{ $submission->attempt }} @endif
            </div>
            @unless($showForm)
                @if($submission->text_answer)
                    <div class="p-4 bg-gray-50 rounded-lg text-gray-800 whitespace-pre-line break-words">{{ $submission->text_answer }}</div>
                @endif
                @if($submission->link_url)
                    <a href="{{ $submission->link_url }}" target="_blank" rel="noopener noreferrer nofollow" class="block p-3 bg-gray-50 rounded-lg text-primary-700 hover:underline break-all">{{ $submission->link_url }}</a>
                @endif
                @foreach($files as $file)
                    <a href="{{ route('assignments.submissions.file', [$submission, $file['index']]) }}" class="flex items-center justify-between gap-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100">
                        <span class="text-sm font-medium text-gray-900 truncate">{{ $file['name'] }}</span>
                        <span class="shrink-0 text-xs text-gray-500">{{ $kb($file['size']) }}</span>
                    </a>
                @endforeach
            @endunless
        @endif

        {{-- Form --}}
        @if($isPreview)
            <p class="text-sm text-gray-600">Enroll in the course to submit this assignment.</p>
        @elseif(! $check['ok'])
            @if(! $submission || ! $submission->isGraded())
                <p class="text-sm text-gray-600">{{ $check['reason'] }}</p>
            @endif
        @else
            <form method="POST" action="{{ route('student.assignments.submit', [$course, $lesson]) }}" enctype="multipart/form-data" class="space-y-5"
                x-data="{ picked: [], busy: false }" x-on:submit="busy = true">
                @csrf

                @if($assignment->acceptsText())
                <div>
                    <label for="text_answer" class="block text-sm font-medium text-gray-700 mb-1">Your answer{{ $assignment->submission_type === 'text' ? '' : ' (optional if you attach a file)' }}</label>
                    <textarea id="text_answer" name="text_answer" rows="10" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">{{ old('text_answer', $submission?->text_answer) }}</textarea>
                </div>
                @endif

                @if($assignment->acceptsLink())
                <div>
                    <label for="link_url" class="block text-sm font-medium text-gray-700 mb-1">Link to your work</label>
                    <input type="url" id="link_url" name="link_url" value="{{ old('link_url', $submission?->link_url) }}" placeholder="https://" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    <p class="mt-1 text-xs text-gray-500">Make sure your teacher can open it (e.g. "anyone with the link can view").</p>
                </div>
                @endif

                @if($assignment->acceptsFiles())
                <div>
                    <p class="block text-sm font-medium text-gray-700 mb-1">Files</p>
                    @if($files)
                    <ul class="mb-3 divide-y divide-gray-100 border border-gray-200 rounded-lg">
                        @foreach($files as $file)
                        <li class="flex items-center justify-between gap-3 px-3 py-2">
                            <a href="{{ route('assignments.submissions.file', [$submission, $file['index']]) }}" class="text-sm text-gray-900 hover:text-primary-700 truncate">{{ $file['name'] }} <span class="text-xs text-gray-500">· {{ $kb($file['size']) }}</span></a>
                            <label class="shrink-0 flex items-center gap-1 text-xs text-red-600">
                                <input type="checkbox" name="remove_files[]" value="{{ $file['index'] }}" class="rounded text-red-600 focus:ring-red-500"> Remove
                            </label>
                        </li>
                        @endforeach
                    </ul>
                    @endif
                    <input type="file" name="files[]" {{ $assignment->max_files > 1 ? 'multiple' : '' }}
                        accept="{{ collect($extensions)->map(fn ($e) => '.' . $e)->implode(',') }}"
                        x-on:change="picked = Array.from($event.target.files).map(f => f.name)"
                        class="block w-full text-sm text-gray-700 file:mr-3 file:px-4 file:py-2 file:rounded-lg file:border-0 file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                    <p class="mt-1 text-xs text-gray-500">
                        {{ strtoupper(implode(', ', $extensions)) }} · up to {{ \App\Models\Assignment::formatKb($assignment->max_file_kb) }} each
                        · {{ $assignment->max_files }} {{ \Illuminate\Support\Str::plural('file', $assignment->max_files) }} max
                    </p>
                </div>
                @endif

                @if($assignment->isPastDue() && ! $submission?->isReturned())
                    <p class="p-3 rounded-lg bg-red-50 text-sm text-red-800">
                        The due date has passed. Your work will be marked late{{ $assignment->late_penalty_percent ? " and a {$assignment->late_penalty_percent}% penalty may apply" : '' }}.
                    </p>
                @endif

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" x-bind:disabled="busy" class="px-6 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700 disabled:opacity-60">
                        <span x-show="!busy">{{ $submission ? 'Resubmit' : 'Submit assignment' }}</span>
                        <span x-show="busy" x-cloak>Uploading…</span>
                    </button>
                    @if($submission && $submission->isSubmitted())
                        <span class="text-xs text-gray-500">You can change your work until your teacher grades it.</span>
                    @endif
                </div>
            </form>
        @endif

        <p class="text-xs text-gray-500">
            This lesson is completed when your teacher grades the assignment{{ $assignment->pass_marks !== null ? " with {$assignment->pass_marks} marks or more" : '' }}.
        </p>
    </div>
</div>
