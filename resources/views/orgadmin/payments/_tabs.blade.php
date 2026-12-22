@php
    $tabs = [
        ['admin.payments.index', 'admin.payments.index', 'Revenue & payments'],
        ['admin.payments.plans', 'admin.payments.plans*', 'Plans'],
        ['admin.payments.settings', 'admin.payments.settings*', 'Payment settings'],
    ];
@endphp
<nav class="mb-6 -mx-4 sm:mx-0 overflow-x-auto" aria-label="Payments sections">
    <div class="flex gap-1 border-b border-gray-200 px-4 sm:px-0 min-w-max">
        @foreach($tabs as [$route, $match, $label])
            @php $active = request()->routeIs($match); @endphp
            <a href="{{ route($route) }}" @if($active) aria-current="page" @endif
               class="px-4 py-2.5 -mb-px border-b-2 text-sm font-medium whitespace-nowrap {{ $active ? 'border-primary-600 text-primary-700' : 'border-transparent text-gray-500 hover:text-gray-800 hover:border-gray-300' }}">{{ $label }}</a>
        @endforeach
    </div>
</nav>
