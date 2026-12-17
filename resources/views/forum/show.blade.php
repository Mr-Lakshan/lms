@extends($panelLayout ?? 'layouts.student')

@section('title', $topic->title)

@section('content')
@php
    use App\Services\ForumAccess;
    use App\Support\RichText;
    $me = auth()->user();
    $input = 'block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $btn = 'px-3 py-1.5 border border-gray-300 bg-white text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-50';
    $link = 'text-xs font-medium text-gray-500 hover:text-primary-700';
@endphp
<div class="max-w-4xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('forum.overview') }}" class="hover:text-primary-600">Discussions</a> /
        <a href="{{ route('forum.index', $course) }}" class="hover:text-primary-600">{{ $course->title }}</a>
    </nav>

    @if($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
            <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- Topic --}}
    <article class="bg-white rounded-lg shadow-sm p-6 {{ $topic->is_hidden ? 'ring-2 ring-red-200' : '' }}">
        <div class="flex flex-wrap items-center gap-1.5 mb-2">
            @if($topic->is_pinned)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-primary-100 text-primary-800">Pinned</span>@endif
            @if($topic->is_locked)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-700">Locked</span>@endif
            @if($topic->is_hidden)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Hidden from students</span>@endif
            @if($topic->isSolved())<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Answered</span>@endif
        </div>
        <h2 class="text-2xl font-bold text-gray-900 break-words">{{ $topic->title }}</h2>
        <div class="mt-3 flex items-center gap-3 text-sm">
            @include('forum._avatar', ['user' => $topic->author])
            <div>
                @include('forum._author', ['user' => $topic->author])
                <p class="text-xs text-gray-500" title="{{ \App\Support\Regional::format($topic->created_at, 'M j, Y g:i A') }}">{{ $topic->created_at->diffForHumans() }}@if($topic->edited_at) · edited @endif</p>
            </div>
        </div>
        <div class="mt-4 text-gray-800 leading-relaxed break-words">{!! RichText::render($topic->body) !!}</div>

        @if($canEditTopic || $canDeleteTopic || $moderator)
        <div class="mt-5 pt-4 border-t border-gray-100 flex flex-wrap items-center gap-2">
            @if($canEditTopic)<a href="{{ route('forum.edit', $topic) }}" class="{{ $btn }}">Edit</a>@endif
            @if($moderator)
                @foreach([
                    $topic->is_pinned ? ['unpin', 'Unpin'] : ['pin', 'Pin'],
                    $topic->is_locked ? ['unlock', 'Unlock'] : ['lock', 'Lock'],
                    $topic->is_hidden ? ['unhide', 'Show to students'] : ['hide', 'Hide'],
                ] as [$action, $label])
                <form method="POST" action="{{ route('forum.moderate', $topic) }}">
                    @csrf
                    <input type="hidden" name="action" value="{{ $action }}">
                    <button type="submit" class="{{ $btn }}">{{ $label }}</button>
                </form>
                @endforeach
            @endif
            @if($canDeleteTopic)
            <form method="POST" action="{{ route('forum.destroy', $topic) }}" onsubmit="return confirm('Delete this topic and all its replies?')">
                @csrf @method('DELETE')
                <button type="submit" class="px-3 py-1.5 border border-red-200 bg-white text-red-700 rounded-lg text-xs font-medium hover:bg-red-50">Delete</button>
            </form>
            @endif
        </div>
        @endif
    </article>

    {{-- Accepted answer, repeated up top so it's easy to find --}}
    @if($answer && $posts->currentPage() === 1 && $posts->count() > 3)
    <a href="#post-{{ $answer->id }}" class="block p-4 bg-green-50 border border-green-200 rounded-lg hover:bg-green-100">
        <p class="text-xs font-semibold text-green-800 uppercase tracking-wide">Answer from {{ $answer->author->name ?? 'a deleted user' }}</p>
        <p class="mt-1 text-sm text-gray-800">{{ Str::limit($answer->body, 220) }}</p>
    </a>
    @endif

    {{-- Replies --}}
    <section aria-labelledby="replies-heading" class="space-y-3">
        <h3 id="replies-heading" class="text-lg font-semibold text-gray-900">{{ $topic->replies_count }} {{ Str::plural('reply', $topic->replies_count) }}</h3>

        @foreach($posts as $post)
        @php
            $isAnswer = $topic->answer_post_id === $post->id;
            // Same rule as ForumAccess::canEditPost, without a query per reply.
            $canEdit = $moderator || ($post->user_id === $me->id && ! $post->is_hidden && $canReply);
        @endphp
        <article id="post-{{ $post->id }}" x-data="{ editing: false }"
                 class="bg-white rounded-lg shadow-sm p-5 scroll-mt-24 {{ $isAnswer ? 'ring-2 ring-green-300' : '' }} {{ $post->is_hidden ? 'bg-gray-50 opacity-80' : '' }}">
            <div class="flex items-start gap-3">
                @include('forum._avatar', ['user' => $post->author])
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                        @include('forum._author', ['user' => $post->author])
                        <span class="text-xs text-gray-500" title="{{ \App\Support\Regional::format($post->created_at, 'M j, Y g:i A') }}">{{ $post->created_at->diffForHumans() }}@if($post->edited_at) · edited @endif</span>
                        @if($isAnswer)<span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800">✓ Answer</span>@endif
                        @if($post->is_hidden)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Hidden from students</span>@endif
                    </div>

                    <div x-show="!editing" class="mt-2 text-gray-800 leading-relaxed break-words">{!! RichText::render($post->body) !!}</div>

                    @if($canEdit)
                    <form x-show="editing" x-cloak method="POST" action="{{ route('forum.posts.update', $post) }}" class="mt-2 space-y-2">
                        @csrf @method('PUT')
                        <textarea name="body" rows="5" maxlength="10000" required class="{{ $input }}" aria-label="Edit reply">{{ $post->body }}</textarea>
                        <div class="flex gap-2">
                            <button type="submit" class="px-3 py-1.5 bg-primary-600 text-white rounded-lg text-xs font-medium hover:bg-primary-700">Save</button>
                            <button type="button" @click="editing = false" class="{{ $btn }}">Cancel</button>
                        </div>
                    </form>
                    @endif

                    <div x-show="!editing" class="mt-3 flex flex-wrap items-center gap-4">
                        @if($canMarkAnswer && ! $post->is_hidden && ($moderator || $post->user_id !== $topic->user_id))
                        <form method="POST" action="{{ route('forum.answer', $topic) }}">
                            @csrf
                            <input type="hidden" name="post_id" value="{{ $post->id }}">
                            <button type="submit" class="{{ $isAnswer ? 'text-xs font-medium text-green-700 hover:text-green-900' : $link }}">{{ $isAnswer ? 'Unmark answer' : 'Mark as answer' }}</button>
                        </form>
                        @endif
                        @if($canEdit)
                            <button type="button" @click="editing = true" class="{{ $link }}">Edit</button>
                        @endif
                        @if($moderator)
                        <form method="POST" action="{{ route('forum.posts.moderate', $post) }}">
                            @csrf
                            <input type="hidden" name="action" value="{{ $post->is_hidden ? 'unhide' : 'hide' }}">
                            <button type="submit" class="{{ $link }}">{{ $post->is_hidden ? 'Show to students' : 'Hide' }}</button>
                        </form>
                        @endif
                        @if($canEdit)
                        <form method="POST" action="{{ route('forum.posts.destroy', $post) }}" onsubmit="return confirm('Delete this reply?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs font-medium text-red-600 hover:text-red-800">Delete</button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        </article>
        @endforeach

        {{ $posts->links() }}
    </section>

    {{-- Reply box --}}
    @if($canReply)
    <form method="POST" action="{{ route('forum.reply', $topic) }}" class="bg-white rounded-lg shadow-sm p-5 space-y-3">
        @csrf
        <label for="reply-body" class="block text-sm font-semibold text-gray-900">Your reply</label>
        @if($topic->is_locked)<p class="text-xs text-amber-700">This topic is locked. Only teachers can reply.</p>@endif
        <textarea id="reply-body" name="body" rows="5" maxlength="10000" required class="{{ $input }}" placeholder="Write a reply…">{{ old('body') }}</textarea>
        <div class="flex items-center justify-between gap-3">
            <p class="text-xs text-gray-500">Plain text. Line breaks and links are kept.</p>
            <button type="submit" class="px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Post reply</button>
        </div>
    </form>
    @elseif($topic->is_locked)
    <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-600">This topic is locked, so no new replies can be added.</div>
    @endif
</div>
@endsection
