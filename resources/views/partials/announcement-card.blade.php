{{--
    One announcement.
    Needs $announcement. Optional: $showCourse (default true), $unread (bool), $actions (slot), $compact (bool: shorter body).
--}}
@php
    $unread ??= false;
    $compact ??= false;
@endphp
<article class="p-5 {{ $announcement->is_pinned ? 'bg-amber-50/60' : '' }} {{ $unread ? 'border-l-4 border-primary-500' : '' }}">
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0">
            <h3 class="font-semibold text-gray-900">
                @if($unread)<span class="inline-block w-2 h-2 rounded-full bg-primary-600 mr-1 align-middle" aria-hidden="true"></span><span class="sr-only">New:</span>@endif
                @if($announcement->is_pinned)<span class="text-amber-600 text-xs font-semibold uppercase mr-1">Pinned</span>@endif
                {{ $announcement->title }}
            </h3>
            <p class="text-xs text-gray-500 mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                <span>{{ $announcement->author->name ?? 'Staff' }}</span>
                @if(($showCourse ?? true))
                    <span class="px-2 py-0.5 rounded-full font-semibold {{ $announcement->audience_color }}">{{ $announcement->audience_label }}</span>
                @endif
                <span title="{{ \App\Support\Regional::format($announcement->created_at, 'M j, Y g:i A') }}">{{ $announcement->created_at->diffForHumans() }}</span>
                @if($announcement->expires_at)
                    <span>· {{ $announcement->isExpired() ? 'ended' : 'until' }} {{ \App\Support\Regional::format($announcement->expires_at, 'M j, Y') }}</span>
                @endif
            </p>
        </div>
        {{ $actions ?? '' }}
    </div>
    <div class="mt-3 text-sm text-gray-700 whitespace-pre-line break-words {{ $compact ? 'line-clamp-3' : '' }}">{{ $announcement->body }}</div>
</article>
