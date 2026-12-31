<div>
    @php
        $questions = $this->questions;
        $total = $questions->count();
        $question = $questions[$currentIndex] ?? null;
        $isMultiple = $question && $question->allowsMultipleAnswers();
    @endphp

    <!-- Header -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-6"
         x-data="{
            seconds: @js($this->secondsRemaining),
            display: '',
            tick() {
                if (this.seconds === null) return;
                if (this.seconds <= 0) { this.display = '00:00'; $wire.submitQuiz(); return; }
                const m = Math.floor(this.seconds / 60).toString().padStart(2,'0');
                const s = (this.seconds % 60).toString().padStart(2,'0');
                this.display = m + ':' + s;
                this.seconds--;
            }
         }"
         x-init="tick(); if (seconds !== null) setInterval(() => tick(), 1000)">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ $quiz->title }}</h1>
                @if($quiz->description)
                    <p class="mt-1 text-sm text-gray-600">{{ $quiz->description }}</p>
                @endif
                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-500">
                    <span>{{ $total }} questions</span>
                    <span>&middot;</span>
                    <span>{{ $questions->sum('points') }} points</span>
                    <span>&middot;</span>
                    <span>Pass mark: {{ $quiz->passing_score }}%</span>
                </div>
            </div>

            <!-- Timer -->
            <template x-if="seconds !== null">
                <div class="flex items-center px-4 py-3 rounded-lg"
                     :class="seconds <= 60 ? 'bg-red-50 text-red-700' : 'bg-primary-50 text-primary-700'">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span class="font-mono text-lg font-semibold" x-text="display"></span>
                </div>
            </template>
            <template x-if="seconds === null">
                <div class="flex items-center px-4 py-3 rounded-lg bg-gray-50 text-gray-500 text-sm">
                    No time limit
                </div>
            </template>
        </div>

        @if($quiz->instructions)
        <div class="mt-4 text-sm text-gray-600 bg-cream-100 border border-cream-500 rounded-lg p-4">
            {{ $quiz->instructions }}
        </div>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        <!-- Question navigator -->
        <aside class="lg:col-span-1 order-2 lg:order-1">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 lg:sticky lg:top-6">
                <h3 class="text-sm font-semibold text-gray-700 mb-3">Questions</h3>
                <div class="grid grid-cols-5 lg:grid-cols-4 gap-2">
                    @foreach($questions as $i => $q)
                        @php
                            $ans = $answers[$q->id] ?? null;
                            $isAnswered = is_array($ans) ? count($ans) > 0 : trim((string) $ans) !== '';
                            $isCurrent = $i === $currentIndex;
                        @endphp
                        <button type="button" wire:click="goTo({{ $i }})"
                            class="h-10 w-full rounded-lg text-sm font-semibold border transition duration-150
                                {{ $isCurrent
                                    ? 'bg-primary-600 text-white border-primary-600'
                                    : ($isAnswered
                                        ? 'bg-primary-50 text-primary-700 border-primary-200'
                                        : 'bg-white text-gray-600 border-gray-200 hover:border-primary-300') }}">
                            {{ $i + 1 }}
                        </button>
                    @endforeach
                </div>

                <div class="mt-5 pt-4 border-t border-gray-200">
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-gray-500">Answered</span>
                        <span class="font-semibold text-gray-900">{{ $this->answeredCount }} / {{ $total }}</span>
                    </div>
                    <div class="mt-2 h-2 bg-gray-100 rounded-full overflow-hidden">
                        <div class="h-full bg-primary-600 rounded-full transition-all duration-300"
                             style="width: {{ $total ? ($this->answeredCount / $total) * 100 : 0 }}%"></div>
                    </div>
                </div>

                <button type="button"
                    x-data
                    @click="if (confirm('Submit the quiz? You cannot change answers after submitting.')) $wire.submitQuiz()"
                    wire:loading.attr="disabled"
                    class="mt-5 w-full inline-flex items-center justify-center px-4 py-2.5 bg-primary-600 text-white text-sm font-semibold rounded-lg hover:bg-mahogany-950 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-600 transition duration-150">
                    Submit Quiz
                </button>
            </div>
        </aside>

        <!-- Current question -->
        <section class="lg:col-span-3 order-1 lg:order-2">
            @if($question)
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6" wire:key="q-{{ $question->id }}">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-sm font-semibold text-primary-600">Question {{ $currentIndex + 1 }} of {{ $total }}</span>
                    <span class="text-xs font-medium text-gray-500 bg-gray-100 px-2.5 py-1 rounded-full">
                        {{ $question->points }} {{ Str::plural('point', $question->points) }}
                    </span>
                </div>

                <p class="text-lg font-medium text-gray-900 whitespace-pre-line">{{ $question->question_text }}</p>

                @if($question->image_url)
                    <img loading="lazy" decoding="async" src="{{ $question->image_url }}" alt="Question image" class="mt-4 max-h-72 rounded-lg border border-gray-200">
                @endif

                <div class="mt-6 space-y-3">
                    @if($question->isShortAnswer())
                        <textarea wire:model.blur="answers.{{ $question->id }}" rows="4"
                            placeholder="Type your answer here..."
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150"></textarea>
                        <p class="text-xs text-gray-500">This answer will be reviewed and graded manually.</p>
                    @elseif($question->isEssay())
                        <div x-data="{ text: @js((string) ($answers[$question->id] ?? '')) }">
                            <textarea wire:model.blur="answers.{{ $question->id }}" x-on:input="text = $event.target.value" rows="12"
                                placeholder="Write your answer here..."
                                class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 leading-relaxed"></textarea>
                            <div class="mt-1 flex justify-between text-xs text-gray-500">
                                <span>Essay answers are graded manually. Your text is saved when you click outside the box.</span>
                                <span x-text="(text.trim() ? text.trim().split(/\s+/).length : 0) + ' words'"></span>
                            </div>
                        </div>

                    @elseif($question->isTrueFalse())
                        @foreach(['true' => 'True', 'false' => 'False'] as $value => $label)
                        <label class="flex items-center p-4 border rounded-lg cursor-pointer transition duration-150
                            {{ ($answers[$question->id] ?? null) === $value ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:border-primary-300' }}">
                            <input type="radio" wire:model.live="answers.{{ $question->id }}" value="{{ $value }}"
                                class="h-4 w-4 text-primary-600 border-gray-300 focus:ring-primary-500">
                            <span class="ml-3 text-sm font-medium text-gray-900">{{ $label }}</span>
                        </label>
                        @endforeach

                    @else
                        {{-- Multiple choice (single or multiple correct) --}}
                        @if($isMultiple)
                            <p class="text-xs text-gray-500 mb-1">Select all that apply.</p>
                        @endif
                        @foreach($this->optionOrder($question) as $index)
                            @php
                                $option = $question->options[$index] ?? '';
                                $selected = $isMultiple
                                    ? in_array((string) $index, (array) ($answers[$question->id] ?? []))
                                    : ((string) ($answers[$question->id] ?? '') === (string) $index);
                            @endphp
                            <label class="flex items-center p-4 border rounded-lg cursor-pointer transition duration-150
                                {{ $selected ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:border-primary-300' }}">
                                <input type="{{ $isMultiple ? 'checkbox' : 'radio' }}"
                                    wire:model.live="answers.{{ $question->id }}" value="{{ $index }}"
                                    class="h-4 w-4 text-primary-600 border-gray-300 focus:ring-primary-500 {{ $isMultiple ? 'rounded' : '' }}">
                                <span class="ml-3 text-sm font-medium text-gray-900">{{ $option }}</span>
                            </label>
                        @endforeach
                    @endif
                </div>

                <!-- Navigation -->
                <div class="mt-8 flex items-center justify-between pt-5 border-t border-gray-200">
                    <button type="button" wire:click="previous" @disabled($currentIndex === 0)
                        class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed transition duration-150">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                        </svg>
                        Previous
                    </button>

                    @if($currentIndex < $total - 1)
                    <button type="button" wire:click="next"
                        class="inline-flex items-center px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-mahogany-950 transition duration-150">
                        Next
                        <svg class="w-4 h-4 ml-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </button>
                    @else
                    <button type="button"
                        @click="if (confirm('Submit the quiz? You cannot change answers after submitting.')) $wire.submitQuiz()"
                        class="inline-flex items-center px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-mahogany-950 transition duration-150">
                        Submit Quiz
                    </button>
                    @endif
                </div>
            </div>
            @endif
        </section>
    </div>
</div>
