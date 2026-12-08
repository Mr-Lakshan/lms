{{-- Latest announcements for the signed-in user (dashboards). Needs $announcements (with 'reads' for this user) and $unreadAnnouncements (int). --}}
@if($announcements->isNotEmpty())
<section class="bg-white rounded-lg shadow-sm overflow-hidden">
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
        <h3 class="text-lg font-semibold text-gray-900">
            Announcements
            @if($unreadAnnouncements)
                <span class="ml-1 align-middle px-2 py-0.5 rounded-full text-xs font-semibold bg-primary-600 text-white">{{ $unreadAnnouncements }} new</span>
            @endif
        </h3>
        <a href="{{ route('announcements.inbox') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">View all</a>
    </div>
    <div class="divide-y divide-gray-100">
        @foreach($announcements as $announcement)
            @include('partials.announcement-card', ['announcement' => $announcement, 'unread' => $announcement->reads->isEmpty(), 'compact' => true])
        @endforeach
    </div>
</section>
@endif
