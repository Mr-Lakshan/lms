{{-- Chart card with a data-table view. Needs $title, $chart (labels + series), optional $type (line|bar), $money, $subtitle. --}}
@php
    $type ??= 'line';
    $money ??= null;
    $subtitle ??= null;
    $total = collect($chart['series'])->map(fn ($s) => array_sum($s['data']));
    $empty = $total->sum() == 0;
    $chartConfig = ['type' => $type, 'labels' => $chart['labels'], 'series' => $chart['series'], 'money' => $money];
    $fmt = fn ($v) => $money !== null ? $money . number_format((float) $v, fmod((float) $v, 1) ? 2 : 0) : number_format((float) $v);
@endphp
<section class="bg-white rounded-lg shadow-sm border border-gray-200" x-data="{ table: false }">
    <div class="px-6 pt-5 flex items-start justify-between gap-4">
        <div>
            <h3 class="text-base font-semibold text-gray-900">{{ $title }}</h3>
            @if($subtitle)<p class="text-xs text-gray-500 mt-0.5">{{ $subtitle }}</p>@endif
        </div>
        <button type="button" x-on:click="table = !table" class="no-print shrink-0 text-xs font-medium text-primary-700 hover:underline" x-text="table ? 'Show chart' : 'Show table'">Show table</button>
    </div>

    <div class="px-6 pb-5 pt-3">
        @if($empty)
            <div class="h-64 flex items-center justify-center text-sm text-gray-500 bg-gray-50 rounded-lg">No data in this period.</div>
        @else
            <div x-show="!table" class="relative h-64">
                <canvas role="img" aria-label="{{ $title }} chart"
                    data-chart='@json($chartConfig)'></canvas>
            </div>
        @endif

        <div x-show="table" x-cloak class="max-h-72 overflow-auto border border-gray-100 rounded-lg">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 sticky top-0">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Period</th>
                        @foreach($chart['series'] as $s)
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">{{ $s['name'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($chart['labels'] as $i => $label)
                    <tr>
                        <td class="px-3 py-1.5 text-gray-700">{{ $label }}</td>
                        @foreach($chart['series'] as $s)
                            <td class="px-3 py-1.5 text-right tabular-nums text-gray-900">{{ $fmt($s['data'][$i]) }}</td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 font-semibold">
                    <tr>
                        <td class="px-3 py-2 text-gray-700">Total</td>
                        @foreach($total as $t)<td class="px-3 py-2 text-right tabular-nums text-gray-900">{{ $fmt($t) }}</td>@endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</section>
