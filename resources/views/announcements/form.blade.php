@extends($panelLayout ?? 'layouts.orgadmin')

@php $editing = $announcement->exists; @endphp

@section('title', $editing ? 'Edit announcement' : 'New announcement')

@section('content')
@php
    $input = 'block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $hints = [
        'everyone' => 'Every admin, teacher and student in the organization.',
        'students' => 'Every student in the organization.',
        'teachers' => 'Every teacher.',
        'staff' => 'Teachers and admins, not students.',
        'course' => 'Students enrolled in one course.',
    ];
@endphp
<div class="max-w-3xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('admin.announcements.index') }}" class="hover:text-primary-600">Announcements</a> /
        <span class="text-gray-700 font-medium">{{ $editing ? 'Edit' : 'New' }}</span>
    </nav>
    <h2 class="text-3xl font-bold text-gray-900">{{ $editing ? 'Edit announcement' : 'New announcement' }}</h2>

    @if($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
            <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}"
        class="bg-white rounded-lg shadow-sm p-6 space-y-6"
        x-data="{ audience: @js(old('audience', $announcement->audience ?? 'course')), counts: {} }">
        @csrf
        @if($editing) @method('PUT') @endif

        <!-- Audience -->
        <fieldset>
            <legend class="block text-sm font-medium text-gray-700 mb-2">Who is it for?</legend>
            @if(count($audiences) > 1)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach($audiences as $key => $label)
                <label class="flex items-start gap-3 p-3 border rounded-lg cursor-pointer" :class="audience === '{{ $key }}' ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:bg-gray-50'">
                    <input type="radio" name="audience" value="{{ $key }}" x-model="audience" class="mt-1 text-primary-600 focus:ring-primary-500">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">{{ $label }}</span>
                        <span class="block text-xs text-gray-500">{{ $hints[$key] }}</span>
                    </span>
                </label>
                @endforeach
            </div>
            @else
                <input type="hidden" name="audience" value="course">
                <p class="text-sm text-gray-600">Students of one of your courses.</p>
            @endif
        </fieldset>

        <div x-show="audience === 'course'" x-cloak>
            <label for="course_id" class="block text-sm font-medium text-gray-700 mb-1">Course</label>
            <select id="course_id" name="course_id" class="{{ $input }} pr-10" x-bind:required="audience === 'course'">
                <option value="">Choose a course…</option>
                @foreach($courses as $c)
                    <option value="{{ $c->id }}" @selected((int) old('course_id', $announcement->course_id) === $c->id)>{{ $c->title }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="title" class="block text-sm font-medium text-gray-700 mb-1">Title</label>
            <input type="text" id="title" name="title" value="{{ old('title', $announcement->title) }}" maxlength="255" required class="{{ $input }}">
        </div>
        <div>
            <label for="body" class="block text-sm font-medium text-gray-700 mb-1">Message</label>
            <textarea id="body" name="body" rows="8" required class="{{ $input }}">{{ old('body', $announcement->body) }}</textarea>
            <p class="mt-1 text-xs text-gray-500">Line breaks are kept.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="expires_at" class="block text-sm font-medium text-gray-700 mb-1">Show until <span class="text-gray-400 font-normal">(optional)</span></label>
                <input type="datetime-local" id="expires_at" name="expires_at" value="{{ \App\Support\Regional::input(old('expires_at', $announcement->expires_at && ! $announcement->isExpired() ? $announcement->expires_at : null)) }}" class="{{ $input }}">
                <p class="mt-1 text-xs text-gray-500">After this it moves to the history. Empty = stays up.</p>
            </div>
            <div class="space-y-3 sm:pt-6">
                <label class="flex items-center text-sm text-gray-700">
                    <input type="checkbox" name="is_pinned" value="1" class="rounded border-gray-300 text-primary-600 mr-2" @checked(old('is_pinned', $announcement->is_pinned))> Pin to the top
                </label>
                <label class="flex items-center text-sm text-gray-700">
                    <input type="checkbox" name="send_email" value="1" class="rounded border-gray-300 text-primary-600 mr-2" @checked(old('send_email'))>
                    {{ $editing ? 'Email it again to everyone it is for' : 'Also send by email' }}
                </label>
            </div>
        </div>

        @if($editing && $announcement->emailed_count)
            <p class="text-xs text-gray-500">Already emailed to {{ $announcement->emailed_count }} {{ \Illuminate\Support\Str::plural('person', $announcement->emailed_count) }} on {{ \App\Support\Regional::format($announcement->emailed_at, 'M j, Y') }}.</p>
        @endif

        <div class="flex flex-wrap justify-end gap-3 pt-2">
            <a href="{{ $editing ? route('admin.announcements.show', $announcement) : route('admin.announcements.index') }}" class="px-5 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">Cancel</a>
            <button type="submit" class="px-6 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">{{ $editing ? 'Save changes' : 'Post announcement' }}</button>
        </div>
    </form>
</div>
@endsection
