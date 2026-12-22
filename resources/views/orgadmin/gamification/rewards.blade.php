@extends('layouts.orgadmin')

@section('title', 'Rewards')

@section('content')
@php
    $field = 'block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $icons = ['🎁', '📜', '⏳', '🎟️', '📚', '☕', '🧢', '👕', '🎧', '🍕', '🌟', '🏆', '🎒', '✏️'];
@endphp
<div class="max-w-5xl mx-auto">
    @include('orgadmin.gamification._tabs')

    <div class="mb-6">
        <h2 class="text-3xl font-bold text-gray-900">Rewards</h2>
        <p class="mt-2 text-sm text-gray-600">Things students can spend their points on, e.g. a deadline extension, a printed certificate or school merchandise. Each request waits for your approval.</p>
    </div>


    @php
        $rewardForm = function ($reward = null) use ($field, $icons) {
            return view('orgadmin.gamification._reward-fields', compact('reward', 'field', 'icons'))->render();
        };
    @endphp

    <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100 mb-6">
        @forelse($rewards as $reward)
        <div class="p-4 sm:p-5 {{ $reward->is_active ? '' : 'bg-gray-50' }}" x-data="{ edit: false }">
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <span class="w-12 h-12 inline-flex items-center justify-center text-2xl rounded-xl bg-pink-50 ring-1 ring-pink-100 shrink-0 {{ $reward->is_active ? '' : 'grayscale opacity-60' }}" aria-hidden="true">{{ $reward->icon }}</span>
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-gray-900">{{ $reward->title }}
                        @unless($reward->is_active)<span class="ml-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-600">Off</span>@endunless
                    </p>
                    @if($reward->description)<p class="text-sm text-gray-600">{{ $reward->description }}</p>@endif
                    <p class="text-xs text-gray-500 mt-0.5">
                        {{ number_format($reward->cost) }} points ·
                        {{ $reward->stock === null ? 'Unlimited' : $reward->stock . ' left' }} ·
                        {{ $reward->redemptions_count }} {{ Str::plural('request', $reward->redemptions_count) }}@if($reward->pending_count), <a href="{{ route('admin.gamification.redemptions') }}" class="text-amber-700 font-medium hover:underline">{{ $reward->pending_count }} waiting</a>@endif
                    </p>
                </div>
                <div class="flex gap-2 shrink-0">
                    <button type="button" @click="edit = !edit" class="px-3 py-1.5 border border-gray-300 bg-white text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-50">Edit</button>
                    <form method="POST" action="{{ route('admin.gamification.rewards.destroy', $reward) }}" onsubmit="return confirm('Delete this reward?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="px-3 py-1.5 border border-red-200 bg-white text-red-700 rounded-lg text-xs font-medium hover:bg-red-50">Delete</button>
                    </form>
                </div>
            </div>
            <form x-show="edit" x-cloak method="POST" action="{{ route('admin.gamification.rewards.update', $reward) }}" class="mt-4 space-y-3">
                @csrf @method('PUT')
                {!! $rewardForm($reward) !!}
                <div class="flex justify-end"><button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Save reward</button></div>
            </form>
        </div>
        @empty
        <p class="p-8 text-center text-sm text-gray-500">No rewards yet. Add the first one below.</p>
        @endforelse
    </div>

    <form method="POST" action="{{ route('admin.gamification.rewards.store') }}" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-3">
        @csrf
        <h3 class="text-lg font-semibold text-gray-900">Add a reward</h3>
        {!! $rewardForm() !!}
        <div class="flex justify-end"><button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Add reward</button></div>
    </form>
</div>
@endsection
