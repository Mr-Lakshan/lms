@extends('layouts.orgadmin')

@section('title', 'Security')

@section('content')
@php
    $roles = ['org_admin' => 'Administrators', 'teacher' => 'Teachers', 'student' => 'Students'];
    $policy = old('two_factor_policy', $organization->two_factor_policy ?? 'off');
@endphp
<div class="max-w-5xl mx-auto">
    @include('orgadmin.gamification._tabs')

    <div class="mb-6">
        <h2 class="text-3xl font-bold text-gray-900">Security</h2>
        <p class="mt-2 text-sm text-gray-600">Two-factor sign-in asks for a code from a phone app after the password, so a stolen password alone isn't enough.</p>
    </div>

    <form method="POST" action="{{ route('admin.security.update') }}" class="bg-white rounded-lg shadow-sm border border-gray-200">
        @csrf @method('PUT')
        <div class="p-6 space-y-4">
            <h3 class="text-lg font-semibold text-gray-900">Two-factor sign-in</h3>
            <fieldset class="space-y-3">
                <legend class="sr-only">Who must use it</legend>
                @foreach(\App\Security\TwoFactor::POLICIES as $key => $label)
                <label class="flex items-start gap-3">
                    <input type="radio" name="two_factor_policy" value="{{ $key }}" class="mt-0.5 border-gray-300 text-primary-600 focus:ring-primary-500" @checked($policy === $key)>
                    <span class="text-sm text-gray-900">{{ $label }}</span>
                </label>
                @endforeach
            </fieldset>
            @error('two_factor_policy')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            <p class="text-sm text-gray-500">When it's required, people who haven't set it up are asked to do so the next time they open a page. Everyone can turn it on for themselves under Profile at any time. If someone loses their phone and recovery codes, reset it on their user page.</p>
        </div>

        <div class="px-6 pb-6">
            <h4 class="text-sm font-semibold text-gray-700 mb-2">Who uses it now</h4>
            <div class="grid sm:grid-cols-3 gap-3">
                @foreach($roles as $key => $label)
                @php $row = $stats[$key] ?? null; $total = (int) ($row->total ?? 0); $on = (int) ($row->with_2fa ?? 0); @endphp
                <div class="rounded-lg border border-gray-200 p-3">
                    <p class="text-xs text-gray-500">{{ $label }}</p>
                    <p class="text-lg font-semibold text-gray-900">{{ $on }} <span class="text-sm font-normal text-gray-500">of {{ $total }}</span></p>
                    <div class="mt-1 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-primary-600" style="width: {{ $total ? round($on / $total * 100) : 0 }}%"></div></div>
                </div>
                @endforeach
            </div>
        </div>

        <div class="px-6 py-4 bg-gray-50 rounded-b-lg flex items-center justify-between gap-3">
            <a href="{{ route('two-factor.show') }}" class="text-sm text-primary-700 hover:underline">Your own two-factor sign-in: {{ app(\App\Security\TwoFactor::class)->enabled(auth()->user()) ? 'on' : 'off' }}</a>
            <button type="submit" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Save</button>
        </div>
    </form>
</div>
@endsection
