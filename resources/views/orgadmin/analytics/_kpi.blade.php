{{-- KPI tile. Needs $label, $metric (value/previous/delta), optional $money (symbol), $suffix, $hint. --}}
@php
    $money ??= null;
    $suffix ??= null;
    $fmt = function ($v) use ($money, $suffix) {
        $v = (float) $v;
        $text = $money !== null
            ? $money . number_format($v, fmod($v, 1) ? 2 : 0)
            : number_format($v, fmod($v, 1) ? 1 : 0);
        return $text . ($suffix ?? '');
    };
    $delta = $metric['delta'];
@endphp
<div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
    <p class="text-sm text-gray-500">{{ $label }}</p>
    <p class="mt-1 text-2xl font-semibold text-gray-900">{{ ! empty($metric['empty']) ? '—' : $fmt($metric['value']) }}</p>
    <p class="mt-1 text-xs text-gray-500 leading-snug">
        @if(! empty($metric['empty']))
            No data in this period
        @elseif($delta === null)
            <span class="font-semibold text-gray-700">New</span> — none in the previous period
        @elseif($delta == 0)
            <span class="font-semibold text-gray-700">No change</span> vs previous period
        @else
            <span class="whitespace-nowrap font-semibold {{ $delta > 0 ? 'text-green-700' : 'text-red-700' }}">
                <svg class="inline w-3 h-3 -mt-0.5" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true">
                    @if($delta > 0)<path d="M6 2l4 6H2z"/>@else<path d="M6 10L2 4h8z"/>@endif
                </svg>{{ $delta > 0 ? '+' : '' }}{{ abs($delta) >= 1000 ? number_format($delta) : $delta }}%</span>
            vs {{ $fmt($metric['previous']) }} in the previous period
        @endif
    </p>
</div>
