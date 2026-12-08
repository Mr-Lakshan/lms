{{--
    Export dropdown used on every report.
    Needs $url (export URL without a format) and optional $formats (default csv, xlsx, pdf).
--}}
@php
    $formats ??= ['csv', 'xlsx', 'pdf'];
    $sep = str_contains($url, '?') ? '&' : '?';
    $labels = [
        'csv' => ['CSV', 'Plain table, opens anywhere'],
        'xlsx' => ['Excel (.xlsx)', 'Formatted workbook, one sheet per table'],
        'pdf' => ['PDF', 'Ready to share or print'],
    ];
@endphp
<div class="relative no-print" x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false">
    <button type="button" x-on:click="open = !open" :aria-expanded="open.toString()" aria-haspopup="menu"
        class="inline-flex items-center gap-2 px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
        Export
        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
    </button>
    <div x-show="open" x-cloak x-transition.origin.top.right role="menu"
        class="absolute right-0 z-30 mt-2 w-64 bg-white rounded-lg shadow-lg ring-1 ring-black/5 py-1">
        @foreach($formats as $f)
            <a href="{{ $url . $sep . 'format=' . $f }}" role="menuitem" class="block px-4 py-2 hover:bg-gray-50" x-on:click="open = false">
                <span class="block text-sm font-medium text-gray-900">{{ $labels[$f][0] }}</span>
                <span class="block text-xs text-gray-500">{{ $labels[$f][1] }}</span>
            </a>
        @endforeach
        <div class="border-t border-gray-100 my-1"></div>
        <button type="button" role="menuitem" x-on:click="open = false; $nextTick(() => window.print())" class="w-full text-left px-4 py-2 hover:bg-gray-50">
            <span class="block text-sm font-medium text-gray-900">Print</span>
            <span class="block text-xs text-gray-500">This page, without menus and buttons</span>
        </button>
    </div>
</div>
