@extends('layouts.orgadmin')

@section('title', 'Payments')

@section('content')
@php
    use App\Support\Money;
    $m = fn ($v) => Money::format($v, $currency);
    $max = max(1, $months->max(fn ($x) => $x['courses'] + $x['plans']));
    $statusTabs = ['paid' => 'Paid', 'refunded' => 'Refunded', 'pending' => 'Not completed', 'failed' => 'Failed', 'all' => 'All'];
    $field = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
@endphp
<div class="max-w-7xl mx-auto">
    @include('orgadmin.payments._tabs')

    <div class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Revenue &amp; payments</h2>
            <p class="mt-1 text-sm text-gray-600">Course sales and plan payments made online. Amounts include tax.</p>
        </div>
        @unless($setUp)
            <a href="{{ route('admin.payments.settings') }}" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700 text-center">Set up online payments</a>
        @endunless
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        @foreach([
            ['This month', $m($stats['this_month']), 'Last month ' . $m($stats['last_month'])],
            ['Last 30 days', $m($stats['last_30']), null],
            ['All time', $m($stats['all_time']), 'Courses ' . $m($stats['courses']) . ' · Plans ' . $m($stats['plans'])],
            ['Active plan subscribers', number_format($stats['subscribers']), 'Refunded ' . $m($stats['refunded'])],
        ] as [$label, $value, $sub])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-bold text-gray-900">{{ $value }}</p>
            @if($sub)<p class="mt-1 text-xs text-gray-500">{{ $sub }}</p>@endif
        </div>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-3 gap-6 mb-6">
        {{-- Revenue by month: stacked bars, courses + plans --}}
        <figure class="lg:col-span-2 bg-white rounded-lg shadow-sm border border-gray-200 p-5">
            <figcaption class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-semibold text-gray-900">Revenue by month</span>
                <span class="flex items-center gap-4 text-xs text-gray-600">
                    <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded-sm bg-primary-600" aria-hidden="true"></span>Courses</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded-sm bg-amber-400" aria-hidden="true"></span>Plans</span>
                </span>
            </figcaption>
            <div class="mt-4 h-48 flex items-end gap-2 border-b border-gray-200" role="img" aria-label="Revenue by month for the last 12 months">
                @foreach($months as $mo)
                    @php $total = $mo['courses'] + $mo['plans']; @endphp
                    <div class="group relative flex-1 h-full flex flex-col justify-end items-stretch">
                        <span class="pointer-events-none absolute -top-1 left-1/2 -translate-x-1/2 -translate-y-full whitespace-nowrap rounded bg-gray-900 px-2 py-1 text-[11px] text-white opacity-0 group-hover:opacity-100 z-10">{{ $mo['label'] }}: {{ $m($total) }}<br>Courses {{ $m($mo['courses']) }} · Plans {{ $m($mo['plans']) }}</span>
                        @if($mo['plans'] > 0)<div class="bg-amber-400 rounded-t-[4px] mb-[2px]" style="height: {{ $mo['plans'] / $max * 100 }}%"></div>@endif
                        @if($mo['courses'] > 0)<div class="bg-primary-600 {{ $mo['plans'] > 0 ? '' : 'rounded-t-[4px]' }}" style="height: {{ $mo['courses'] / $max * 100 }}%"></div>@endif
                    </div>
                @endforeach
            </div>
            <div class="mt-1 flex gap-2 text-[10px] text-gray-500">
                @foreach($months as $i => $mo)<span class="flex-1 text-center truncate">{{ $i % 2 === 1 || $months->count() <= 6 ? strtok($mo['label'], ' ') : '' }}</span>@endforeach
            </div>
        </figure>

        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
            <p class="font-semibold text-gray-900">Top courses</p>
            <ol class="mt-3 space-y-2 text-sm">
                @forelse($topCourses as $i => $t)
                <li class="flex justify-between gap-3"><span class="text-gray-700 truncate">{{ $i + 1 }}. {{ $t['course'] }} <span class="text-xs text-gray-500">({{ $t['sales'] }})</span></span><span class="font-medium text-gray-900 whitespace-nowrap">{{ $m($t['revenue']) }}</span></li>
                @empty
                <li class="text-gray-500">No course sales yet.</li>
                @endforelse
            </ol>
        </div>
    </div>

    {{-- Filters --}}
    <form method="GET" action="{{ route('admin.payments.index') }}" class="mb-4 flex flex-col lg:flex-row lg:items-end gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach($statusTabs as $key => $label)
                <a href="{{ route('admin.payments.index', array_filter(['status' => $key === 'paid' ? null : $key, 'type' => $purpose, 'q' => $search ?: null, 'from' => $from, 'to' => $to])) }}"
                   class="px-3 py-2 rounded-lg text-sm font-medium {{ $status === $key ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="flex flex-wrap gap-2 lg:ml-auto items-end">
            @if($status !== 'paid')<input type="hidden" name="status" value="{{ $status }}">@endif
            <label class="sr-only" for="type">Type</label>
            <select id="type" name="type" class="{{ $field }}"><option value="">Courses &amp; plans</option><option value="course" @selected($purpose === 'course')>Courses</option><option value="plan" @selected($purpose === 'plan')>Plans</option></select>
            <label class="sr-only" for="from">From</label><input id="from" type="date" name="from" value="{{ $from }}" class="{{ $field }}">
            <label class="sr-only" for="to">To</label><input id="to" type="date" name="to" value="{{ $to }}" class="{{ $field }}">
            <label class="sr-only" for="q">Search</label><input id="q" type="search" name="q" value="{{ $search }}" placeholder="Student, item or invoice" class="{{ $field }} w-48">
            <button type="submit" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Filter</button>
            <a href="{{ route('admin.payments.export', request()->query()) }}" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">CSV</a>
        </div>
    </form>

    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-x-auto">
        <table class="w-full text-sm">
            <caption class="sr-only">Payments</caption>
            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th scope="col" class="px-4 py-3 text-left">Date</th><th scope="col" class="px-4 py-3 text-left">Student</th><th scope="col" class="px-4 py-3 text-left">Item</th>
                    <th scope="col" class="px-4 py-3 text-right">Total</th><th scope="col" class="px-4 py-3 text-left">Status</th><th scope="col" class="px-4 py-3 text-left">Invoice</th><th scope="col" class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($payments as $p)
                <tr>
                    <td class="px-4 py-3 whitespace-nowrap text-gray-600">@datetime($p->paid_at ?? $p->created_at)</td>
                    <td class="px-4 py-3"><p class="font-medium text-gray-900">{{ $p->user->name ?? 'Deleted user' }}</p><p class="text-xs text-gray-500">{{ $p->user->email ?? '' }}</p></td>
                    <td class="px-4 py-3 text-gray-700">{{ $p->description }}<p class="text-xs text-gray-500">{{ $p->gatewayName() }}@if($p->gateway_payment_id) · {{ $p->gateway_payment_id }}@endif</p></td>
                    <td class="px-4 py-3 text-right font-medium whitespace-nowrap">{{ $p->formattedTotal() }}@if((float) $p->tax > 0)<span class="block text-xs font-normal text-gray-500">incl. {{ Money::format($p->tax, $p->currency) }} tax</span>@endif</td>
                    <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs font-medium whitespace-nowrap {{ $p->statusClasses() }}">{{ $p->statusLabel() }}</span>@if($p->status === 'failed' && $p->failure_reason)<span class="block mt-1 text-xs text-gray-500 max-w-[14rem]">{{ Str::limit($p->failure_reason, 80) }}</span>@endif</td>
                    <td class="px-4 py-3 whitespace-nowrap">@if($p->invoice)<a href="{{ route('admin.payments.invoice', $p->invoice) }}" class="text-primary-700 hover:underline">{{ $p->invoice->number }}</a>@endif</td>
                    <td class="px-4 py-3 text-right">
                        @if($p->status === 'paid')
                        <form method="POST" action="{{ route('admin.payments.refund', $p) }}" onsubmit="return confirm('Refund {{ $p->formattedTotal() }} to {{ e($p->user->name ?? 'the student') }} through {{ $p->gatewayName() }}? {{ $p->purpose === 'course' ? 'They will lose access to the course.' : 'One plan period will be taken off.' }}')">
                            @csrf
                            <button type="submit" class="text-xs font-medium text-red-600 hover:text-red-800">Refund</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-12 text-center text-gray-500">No payments here yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $payments->links() }}</div>
</div>
@endsection
