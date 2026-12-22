@extends('layouts.orgadmin')

@section('title', 'Plans')

@section('content')
@php
    use App\Models\SubscriptionPlan;
    use App\Support\Money;
    $field = 'block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $label = 'block text-sm font-medium text-gray-700 mb-1';
@endphp
<div class="max-w-5xl mx-auto">
    @include('orgadmin.payments._tabs')

    <div class="mb-6">
        <h2 class="text-3xl font-bold text-gray-900">Plans</h2>
        <p class="mt-1 text-sm text-gray-600">Students pay once per period to open all courses, or the courses you pick. They get a reminder 3 days before it ends and can renew anytime; when it ends, those courses lock until they renew (finished courses stay open).</p>
    </div>

    @php
        $form = function (?SubscriptionPlan $plan = null) use ($field, $label, $courses, $currency) {
            return view('orgadmin.payments._plan-fields', compact('plan', 'field', 'label', 'courses', 'currency'))->render();
        };
    @endphp

    <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100 mb-6">
        @forelse($plans as $plan)
        <div class="p-5 {{ $plan->is_active ? '' : 'bg-gray-50' }}" x-data="{ edit: false }">
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-gray-900">{{ $plan->name }} @unless($plan->is_active)<span class="ml-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-600">Off</span>@endunless</p>
                    <p class="text-sm text-gray-700"><strong>{{ Money::format($plan->price, $currency) }}</strong> {{ $plan->perLabel() }} · {{ $plan->coversAllCourses() ? 'All courses' : $plan->courses->count() . ' ' . Str::plural('course', $plan->courses->count()) }}</p>
                    <p class="text-xs text-gray-500">{{ $plan->active_count }} active {{ Str::plural('subscriber', $plan->active_count) }}</p>
                </div>
                <div class="flex gap-2 shrink-0">
                    <button type="button" @click="edit = !edit" class="px-3 py-1.5 border border-gray-300 bg-white text-gray-700 rounded-lg text-xs font-medium hover:bg-gray-50">Edit</button>
                    <form method="POST" action="{{ route('admin.payments.plans.destroy', $plan) }}" onsubmit="return confirm('Delete this plan?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="px-3 py-1.5 border border-red-200 bg-white text-red-700 rounded-lg text-xs font-medium hover:bg-red-50">Delete</button>
                    </form>
                </div>
            </div>
            <form x-show="edit" x-cloak method="POST" action="{{ route('admin.payments.plans.update', $plan) }}" class="mt-4 space-y-4">
                @csrf @method('PUT')
                {!! $form($plan) !!}
                <div class="flex justify-end"><button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Save plan</button></div>
            </form>
        </div>
        @empty
        <p class="p-8 text-center text-sm text-gray-500">No plans yet. Create one below.</p>
        @endforelse
    </div>

    <form method="POST" action="{{ route('admin.payments.plans.store') }}" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-4">
        @csrf
        <h3 class="text-lg font-semibold text-gray-900">New plan</h3>
        {!! $form() !!}
        <div class="flex justify-end"><button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Create plan</button></div>
    </form>
</div>
@endsection
