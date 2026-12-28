{{-- Study assistant chat button (Phase 13.5). $chatCourse / $chatLesson give it the page's course and lesson. --}}
@php
    $chatContext = $chatLesson?->title ?? $chatCourse?->title;
    $chatConfig = [
        'course' => $chatCourse?->id,
        'lesson' => $chatLesson?->id,
        'urls' => ['history' => route('student.assistant.history'), 'send' => route('student.assistant.send'), 'clear' => route('student.assistant.clear')],
        'csrf' => csrf_token(),
        'greeting' => $chatContext
            ? __('Hi! Ask me anything about ":title". I explain things and give hints, but I won\'t do your quizzes for you.', ['title' => $chatContext])
            : __('Hi! I can help you understand your courses and find your way around. What would you like to know?'),
    ];
@endphp
<div x-data="lmsStudyChat(@js($chatConfig))" class="fixed bottom-4 right-4 z-40 print:hidden" @keydown.escape.window="open = false">
    <button type="button" x-show="!open" @click="toggle()" class="flex items-center gap-2 pl-3 pr-4 py-3 rounded-full bg-primary-600 text-white shadow-lg hover:bg-primary-700 focus:outline-none focus:ring-4 focus:ring-primary-300" aria-label="{{ __('Open the study assistant') }}">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
        <span class="text-sm font-semibold">{{ __('Ask AI') }}</span>
    </button>

    <div x-show="open" x-cloak x-transition.origin.bottom.right role="dialog" aria-label="{{ __('Study assistant') }}"
         class="w-[calc(100vw-2rem)] sm:w-96 h-[min(36rem,calc(100vh-2rem))] bg-white rounded-xl shadow-2xl border border-gray-200 flex flex-col overflow-hidden">
        <div class="px-4 py-3 bg-primary-600 text-white flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="font-semibold">{{ __('Study assistant') }}</p>
                @if($chatContext)<p class="text-xs text-primary-100 truncate">{{ __('About') }}: {{ $chatContext }}</p>@endif
            </div>
            <div class="flex items-center gap-1 shrink-0">
                <button type="button" @click="clear()" x-show="messages.length" class="px-2 py-1 rounded text-xs text-primary-100 hover:bg-primary-700 hover:text-white">{{ __('New chat') }}</button>
                <button type="button" @click="open = false" class="p-1 rounded hover:bg-primary-700" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <div x-ref="list" class="flex-1 overflow-y-auto p-4 space-y-3 bg-gray-50" aria-live="polite">
            <div class="max-w-[85%] px-3 py-2 rounded-lg bg-white border border-gray-200 text-sm text-gray-800" x-text="config.greeting"></div>
            <template x-for="(m, i) in messages" :key="i">
                <div :class="m.role === 'user' ? 'flex justify-end' : 'flex'">
                    <div class="max-w-[85%] px-3 py-2 rounded-lg text-sm whitespace-pre-line break-words"
                         :class="m.role === 'user' ? 'bg-primary-600 text-white' : (m.error ? 'bg-red-50 border border-red-200 text-red-800' : 'bg-white border border-gray-200 text-gray-800')"
                         x-text="m.content"></div>
                </div>
            </template>
            <div x-show="busy" class="flex"><div class="px-3 py-2 rounded-lg bg-white border border-gray-200 text-sm text-gray-500">{{ __('Thinking…') }}</div></div>
        </div>

        <form @submit.prevent="send()" class="p-3 border-t border-gray-200 bg-white">
            <div class="flex items-end gap-2">
                <label for="lms-chat-input" class="sr-only">{{ __('Your question') }}</label>
                <textarea id="lms-chat-input" x-ref="input" x-model="draft" rows="2" maxlength="1500" @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); send(); }"
                    placeholder="{{ __('Type your question…') }}" class="flex-1 resize-none px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"></textarea>
                <button type="submit" :disabled="busy || !draft.trim()" class="px-3 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700 disabled:opacity-50">{{ __('Send') }}</button>
            </div>
            <p class="mt-1.5 text-[11px] text-gray-400">{{ __('AI can make mistakes. Check important facts with your teacher.') }}</p>
        </form>
    </div>
</div>

@once
@push('scripts')
<script>
    function lmsStudyChat(config) {
        return {
            config, open: false, loaded: false, busy: false, draft: '', messages: [],
            headers() {
                return { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.config.csrf, 'X-Requested-With': 'XMLHttpRequest' };
            },
            query() {
                return this.config.course ? '?course=' + this.config.course : '';
            },
            async toggle() {
                this.open = true;
                this.$nextTick(() => this.$refs.input.focus());
                if (this.loaded) return;
                this.loaded = true;
                try {
                    const res = await fetch(this.config.urls.history + this.query(), { headers: this.headers() });
                    if (res.ok) this.messages = (await res.json()).messages;
                } catch (e) {}
                this.scroll();
            },
            async send() {
                const text = this.draft.trim();
                if (!text || this.busy) return;
                this.messages.push({ role: 'user', content: text });
                this.draft = '';
                this.busy = true;
                this.scroll();
                try {
                    const res = await fetch(this.config.urls.send, {
                        method: 'POST', headers: this.headers(),
                        body: JSON.stringify({ message: text, course: this.config.course, lesson: this.config.lesson }),
                    });
                    const data = await res.json().catch(() => ({}));
                    this.messages.push(res.ok
                        ? { role: 'assistant', content: data.reply }
                        : { role: 'assistant', error: true, content: data.error || data.message || 'Something went wrong. Please try again.' });
                } catch (e) {
                    this.messages.push({ role: 'assistant', error: true, content: 'No connection. Please try again.' });
                }
                this.busy = false;
                this.scroll();
            },
            async clear() {
                await fetch(this.config.urls.clear + this.query(), { method: 'DELETE', headers: this.headers() }).catch(() => {});
                this.messages = [];
            },
            scroll() {
                this.$nextTick(() => { const l = this.$refs.list; l.scrollTop = l.scrollHeight; });
            },
        };
    }
</script>
@endpush
@endonce
