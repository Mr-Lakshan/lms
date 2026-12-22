@extends('layouts.orgadmin')

@section('title', 'Badges')

@section('content')
@php $field = 'block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500'; @endphp
<div class="max-w-5xl mx-auto">
    @include('orgadmin.gamification._tabs')

    <div class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Badges</h2>
            <p class="mt-2 text-sm text-gray-600">Automatic badges are given as soon as a student qualifies. Staff badges are given by hand.</p>
        </div>
        <a href="{{ route('admin.gamification.badges.create') }}" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700 text-center">New badge</a>
    </div>


    <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100">
        @foreach($badges as $badge)
        <div class="p-4 sm:p-5 flex flex-col md:flex-row md:items-center gap-4 {{ $badge->is_active ? '' : 'bg-gray-50' }}" x-data="{ give: false }">
            <div class="flex items-center gap-4 flex-1 min-w-0">
                @include('partials.badge-icon', ['badge' => $badge, 'locked' => ! $badge->is_active])
                <div class="min-w-0">
                    <p class="font-semibold text-gray-900">{{ $badge->name }}
                        @unless($badge->is_active)<span class="ml-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-600">Off</span>@endunless
                    </p>
                    <p class="text-sm text-gray-600">{{ $badge->description }}</p>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $badge->criteriaText() }}@if($badge->points_reward) · +{{ $badge->points_reward }} points @endif · {{ $badge->users_count }} {{ Str::plural('student', $badge->users_count) }}</p>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                @if(! $badge->isAutomatic() && $badge->is_active)
                <button type="button" @click="give = !give" class="px-3 py-1.5 border border-gray-300 bg-white text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-50">Give to a student</button>
                @endif
                <a href="{{ route('admin.gamification.badges.edit', $badge) }}" class="px-3 py-1.5 border border-gray-300 bg-white text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-50">Edit</a>
            </div>
            @if(! $badge->isAutomatic())
            <form x-show="give" x-cloak method="POST" action="{{ route('admin.gamification.badges.award', $badge) }}" class="md:basis-full w-full grid sm:grid-cols-[1fr_1fr_auto] gap-2">
                @csrf
                <select name="user_id" required class="{{ $field }}" aria-label="Student">
                    <option value="">Choose a student…</option>
                    @foreach($students as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $s->email }})</option>@endforeach
                </select>
                <input type="text" name="note" maxlength="200" placeholder="Why? (optional, the student sees it)" class="{{ $field }}" aria-label="Note">
                <button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Give badge</button>
            </form>
            @endif
        </div>
        @endforeach
    </div>
</div>
@endsection
