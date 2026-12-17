@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Announcements')

@section('content')
@php
    $keep = fn (array $extra = []) => array_merge(request()->only('audience', 'course', 'author', 'q'), $extra);
@endphp
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Announcements</h2>
            <p class="mt-2 text-sm text-gray-600">
                {{ auth()->user()->isOrgAdmin() ? 'Post news to everyone, a role or one course, and see who has read it.' : 'Post news to your courses and see who has read it.' }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('announcements.inbox') }}" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">For me</a>
            <a href="{{ route('admin.announcements.create', request()->only('course')) }}" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700">New announcement</a>
        </div>
    </div>

    <!-- Active / history tabs -->
    <div class="flex flex-wrap gap-2">
        @foreach(['active' => 'Active', 'expired' => 'Ended', 'all' => 'All history'] as $key => $label)
            <a href="{{ route('admin.announcements.index', $keep(['status' => $key])) }}"
                class="px-4 py-2 rounded-lg text-sm font-medium {{ $status === $key ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}"
                @if($status === $key) aria-current="page" @endif>
                {{ $label }} <span class="opacity-75">({{ $counts[$key] }})</span>
            </a>
        @endforeach
    </div>

    <section class="bg-white rounded-lg shadow-sm overflow-hidden">
        <form method="GET" action="{{ route('admin.announcements.index') }}" class="p-4 border-b border-gray-100 flex flex-col lg:flex-row gap-3">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search title or message…" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            @if(count($audiences) > 1)
            <select name="audience" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm" aria-label="Audience">
                <option value="">Any audience</option>
                @foreach($audiences as $key => $label)
                    <option value="{{ $key }}" @selected(request('audience') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @endif
            <select name="course" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm lg:max-w-xs" aria-label="Course">
                <option value="">All courses</option>
                @foreach($courses as $c)
                    <option value="{{ $c->id }}" @selected((int) request('course') === $c->id)>{{ $c->title }}</option>
                @endforeach
            </select>
            @if($authors->isNotEmpty())
            <select name="author" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm" aria-label="Posted by">
                <option value="">Anyone</option>
                @foreach($authors as $a)
                    <option value="{{ $a->id }}" @selected((int) request('author') === $a->id)>{{ $a->name }}</option>
                @endforeach
            </select>
            @endif
            <button type="submit" class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm">Filter</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-3 text-left">Announcement</th>
                        <th class="px-4 py-3 text-left">Audience</th>
                        <th class="px-4 py-3 text-left">Posted</th>
                        <th class="px-4 py-3 text-left w-44">Seen by</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($announcements as $a)
                    @php $s = $stats[$a->id]; @endphp
                    <tr class="hover:bg-gray-50 {{ $a->isExpired() ? 'text-gray-500' : '' }}">
                        <td class="px-6 py-4 min-w-[16rem]">
                            <a href="{{ route('admin.announcements.show', $a) }}" class="font-medium text-gray-900 hover:text-primary-700">
                                @if($a->is_pinned && ! $a->isExpired())<span class="text-amber-600 text-xs font-semibold uppercase mr-1">Pinned</span>@endif
                                {{ $a->title }}
                            </a>
                            <p class="text-xs text-gray-500 line-clamp-1">{{ \Illuminate\Support\Str::limit($a->body, 110) }}</p>
                        </td>
                        <td class="px-4 py-4">
                            <span class="inline-block whitespace-nowrap px-2 py-0.5 rounded-full text-xs font-semibold {{ $a->audience_color }}">{{ $a->audience_label }}</span>
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap">
                            <p class="text-gray-700">{{ \App\Support\Regional::format($a->created_at, 'M j, Y') }}</p>
                            <p class="text-xs text-gray-500">
                                {{ $a->author->name ?? 'Staff' }}
                                @if($a->emailed_count) · emailed {{ $a->emailed_count }} @endif
                            </p>
                            @if($a->expires_at)
                                <p class="text-xs {{ $a->isExpired() ? 'text-gray-500' : 'text-amber-700' }}">{{ $a->isExpired() ? 'Ended' : 'Until' }} {{ \App\Support\Regional::format($a->expires_at, 'M j, Y') }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-4">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden" aria-hidden="true"><div class="h-2 bg-[#257de0] rounded-full" style="width: {{ $s['percent'] }}%"></div></div>
                                <span class="tabular-nums text-gray-700 text-xs whitespace-nowrap">{{ $s['read'] }}/{{ $s['total'] }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-4 text-right whitespace-nowrap">
                            <a href="{{ route('admin.announcements.show', $a) }}" class="font-medium text-primary-600 hover:underline">View</a>
                            @if($a->isManageableBy(auth()->user()))
                                <a href="{{ route('admin.announcements.edit', $a) }}" class="ml-3 font-medium text-primary-600 hover:underline">Edit</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-6 py-12 text-center text-gray-500">
                        {{ $status === 'expired' ? 'No ended announcements yet.' : 'No announcements here yet.' }}
                        <a href="{{ route('admin.announcements.create') }}" class="ml-1 text-primary-600 hover:underline">Post one</a>
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($announcements->hasPages())
            <div class="p-4 border-t border-gray-100">{{ $announcements->links() }}</div>
        @endif
    </section>
</div>
@endsection
