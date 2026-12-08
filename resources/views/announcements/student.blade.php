@extends('layouts.student')

@section('title', 'Announcements')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-gray-900">Announcements</h2>
        <p class="mt-2 text-sm text-gray-600">News from your teachers and your organization.</p>
    </div>
    <div class="bg-white rounded-lg shadow-sm divide-y divide-gray-100">
        @forelse($announcements as $announcement)
            @include('partials.announcement-card', ['announcement' => $announcement])
        @empty
            <p class="p-10 text-center text-sm text-gray-500">No announcements yet.</p>
        @endforelse
    </div>
    <div>{{ $announcements->links() }}</div>
</div>
@endsection
