@extends('layouts.student')

@section('title', 'Rewards')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">{{ __('Rewards') }}</h2>
            <p class="mt-1 text-sm text-gray-600">Spend your points. An admin approves each request.</p>
        </div>
        <div class="px-5 py-3 bg-white rounded-xl shadow-sm text-right">
            <p class="text-xs text-gray-500">Points to spend</p>
            <p class="text-2xl font-bold text-gray-900">{{ number_format($balance) }}</p>
        </div>
    </div>

    @if($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($rewards as $reward)
        @php $affordable = $balance >= $reward->cost; @endphp
        <div class="bg-white rounded-xl shadow-sm p-5 flex flex-col" x-data="{ open: false }">
            <div class="flex items-start gap-3">
                <span class="w-12 h-12 inline-flex items-center justify-center text-2xl rounded-xl bg-pink-50 ring-1 ring-pink-100 shrink-0" aria-hidden="true">{{ $reward->icon }}</span>
                <div class="min-w-0">
                    <p class="font-semibold text-gray-900">{{ $reward->title }}</p>
                    <p class="text-sm font-semibold text-primary-700">{{ number_format($reward->cost) }} points</p>
                </div>
            </div>
            @if($reward->description)<p class="mt-3 text-sm text-gray-600 flex-1">{{ $reward->description }}</p>@else<div class="flex-1"></div>@endif
            <p class="mt-3 text-xs text-gray-500">{{ $reward->stock === null ? 'Always available' : ($reward->stock > 0 ? $reward->stock . ' left' : 'Out of stock') }}</p>
            @if(! $reward->inStock())
                <button type="button" disabled class="mt-3 px-4 py-2 rounded-lg text-sm font-medium bg-gray-100 text-gray-400 cursor-not-allowed">Out of stock</button>
            @elseif(! $affordable)
                <button type="button" disabled class="mt-3 px-4 py-2 rounded-lg text-sm font-medium bg-gray-100 text-gray-500 cursor-not-allowed">{{ number_format($reward->cost - $balance) }} more points needed</button>
            @else
                <button type="button" @click="open = !open" x-show="!open" class="mt-3 px-4 py-2 rounded-lg text-sm font-medium bg-primary-600 text-white hover:bg-primary-700">Redeem</button>
                <form x-show="open" x-cloak method="POST" action="{{ route('student.rewards.redeem', $reward) }}" class="mt-3 space-y-2">
                    @csrf
                    <label for="note_{{ $reward->id }}" class="sr-only">Message for the admin</label>
                    <input id="note_{{ $reward->id }}" type="text" name="note" maxlength="500" placeholder="Message for the admin (optional)" class="block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    <div class="flex gap-2">
                        <button type="submit" class="flex-1 px-4 py-2 rounded-lg text-sm font-medium bg-primary-600 text-white hover:bg-primary-700">Spend {{ number_format($reward->cost) }} points</button>
                        <button type="button" @click="open = false" class="px-3 py-2 rounded-lg text-sm font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">Cancel</button>
                    </div>
                </form>
            @endif
        </div>
        @empty
        <div class="sm:col-span-2 lg:col-span-3 bg-white rounded-xl shadow-sm p-10 text-center">
            <p class="text-gray-700 font-medium">No rewards yet</p>
            <p class="mt-1 text-sm text-gray-500">Keep earning points. Your school will add rewards soon.</p>
        </div>
        @endforelse
    </div>

    <section id="my-requests" class="bg-white rounded-xl shadow-sm overflow-hidden scroll-mt-6">
        <h3 class="px-6 py-4 border-b border-gray-100 text-lg font-semibold text-gray-900">My requests</h3>
        <ul class="divide-y divide-gray-100">
            @forelse($requests as $r)
            <li class="px-6 py-3 flex items-center justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900">{{ $r->reward_title }}</p>
                    <p class="text-xs text-gray-500">{{ number_format($r->points) }} points · @date($r->created_at)@if($r->admin_note) · {{ $r->admin_note }}@endif</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-xs font-medium whitespace-nowrap {{ $r->statusClasses() }}">{{ $r->statusLabel() }}</span>
            </li>
            @empty
            <li class="px-6 py-8 text-center text-sm text-gray-500">You haven't redeemed anything yet.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
