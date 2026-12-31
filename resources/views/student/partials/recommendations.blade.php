{{-- "Recommended for you" (Phase 13.5): $recommendations from CourseRecommender::forStudent --}}
@if($recommendations->isNotEmpty())
<section aria-labelledby="recommended-heading">
    <div class="flex items-center justify-between mb-4">
        <h3 id="recommended-heading" class="text-lg font-semibold text-gray-900">{{ __('Recommended for you') }}</h3>
        <a href="{{ route('student.courses.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">{{ __('All courses') }}</a>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @foreach($recommendations as $rec)
        @php $c = $rec['course']; @endphp
        <a href="{{ route('student.courses.show', $c) }}" class="group bg-white rounded-lg shadow-sm border border-gray-100 p-4 flex gap-4 hover:border-primary-300 hover:shadow">
            <span class="shrink-0 w-16 h-16 rounded-lg bg-primary-100 overflow-hidden">
                @if($c->thumbnail_url)<img loading="lazy" decoding="async" src="{{ $c->thumbnail_url }}" alt="" class="w-full h-full object-cover">@endif
            </span>
            <span class="min-w-0">
                <span class="block font-semibold text-gray-900 group-hover:text-primary-700 line-clamp-2">{{ $c->title }}</span>
                <span class="block mt-1 text-xs text-gray-500">{{ ucfirst($c->level) }} · {{ $c->isFree() ? __('Free') : \App\Support\Money::format((float) $c->price, auth()->user()->organization?->currencyCode()) }}</span>
                <span class="mt-1.5 flex items-start gap-1 text-sm text-gray-700">
                    @if($rec['ai'])<svg class="w-4 h-4 mt-0.5 shrink-0 text-violet-500" fill="currentColor" viewBox="0 0 20 20" aria-label="AI"><path d="M10 2l1.8 4.6L16.5 8l-4.7 1.4L10 14l-1.8-4.6L3.5 8l4.7-1.4L10 2zm6 10l.9 2.1 2.1.9-2.1.9L16 18l-.9-2.1L13 15l2.1-.9L16 12z"/></svg>@endif
                    <span>{{ $rec['reason'] }}</span>
                </span>
            </span>
        </a>
        @endforeach
    </div>
</section>
@endif
