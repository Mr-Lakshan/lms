@extends('layouts.orgadmin')

@section('title', 'Reward requests')

@section('content')
@php $tabs = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Declined', 'all' => 'All']; @endphp
<div class="max-w-5xl mx-auto">
    @include('orgadmin.gamification._tabs')

    <div class="mb-6">
        <h2 class="text-3xl font-bold text-gray-900">Reward requests</h2>
        <p class="mt-2 text-sm text-gray-600">Points are reserved when a student asks. Approve once you've given them the reward; declining returns the points.</p>
    </div>

    <div class="flex flex-wrap gap-2 mb-4">
        @foreach($tabs as $key => $label)
        <a href="{{ route('admin.gamification.redemptions', ['status' => $key]) }}" class="px-4 py-2 rounded-lg text-sm font-medium {{ $status === $key ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">
            {{ $label }}@if($key !== 'all' && ($counts[$key] ?? 0)) ({{ $counts[$key] }})@endif
        </a>
        @endforeach
    </div>

    <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100">
        @forelse($requests as $r)
        <div class="p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center gap-3">
            <div class="flex-1 min-w-0">
                <p class="text-sm"><span class="font-semibold text-gray-900">{{ $r->user->name ?? 'Deleted user' }}</span> <span class="text-gray-500">asked for</span> <span class="font-semibold text-gray-900">{{ $r->reward_title }}</span></p>
                <p class="text-xs text-gray-500 mt-0.5">{{ number_format($r->points) }} points · @datetime($r->created_at)
                    @if($r->handled_at) · {{ $r->status === 'approved' ? 'approved' : 'declined' }} by {{ $r->handler->name ?? 'staff' }} @datetime($r->handled_at)@endif</p>
                @if($r->note)<p class="mt-1 text-sm text-gray-700">“{{ $r->note }}”</p>@endif
                @if($r->admin_note)<p class="mt-1 text-xs text-gray-500">Note to student: {{ $r->admin_note }}</p>@endif
            </div>
            @if($r->status === 'pending')
            <form method="POST" action="{{ route('admin.gamification.redemptions.handle', $r) }}" class="flex flex-col sm:flex-row gap-2 lg:w-[420px]">
                @csrf
                <input type="text" name="admin_note" maxlength="500" placeholder="Note to the student (optional)" aria-label="Note to the student" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                <button type="submit" name="decision" value="approve" class="px-3 py-2 bg-green-600 text-white rounded-lg text-sm font-medium hover:bg-green-700">Approve</button>
                <button type="submit" name="decision" value="reject" class="px-3 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Decline</button>
            </form>
            @else
            <span class="px-2.5 py-1 rounded-full text-xs font-medium self-start lg:self-center {{ $r->statusClasses() }}">{{ $r->statusLabel() }}</span>
            @endif
        </div>
        @empty
        <p class="p-10 text-center text-sm text-gray-500">{{ $status === 'pending' ? 'No requests waiting. 🎉' : 'Nothing here yet.' }}</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $requests->links() }}</div>
</div>
@endsection
