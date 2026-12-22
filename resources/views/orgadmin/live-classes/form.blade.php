@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', $class->exists ? 'Edit live class' : 'Schedule a live class')

@section('content')
@php $field = 'block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500'; @endphp
<div class="max-w-3xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500"><a href="{{ route('admin.live-classes.index') }}" class="hover:text-primary-600">Live classes</a> / <span class="text-gray-700 font-medium">{{ $class->exists ? 'Edit' : 'Schedule' }}</span></nav>
    <h2 class="text-3xl font-bold text-gray-900">{{ $class->exists ? 'Edit live class' : 'Schedule a live class' }}</h2>

    <form method="POST" action="{{ $class->exists ? route('admin.live-classes.update', $class) : route('admin.live-classes.store') }}" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-5">
        @csrf
        @if($class->exists) @method('PUT') @endif

        <div class="grid sm:grid-cols-2 gap-5">
            <div>
                <label for="course_id" class="block text-sm font-medium text-gray-700 mb-1">Course</label>
                <select id="course_id" name="course_id" required class="{{ $field }}">
                    <option value="">Choose…</option>
                    @foreach($courses as $c)<option value="{{ $c->id }}" @selected((int) old('course_id', $class->course_id) === $c->id)>{{ $c->title }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="title" class="block text-sm font-medium text-gray-700 mb-1">Title</label>
                <input id="title" name="title" type="text" required maxlength="150" value="{{ old('title', $class->title) }}" placeholder="Week 3: Q&A session" class="{{ $field }}">
            </div>
            <div>
                <label for="starts_at" class="block text-sm font-medium text-gray-700 mb-1">Starts</label>
                <input id="starts_at" name="starts_at" type="datetime-local" required value="{{ \App\Support\Regional::input(old('starts_at', $class->starts_at)) }}" class="{{ $field }}">
                <p class="mt-1 text-xs text-gray-500">Your timezone: {{ \App\Support\Regional::timezone() }}</p>
            </div>
            <div>
                <label for="duration_minutes" class="block text-sm font-medium text-gray-700 mb-1">Duration</label>
                <select id="duration_minutes" name="duration_minutes" class="{{ $field }}">
                    @foreach([15, 30, 45, 60, 75, 90, 120, 150, 180, 240] as $m)
                        <option value="{{ $m }}" @selected((int) old('duration_minutes', $class->duration_minutes) === $m)>{{ $m < 60 ? $m . ' minutes' : rtrim(rtrim(number_format($m / 60, 2), '0'), '.') . ' ' . ($m === 60 ? 'hour' : 'hours') }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label for="join_url" class="block text-sm font-medium text-gray-700 mb-1">Meeting link</label>
            <input id="join_url" name="join_url" type="url" required maxlength="1000" value="{{ old('join_url', $class->join_url) }}" placeholder="https://zoom.us/j/… or https://meet.google.com/…" class="{{ $field }} font-mono">
            <p class="mt-1 text-xs text-gray-500">Create the meeting in Zoom, Google Meet or Teams and paste its link. Students only see it inside the LMS, and joining from here records their attendance.</p>
        </div>
        <div>
            <label for="meeting_code" class="block text-sm font-medium text-gray-700 mb-1">Meeting ID / passcode <span class="font-normal text-gray-400">(optional)</span></label>
            <input id="meeting_code" name="meeting_code" type="text" maxlength="100" value="{{ old('meeting_code', $class->meeting_code) }}" placeholder="ID 812 3456 7890 · passcode 4321" class="{{ $field }}">
        </div>
        <div>
            <label for="description" class="block text-sm font-medium text-gray-700 mb-1">What we'll cover <span class="font-normal text-gray-400">(optional)</span></label>
            <textarea id="description" name="description" rows="4" maxlength="5000" class="{{ $field }}">{{ old('description', $class->description) }}</textarea>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ $class->exists ? route('admin.live-classes.show', $class) : route('admin.live-classes.index') }}" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</a>
            <button type="submit" class="px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">{{ $class->exists ? 'Save changes' : 'Schedule and notify students' }}</button>
        </div>
    </form>
</div>
@endsection
