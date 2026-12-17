@extends($panelLayout ?? 'layouts.student')

@php $editing = isset($topic); @endphp

@section('title', $editing ? 'Edit topic' : 'New topic')

@section('content')
@php
    $input = 'block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $moderator = \App\Services\ForumAccess::canModerate(auth()->user(), $course);
@endphp
<div class="max-w-3xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('forum.overview') }}" class="hover:text-primary-600">Discussions</a> /
        <a href="{{ route('forum.index', $course) }}" class="hover:text-primary-600">{{ $course->title }}</a> /
        <span class="text-gray-700 font-medium">{{ $editing ? 'Edit topic' : 'New topic' }}</span>
    </nav>
    <h2 class="text-3xl font-bold text-gray-900">{{ $editing ? 'Edit topic' : 'Start a new topic' }}</h2>

    @if($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
            <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('forum.update', $topic) : route('forum.store', $course) }}" class="bg-white rounded-lg shadow-sm p-6 space-y-5">
        @csrf
        @if($editing) @method('PUT') @endif
        <div>
            <label for="title" class="block text-sm font-medium text-gray-700 mb-1">Title</label>
            <input id="title" name="title" type="text" maxlength="200" required value="{{ old('title', $topic->title ?? '') }}" class="{{ $input }}" placeholder="A short summary of your question or idea">
        </div>
        <div>
            <label for="body" class="block text-sm font-medium text-gray-700 mb-1">Message</label>
            <textarea id="body" name="body" rows="9" maxlength="10000" required class="{{ $input }}" placeholder="Give the details. Links are fine.">{{ old('body', $topic->body ?? '') }}</textarea>
            <p class="mt-1 text-xs text-gray-500">Plain text. Line breaks and links are kept.</p>
        </div>
        @if($moderator)
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="is_pinned" value="1" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked(old('is_pinned', $topic->is_pinned ?? false))>
            Pin to the top of the discussion
        </label>
        @endif
        <div class="flex justify-end gap-2">
            <a href="{{ $editing ? route('forum.show', $topic) : route('forum.index', $course) }}" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</a>
            <button type="submit" class="px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">{{ $editing ? 'Save changes' : 'Post topic' }}</button>
        </div>
    </form>
</div>
@endsection
