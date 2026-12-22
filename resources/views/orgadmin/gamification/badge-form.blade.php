@extends('layouts.orgadmin')

@section('title', $badge->exists ? 'Edit badge' : 'New badge')

@section('content')
@php
    $field = 'block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $colorSwatch = ['amber' => 'bg-amber-200', 'emerald' => 'bg-emerald-200', 'sky' => 'bg-sky-200', 'violet' => 'bg-violet-200', 'rose' => 'bg-rose-200', 'orange' => 'bg-orange-200', 'teal' => 'bg-teal-200', 'slate' => 'bg-slate-200'];
@endphp
<div class="max-w-3xl mx-auto">
    @include('orgadmin.gamification._tabs')

    <h2 class="text-3xl font-bold text-gray-900 mb-6">{{ $badge->exists ? 'Edit badge' : 'New badge' }}</h2>


    <form method="POST" action="{{ $badge->exists ? route('admin.gamification.badges.update', $badge) : route('admin.gamification.badges.store') }}"
          class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-5"
          x-data="{ icon: @js(old('icon', $badge->icon)), color: @js(old('color', $badge->color)), criteria: @js(old('criteria', $badge->criteria)) }">
        @csrf
        @if($badge->exists) @method('PUT') @endif

        <div class="grid sm:grid-cols-2 gap-5">
            <div>
                <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                <input id="name" name="name" type="text" required maxlength="80" value="{{ old('name', $badge->name) }}" class="{{ $field }}">
            </div>
            <div>
                <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                <input id="description" name="description" type="text" maxlength="255" value="{{ old('description', $badge->description) }}" placeholder="What the student did" class="{{ $field }}">
            </div>
        </div>

        <fieldset>
            <legend class="block text-sm font-medium text-gray-700 mb-2">Icon</legend>
            <div class="flex flex-wrap gap-2">
                @foreach(\App\Models\Badge::ICONS as $icon)
                <label class="cursor-pointer">
                    <input type="radio" name="icon" value="{{ $icon }}" x-model="icon" class="sr-only peer">
                    <span class="w-10 h-10 inline-flex items-center justify-center text-xl rounded-lg border border-gray-200 peer-checked:ring-2 peer-checked:ring-primary-500 peer-checked:border-primary-500 peer-focus-visible:ring-2 peer-focus-visible:ring-primary-300 hover:bg-gray-50">{{ $icon }}</span>
                </label>
                @endforeach
            </div>
        </fieldset>

        <fieldset>
            <legend class="block text-sm font-medium text-gray-700 mb-2">Colour</legend>
            <div class="flex flex-wrap gap-2">
                @foreach($colorSwatch as $color => $class)
                <label class="cursor-pointer" title="{{ ucfirst($color) }}">
                    <input type="radio" name="color" value="{{ $color }}" x-model="color" class="sr-only peer">
                    <span class="w-8 h-8 inline-block rounded-full {{ $class }} ring-offset-2 peer-checked:ring-2 peer-checked:ring-primary-500 peer-focus-visible:ring-2 peer-focus-visible:ring-primary-300"><span class="sr-only">{{ ucfirst($color) }}</span></span>
                </label>
                @endforeach
            </div>
        </fieldset>

        <div class="grid sm:grid-cols-3 gap-5">
            <div class="sm:col-span-2">
                <label for="criteria" class="block text-sm font-medium text-gray-700 mb-1">How it's earned</label>
                <select id="criteria" name="criteria" x-model="criteria" class="{{ $field }}">
                    @foreach(\App\Models\Badge::CRITERIA as $key => [$label])<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div x-show="criteria !== 'manual'">
                <label for="threshold" class="block text-sm font-medium text-gray-700 mb-1">How many</label>
                <input id="threshold" name="threshold" type="number" min="1" value="{{ old('threshold', $badge->threshold) }}" class="{{ $field }}">
            </div>
        </div>

        <div class="grid sm:grid-cols-3 gap-5 items-end">
            <div>
                <label for="points_reward" class="block text-sm font-medium text-gray-700 mb-1">Bonus points</label>
                <input id="points_reward" name="points_reward" type="number" min="0" value="{{ old('points_reward', $badge->points_reward ?? 0) }}" class="{{ $field }}">
            </div>
            <label class="sm:col-span-2 flex items-center gap-2 text-sm text-gray-700 pb-2">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked(old('is_active', $badge->is_active))>
                Badge is on (students can earn it)
            </label>
        </div>

        <div class="flex items-center justify-between gap-3 pt-2">
            @if($badge->exists)
                <button type="submit" form="delete-badge" class="text-sm font-medium text-red-600 hover:text-red-800">Delete badge</button>
            @else <span></span> @endif
            <div class="flex gap-2">
                <a href="{{ route('admin.gamification.badges') }}" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</a>
                <button type="submit" class="px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">{{ $badge->exists ? 'Save badge' : 'Create badge' }}</button>
            </div>
        </div>
    </form>

    @if($badge->exists)
    <form id="delete-badge" method="POST" action="{{ route('admin.gamification.badges.destroy', $badge) }}" onsubmit="return confirm('Delete this badge? Students who earned it will lose it.')">
        @csrf @method('DELETE')
    </form>

    <div class="mt-6 bg-white rounded-lg shadow-sm border border-gray-200">
        <h3 class="px-6 py-4 border-b border-gray-100 font-semibold text-gray-900">Students with this badge ({{ $holders->count() }})</h3>
        <ul class="divide-y divide-gray-100">
            @forelse($holders as $h)
            <li class="px-6 py-3 flex items-center justify-between gap-3 text-sm">
                <span><span class="font-medium text-gray-900">{{ $h->name }}</span> <span class="text-gray-500">· @date($h->pivot->awarded_at)@if($h->pivot->note) · {{ $h->pivot->note }}@endif</span></span>
                <form method="POST" action="{{ route('admin.gamification.badges.revoke', [$badge, $h]) }}" onsubmit="return confirm('Remove this badge from {{ e($h->name) }}?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs font-medium text-red-600 hover:text-red-800">Remove</button>
                </form>
            </li>
            @empty
            <li class="px-6 py-6 text-sm text-gray-500 text-center">Nobody has earned it yet.</li>
            @endforelse
        </ul>
    </div>
    @endif
</div>
@endsection
