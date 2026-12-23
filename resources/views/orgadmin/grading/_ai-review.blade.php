{{--
    Plagiarism check + AI grading suggestion for one written answer.
    $similarity  result of SimilarityChecker::bestMatch (null = too short to check)
    $review      saved ai_review array or null
    $aiGrading   AI grading feature available
    $formId      id of the form that asks for a (new) suggestion
    $pointsField / $feedbackField   CSS selectors of the inputs "Use suggestion" fills in
    $unit        'points' or 'marks'
--}}
@php
    $likelihood = $review['ai_written']['likelihood'] ?? null;
    $chip = ['low' => 'bg-green-100 text-green-800', 'medium' => 'bg-amber-100 text-amber-800', 'high' => 'bg-red-100 text-red-800'];
@endphp
<div class="mt-4 space-y-3">
    @if($similarity)
        @php $p = $similarity['percent']; @endphp
        <p class="flex items-start gap-2 text-sm {{ $p >= 50 ? 'text-red-800' : ($p >= 25 ? 'text-amber-800' : 'text-gray-600') }}">
            <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2"/></svg>
            @if($similarity['compared'] === 0)
                Similarity check: no other answers to compare with yet.
            @elseif($p >= 10)
                <span><strong>{{ $p }}% the same</strong> as
                    @if($similarity['url'])<a href="{{ $similarity['url'] }}" class="underline hover:no-underline">{{ $similarity['label'] }}'s answer</a>@else{{ $similarity['label'] }}'s answer @endif
                    (word-for-word, compared with {{ $similarity['compared'] }} other {{ Str::plural('answer', $similarity['compared']) }}).</span>
            @else
                Similarity check: no close match among {{ $similarity['compared'] }} other {{ Str::plural('answer', $similarity['compared']) }}.
            @endif
        </p>
    @endif

    @if($aiGrading || $review)
    <div class="rounded-lg border border-violet-200 bg-violet-50 p-4 text-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="font-semibold text-violet-900 flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                @if($review) AI suggestion: {{ $review['score'] }} / {{ $review['max'] }} {{ $unit }} @else AI grading assistant @endif
            </p>
            <div class="flex items-center gap-2">
                @if($review)
                <button type="button" class="px-3 py-1.5 bg-violet-600 text-white rounded-md text-xs font-semibold hover:bg-violet-700"
                    data-ai-points="{{ $review['score'] }}" data-ai-feedback="{{ $review['feedback'] }}"
                    data-points-field="{{ $pointsField }}" data-feedback-field="{{ $feedbackField }}" onclick="lmsUseAiSuggestion(this)">Use suggestion</button>
                @endif
                @if($aiGrading)
                <button type="submit" form="{{ $formId }}" class="px-3 py-1.5 bg-white border border-violet-300 text-violet-800 rounded-md text-xs font-medium hover:bg-violet-100"
                    onclick="this.disabled=true; this.textContent='Asking AI…'; this.form.submit();">{{ $review ? 'Ask again' : 'Suggest a grade with AI' }}</button>
                @endif
            </div>
        </div>

        @if($review)
            @if($review['feedback'])<p class="mt-2 text-gray-800 whitespace-pre-line">{{ $review['feedback'] }}</p>@endif
            @if($review['strengths'] || $review['improvements'])
            <div class="mt-2 grid sm:grid-cols-2 gap-3">
                @if($review['strengths'])
                <div><p class="text-xs font-semibold text-gray-500 uppercase">Strengths</p>
                    <ul class="mt-1 list-disc list-inside text-gray-700">@foreach($review['strengths'] as $line)<li>{{ $line }}</li>@endforeach</ul></div>
                @endif
                @if($review['improvements'])
                <div><p class="text-xs font-semibold text-gray-500 uppercase">To improve</p>
                    <ul class="mt-1 list-disc list-inside text-gray-700">@foreach($review['improvements'] as $line)<li>{{ $line }}</li>@endforeach</ul></div>
                @endif
            </div>
            @endif
            @if($likelihood)
            <p class="mt-3 flex flex-wrap items-center gap-2 text-gray-700">
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $chip[$likelihood] }}">AI-written: {{ $likelihood }}</span>
                <span class="text-xs">{{ $review['ai_written']['reason'] }} <span class="text-gray-500">(an estimate, not proof)</span></span>
            </p>
            @endif
            <p class="mt-2 text-xs text-gray-500">Suggested {{ \Illuminate\Support\Carbon::parse($review['at'])->diffForHumans() }}. The student sees nothing until you save your own grade.</p>
        @else
            <p class="mt-1 text-gray-600">Get a suggested {{ $unit === 'marks' ? 'mark' : 'score' }} with feedback and an "AI-written?" estimate. You decide what the student gets.</p>
        @endif
    </div>
    @endif
</div>

@once
@push('scripts')
<script>
    function lmsUseAiSuggestion(button) {
        const set = (selector, value) => {
            const el = document.querySelector(selector);
            if (!el) return;
            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
        };
        set(button.dataset.pointsField, button.dataset.aiPoints);
        if (button.dataset.aiFeedback) set(button.dataset.feedbackField, button.dataset.aiFeedback);
        button.textContent = 'Filled in ✓';
    }
</script>
@endpush
@endonce
