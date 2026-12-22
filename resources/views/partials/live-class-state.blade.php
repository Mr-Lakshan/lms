{{-- Status pill for a live class. --}}
@php
    $state = $class->state();
    [$cls, $label] = match ($state) {
        'live' => ['bg-red-600 text-white', 'Live now'],
        'ended' => ['bg-gray-100 text-gray-700', 'Ended'],
        'cancelled' => ['bg-gray-200 text-gray-600 line-through', 'Cancelled'],
        default => ['bg-sky-100 text-sky-800', 'Upcoming'],
    };
@endphp
<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-semibold whitespace-nowrap {{ $cls }}">
    @if($state === 'live')<span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse" aria-hidden="true"></span>@endif{{ $label }}
</span>
