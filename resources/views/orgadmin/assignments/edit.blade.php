@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Assignment - ' . $assignment->title)

@section('content')
@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    // Shown in the viewer's timezone; old() values come back in the app timezone.
    $dt = fn ($d) => \App\Support\Regional::input($d);
    $defaultExt = str_replace(',', ', ', config('lms.assignments.default_extensions'));
@endphp
<div class="max-w-5xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500 flex flex-wrap items-center gap-x-2">
        <a href="{{ route('admin.courses.index') }}" class="hover:text-primary-600">Courses</a>
        <span>/</span>
        <a href="{{ route('admin.courses.content', $course) }}" class="hover:text-primary-600">{{ $course->title }}</a>
        <span>/</span>
        <span class="text-gray-700 font-medium">Assignment</span>
    </nav>

    <!-- Header -->
    <div class="bg-gradient-to-r from-primary-600 to-mahogany-700 rounded-lg shadow-lg p-6 sm:p-8 text-white">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <p class="text-sm text-cream-100">{{ $lesson->chapter->title }}</p>
                <h1 class="text-2xl sm:text-3xl font-bold">{{ $assignment->title }}</h1>
                <p class="mt-2 text-sm">
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $assignment->is_published ? 'bg-green-100 text-green-800' : 'bg-white/20 text-white' }}">
                        {{ $assignment->is_published ? 'Published' : 'Draft — students can\'t see it yet' }}
                    </span>
                    @if($assignment->due_at)<span class="ml-2 text-cream-100">Due {{ \App\Support\Regional::format($assignment->due_at, 'M j, Y g:i A') }}</span>@endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.lessons.preview', $lesson) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 rounded-lg text-sm font-medium">Preview</a>
                <a href="{{ route('admin.assignments.index', ['assignment' => $assignment->id, 'status' => 'all']) }}" class="px-4 py-2 bg-white text-primary-700 hover:bg-cream-100 rounded-lg text-sm font-semibold">
                    Submissions @if($stats['pending'])<span class="ml-1 px-1.5 rounded-full bg-amber-100 text-amber-800 text-xs">{{ $stats['pending'] }} to grade</span>@endif
                </a>
            </div>
        </div>
        <dl class="mt-6 grid grid-cols-2 sm:grid-cols-5 gap-4 text-sm">
            <div><dt class="text-cream-100">Students</dt><dd class="text-xl font-semibold">{{ $stats['enrolled'] }}</dd></div>
            <div><dt class="text-cream-100">Submitted</dt><dd class="text-xl font-semibold">{{ $stats['submitted'] }}</dd></div>
            <div><dt class="text-cream-100">To grade</dt><dd class="text-xl font-semibold">{{ $stats['pending'] }}</dd></div>
            <div><dt class="text-cream-100">Late</dt><dd class="text-xl font-semibold">{{ $stats['late'] }}</dd></div>
            <div><dt class="text-cream-100">Average</dt><dd class="text-xl font-semibold">{{ $stats['graded'] ? $stats['average'] . '%' : '—' }}</dd></div>
        </dl>
    </div>

    @if($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
            <p class="font-semibold">Please fix the following:</p>
            <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.lessons.assignment.update', $lesson) }}" enctype="multipart/form-data"
        x-data="{
            type: @js(old('submission_type', $assignment->submission_type)),
            late: @js((bool) old('allow_late', $assignment->allow_late)),
            due: @js(old('due_at', $dt($assignment->due_at))),
        }" class="space-y-6">
        @csrf
        @method('PUT')

        <!-- Details -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-5">
            <h2 class="text-lg font-semibold text-gray-900">Details</h2>
            <div>
                <label for="title" class="block text-sm font-medium text-gray-700 mb-1">Title <span class="text-red-500">*</span></label>
                <input type="text" id="title" name="title" value="{{ old('title', $assignment->title) }}" required class="{{ $input }}">
            </div>
            <div>
                <label for="instructions" class="block text-sm font-medium text-gray-700 mb-1">Instructions</label>
                <textarea id="instructions" name="instructions" rows="8" class="{{ $input }}" placeholder="What should students do? Include the steps, what to hand in and how it will be marked.">{{ old('instructions', $assignment->instructions) }}</textarea>
                <p class="mt-1 text-xs text-gray-500">Line breaks are kept. Links are clickable.</p>
            </div>
            <div>
                <label for="rubric" class="block text-sm font-medium text-gray-700 mb-1">Marking rubric <span class="text-gray-400 font-normal">(optional, staff only)</span></label>
                <textarea id="rubric" name="rubric" rows="4" class="{{ $input }}" placeholder="e.g. Introduction 10 marks, argument 50, examples 30, spelling 10. What a full-marks answer includes.">{{ old('rubric', $assignment->rubric) }}</textarea>
                <p class="mt-1 text-xs text-gray-500">Students don't see this. The AI grading assistant marks against it.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Resource file <span class="text-gray-400 font-normal">(optional brief, template or data file)</span></label>
                @if($assignment->resource_path)
                    <div class="mb-2 flex flex-wrap items-center gap-3 p-3 bg-gray-50 rounded-lg text-sm">
                        <a href="{{ $assignment->resource_url }}" class="font-medium text-primary-700 hover:underline break-all">{{ $assignment->resource_name }}</a>
                        <span class="text-gray-500">{{ \App\Models\Assignment::formatKb(max(1, (int) round($assignment->resource_size / 1024))) }}</span>
                        <button type="submit" form="remove-resource" class="text-red-600 hover:underline" onclick="return confirm('Remove this file?')">Remove</button>
                    </div>
                @endif
                <input type="file" name="resource" class="block w-full text-sm text-gray-700 file:mr-3 file:px-4 file:py-2 file:rounded-lg file:border-0 file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                <p class="mt-1 text-xs text-gray-500">Up to {{ \App\Models\Assignment::formatKb((int) config('lms.assignments.max_resource_kb')) }}.{{ $assignment->resource_path ? ' Uploading a new file replaces the current one.' : '' }}</p>
            </div>
        </section>

        <!-- Submission -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-5">
            <h2 class="text-lg font-semibold text-gray-900">What students hand in</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach(\App\Models\Assignment::SUBMISSION_TYPES as $value => $label)
                <label class="flex items-start gap-3 p-3 border rounded-lg cursor-pointer" :class="type === '{{ $value }}' ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:bg-gray-50'">
                    <input type="radio" name="submission_type" value="{{ $value }}" x-model="type" class="mt-1 text-primary-600 focus:ring-primary-500">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">{{ $label }}</span>
                        <span class="block text-xs text-gray-500">{{ [
                            'file' => 'Students upload one or more files.',
                            'text' => 'Students type their answer in the browser.',
                            'text_file' => 'A written answer, files, or both.',
                            'link' => 'A link to a Google Doc, GitHub repo, video etc.',
                        ][$value] }}</span>
                    </span>
                </label>
                @endforeach
            </div>

            <div x-show="type === 'file' || type === 'text_file'" x-cloak class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="sm:col-span-3">
                    <label for="allowed_extensions" class="block text-sm font-medium text-gray-700 mb-1">Allowed file types</label>
                    <input type="text" id="allowed_extensions" name="allowed_extensions" value="{{ old('allowed_extensions', $assignment->allowed_extensions ? str_replace(',', ', ', $assignment->allowed_extensions) : '') }}" placeholder="{{ $defaultExt }}" class="{{ $input }}">
                    <p class="mt-1 text-xs text-gray-500">Separate with commas. Leave empty for the default list.</p>
                </div>
                <div>
                    <label for="max_file_mb" class="block text-sm font-medium text-gray-700 mb-1">Max size per file (MB)</label>
                    <input type="number" step="0.1" min="0.1" max="{{ round(config('lms.assignments.max_file_kb') / 1024, 1) }}" id="max_file_mb" name="max_file_mb" value="{{ old('max_file_mb', round($assignment->max_file_kb / 1024, 1)) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="max_files" class="block text-sm font-medium text-gray-700 mb-1">Max number of files</label>
                    <select id="max_files" name="max_files" class="{{ $input }} pr-10">
                        @for($i = 1; $i <= config('lms.assignments.max_files'); $i++)
                            <option value="{{ $i }}" @selected((int) old('max_files', $assignment->max_files) === $i)>{{ $i }}</option>
                        @endfor
                    </select>
                </div>
            </div>
        </section>

        <!-- Marks & deadline -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-5">
            <h2 class="text-lg font-semibold text-gray-900">Marks &amp; deadline</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="max_marks" class="block text-sm font-medium text-gray-700 mb-1">Maximum marks <span class="text-red-500">*</span></label>
                    <input type="number" min="1" max="1000" id="max_marks" name="max_marks" value="{{ old('max_marks', $assignment->max_marks) }}" required class="{{ $input }}">
                </div>
                <div>
                    <label for="pass_marks" class="block text-sm font-medium text-gray-700 mb-1">Pass mark</label>
                    <input type="number" min="0" id="pass_marks" name="pass_marks" value="{{ old('pass_marks', $assignment->pass_marks) }}" placeholder="Any grade passes" class="{{ $input }}">
                    <p class="mt-1 text-xs text-gray-500">The lesson completes when the student reaches this mark.</p>
                </div>
                <div>
                    <label for="due_at" class="block text-sm font-medium text-gray-700 mb-1">Due date</label>
                    <input type="datetime-local" id="due_at" name="due_at" x-model="due" class="{{ $input }}">
                    <p class="mt-1 text-xs text-gray-500">Leave empty for no deadline. Times are {{ config('app.timezone') }}.</p>
                </div>
            </div>

            <div x-show="due" x-cloak class="p-4 rounded-lg bg-gray-50 space-y-4">
                <label class="flex items-center gap-2">
                    <input type="hidden" name="allow_late" value="0">
                    <input type="checkbox" name="allow_late" value="1" x-model="late" class="rounded text-primary-600 focus:ring-primary-500">
                    <span class="text-sm font-medium text-gray-900">Accept late submissions</span>
                </label>
                <div x-show="late" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="late_until" class="block text-sm font-medium text-gray-700 mb-1">Accept late work until</label>
                        <input type="datetime-local" id="late_until" name="late_until" value="{{ old('late_until', $dt($assignment->late_until)) }}" class="{{ $input }}">
                        <p class="mt-1 text-xs text-gray-500">Empty = any time after the due date.</p>
                    </div>
                    <div>
                        <label for="late_penalty_percent" class="block text-sm font-medium text-gray-700 mb-1">Late penalty (% of marks)</label>
                        <input type="number" min="0" max="100" id="late_penalty_percent" name="late_penalty_percent" value="{{ old('late_penalty_percent', $assignment->late_penalty_percent) }}" class="{{ $input }}">
                        <p class="mt-1 text-xs text-gray-500">Taken off when grading. You can waive it per student.</p>
                    </div>
                </div>
                <p x-show="!late" x-cloak class="text-xs text-gray-500">The assignment closes at the due date.</p>
            </div>

            <label class="flex items-start gap-2">
                <input type="hidden" name="allow_resubmission" value="0">
                <input type="checkbox" name="allow_resubmission" value="1" @checked(old('allow_resubmission', $assignment->allow_resubmission)) class="mt-0.5 rounded text-primary-600 focus:ring-primary-500">
                <span>
                    <span class="block text-sm font-medium text-gray-900">Students can resubmit until it's graded</span>
                    <span class="block text-xs text-gray-500">You can always return work for changes, even when this is off.</span>
                </span>
            </label>
        </section>

        <!-- Publish -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <label class="flex items-start gap-2">
                <input type="hidden" name="is_published" value="0">
                <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $assignment->is_published)) class="mt-0.5 rounded text-primary-600 focus:ring-primary-500">
                <span>
                    <span class="block text-sm font-medium text-gray-900">Published</span>
                    <span class="block text-xs text-gray-500">Students can see and submit it (the lesson must be published too).</span>
                </span>
            </label>
            <div class="flex gap-3">
                <a href="{{ route('admin.courses.content', $course) }}" class="px-5 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">Back to content</a>
                <button type="submit" class="px-6 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Save assignment</button>
            </div>
        </section>
    </form>

    @if($assignment->resource_path)
    <form id="remove-resource" method="POST" action="{{ route('admin.lessons.assignment.resource.destroy', $lesson) }}" class="hidden">
        @csrf
        @method('DELETE')
    </form>
    @endif
</div>
@endsection
