{{-- Lesson body shared by the admin preview and the student lesson player. Needs $lesson. --}}
{{-- VIDEO --}}
@if($lesson->isVideo())
    @if($lesson->video_file)
        <video controls preload="metadata" class="w-full rounded-lg bg-black max-h-[70vh]">
            <source src="{{ $lesson->video_file_url }}">
            Your browser does not support the video tag.
        </video>
    @elseif($lesson->embed_url)
        <div class="relative rounded-lg overflow-hidden bg-black" style="padding-bottom: 56.25%;">
            <iframe loading="lazy" src="{{ $lesson->embed_url }}" class="absolute inset-0 w-full h-full" frameborder="0"
                allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
        </div>
    @elseif($lesson->video_url)
        <video controls preload="metadata" class="w-full rounded-lg bg-black max-h-[70vh]">
            <source src="{{ $lesson->video_url }}">
        </video>
        <p class="text-xs text-gray-500">If the video doesn't play, <a href="{{ $lesson->video_url }}" target="_blank" rel="noopener" class="text-primary-600 hover:underline">open it directly</a>.</p>
    @else
        <div class="p-8 text-center text-gray-500 bg-gray-50 rounded-lg">No video added to this lesson yet.</div>
    @endif
@endif

{{-- PDF --}}
@if($lesson->isPdf())
    @if($lesson->pdf_url)
        <iframe loading="lazy" src="{{ $lesson->pdf_url }}#toolbar=1" class="w-full rounded-lg border border-gray-200" style="height: 75vh;"></iframe>
        <a href="{{ $lesson->pdf_url }}" target="_blank" rel="noopener" class="inline-flex items-center text-sm text-primary-600 hover:underline">Open / download PDF</a>
    @else
        <div class="p-8 text-center text-gray-500 bg-gray-50 rounded-lg">No PDF uploaded for this lesson yet.</div>
    @endif
@endif

{{-- EXTERNAL LINK --}}
@if($lesson->isLink())
    <div class="p-6 bg-amber-50 border border-amber-100 rounded-lg">
        @if($lesson->content)
            <p class="text-gray-700 whitespace-pre-line mb-4">{{ $lesson->content }}</p>
        @endif
        @if($lesson->external_url)
        <a href="{{ $lesson->external_url }}" target="_blank" rel="noopener noreferrer"
            class="inline-flex items-center px-5 py-2.5 bg-primary-600 text-white rounded-lg hover:bg-primary-700 font-medium">
            Open link
            <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
        </a>
        <p class="mt-2 text-xs text-gray-500 break-all">{{ $lesson->external_url }}</p>
        @endif
    </div>
@endif

{{-- TEXT (rich HTML from the editor, written by staff; cleaned by SafeHtml before showing) --}}
@if($lesson->isText() && $lesson->content)
    <article class="prose max-w-none text-gray-800 leading-relaxed lesson-content">{!! $lesson->safe_content !!}</article>
@endif

{{-- ASSIGNMENT (brief only; the student player adds the submission form) --}}
@if($lesson->isAssignment())
    @include('partials.assignment-details', ['assignment' => (($studentView ?? false) && ! $lesson->assignment?->is_published) ? null : $lesson->assignment])
@endif

{{-- IMAGES --}}
@if($lesson->hasImages())
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        @foreach($lesson->image_urls as $url)
            <a href="{{ $url }}" target="_blank"><img loading="lazy" decoding="async" src="{{ $url }}" alt="" class="w-full rounded-lg border border-gray-200 object-cover"></a>
        @endforeach
    </div>
@endif


{{-- Legacy attachment --}}
@if($lesson->attachment_url)
    <a href="{{ $lesson->attachment_url }}" target="_blank" class="inline-flex items-center text-sm text-primary-600 hover:underline">Download attachment</a>
@endif

@once
<style>
    .lesson-content h1 { font-size: 1.75rem; font-weight: 700; margin: 1rem 0 .5rem; }
    .lesson-content h2 { font-size: 1.4rem; font-weight: 700; margin: 1rem 0 .5rem; }
    .lesson-content h3 { font-size: 1.2rem; font-weight: 600; margin: .75rem 0 .5rem; }
    .lesson-content p { margin: .5rem 0; }
    .lesson-content ul { list-style: disc; padding-left: 1.5rem; margin: .5rem 0; }
    .lesson-content ol { list-style: decimal; padding-left: 1.5rem; margin: .5rem 0; }
    .lesson-content a { color: #7E513B; text-decoration: underline; }
    .lesson-content img { max-width: 100%; height: auto; border-radius: .5rem; }
    .lesson-content table { border-collapse: collapse; width: 100%; }
    .lesson-content td, .lesson-content th { border: 1px solid #e5e7eb; padding: .4rem .6rem; }
    .lesson-content blockquote { border-left: 4px solid #e5e7eb; padding-left: 1rem; color: #4b5563; }
    .lesson-content pre { background: #f3f4f6; padding: .75rem; border-radius: .5rem; overflow-x: auto; }
</style>
@endonce
