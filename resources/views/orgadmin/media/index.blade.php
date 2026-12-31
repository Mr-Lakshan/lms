@extends('layouts.orgadmin')

@section('title', 'Media & Storage')

@section('content')
@php
    $pct = $quotaBytes > 0 ? min(100, round($used / $quotaBytes * 100, 1)) : 0;
    $fmt = fn ($b) => \App\Models\Media::formatBytes($b);
@endphp
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Media &amp; Storage</h2>
            <p class="mt-2 text-sm text-gray-600">Every file uploaded to your courses, lessons and quizzes.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.media.sync') }}">
                @csrf
                <button type="submit" class="px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50"
                    title="Add files uploaded before the media library existed">Scan existing files</button>
            </form>
            <form method="POST" action="{{ route('admin.media.cleanup') }}" onsubmit="return confirm('Delete files that are no longer used by any course, lesson or question?')">
                @csrf
                <button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Clean up unused files</button>
            </form>
        </div>
    </div>

    <!-- Usage -->
    <div class="bg-white shadow-sm rounded-lg p-6">
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2">
            <div>
                <p class="text-sm text-gray-500">Storage used</p>
                <p class="text-3xl font-bold text-gray-900">{{ $fmt($used) }}
                    @if($quotaBytes > 0)<span class="text-base font-normal text-gray-500">of {{ $fmt($quotaBytes) }}</span>@endif
                </p>
            </div>
            @if($saved > 0)
            <p class="text-sm text-green-700">Image optimization saved {{ $fmt($saved) }}</p>
            @endif
        </div>
        @if($quotaBytes > 0)
        <div class="mt-4 h-3 bg-gray-100 rounded-full overflow-hidden">
            <div class="h-full rounded-full {{ $pct >= 90 ? 'bg-red-500' : ($pct >= 75 ? 'bg-amber-500' : 'bg-primary-600') }}" style="width: {{ $pct }}%"></div>
        </div>
        <p class="mt-1 text-xs text-gray-500">{{ $pct }}% of your storage quota</p>
        @endif

        <div class="mt-6 grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
            @foreach($collections as $key => $label)
            @php $row = $byCollection[$key] ?? null; @endphp
            <a href="{{ route('admin.media.index', ['collection' => $key]) }}"
                class="block rounded-lg border p-4 transition {{ request('collection') === $key ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:border-primary-300' }}">
                <p class="text-xs font-medium text-gray-500">{{ $label }}</p>
                <p class="mt-1 text-lg font-semibold text-gray-900">{{ $fmt($row->bytes ?? 0) }}</p>
                <p class="text-xs text-gray-400">{{ $row->files ?? 0 }} {{ Str::plural('file', $row->files ?? 0) }}</p>
            </a>
            @endforeach
        </div>
    </div>

    <!-- Files -->
    <div class="bg-white shadow-sm rounded-lg overflow-hidden">
        <form method="GET" action="{{ route('admin.media.index') }}" class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by file name…" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <select name="collection" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
                <option value="">All types</option>
                @foreach($collections as $key => $label)
                <option value="{{ $key }}" @selected(request('collection') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="sort" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
                <option value="">Newest first</option>
                <option value="size" @selected(request('sort') === 'size')>Largest first</option>
            </select>
            <button type="submit" class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm">Filter</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">File</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Size</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Used by</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Uploaded</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($files as $file)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3 min-w-0">
                                @if($file->isImage())
                                    <img loading="lazy" decoding="async" src="{{ $file->url }}" alt="" class="h-10 w-10 rounded object-cover flex-shrink-0 border border-gray-200">
                                @else
                                    <div class="h-10 w-10 rounded bg-gray-100 flex items-center justify-center text-xs font-semibold text-gray-500 flex-shrink-0">
                                        {{ strtoupper(pathinfo($file->path, PATHINFO_EXTENSION)) }}
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <a href="{{ $file->url }}" target="_blank" class="font-medium text-gray-900 hover:text-primary-600 truncate block max-w-xs">{{ $file->original_name ?? basename($file->path) }}</a>
                                    @if($file->width)
                                    <p class="text-xs text-gray-400">{{ $file->width }}×{{ $file->height }}</p>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $file->collection_label }}</td>
                        <td class="px-4 py-3 text-right text-gray-900 whitespace-nowrap">
                            {{ $file->formatted_size }}
                            @if($file->original_size && $file->original_size > $file->size)
                            <span class="block text-xs text-green-600">was {{ $fmt($file->original_size) }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            @if($file->mediable_type)
                                {{ class_basename($file->mediable_type) }} #{{ $file->mediable_id }}
                            @else
                                <span class="text-amber-600">Not attached</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-500 whitespace-nowrap">
                            {{ \App\Support\Regional::format($file->created_at, 'M j, Y') }}
                            @if($file->uploader)<span class="block text-xs">{{ $file->uploader->name }}</span>@endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-gray-500">
                            No files yet. If you uploaded files before this page existed, click <span class="font-medium">Scan existing files</span>.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($files->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $files->links() }}</div>
        @endif
    </div>
</div>
@endsection
