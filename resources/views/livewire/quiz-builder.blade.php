<div>
    @include('partials.livewire-flash')

    <!-- Header -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h3 class="text-xl font-bold text-gray-900">Quiz Builder</h3>
                <p class="text-sm text-gray-500 mt-1">
                    {{ $lesson ? 'Create and manage the quiz for this lesson' : 'Course-level quiz (not tied to a single lesson)' }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                @if($quiz)
                    <a href="{{ route('admin.grading.index', ['quiz' => $quiz->id]) }}"
                        class="inline-flex items-center px-4 py-2 rounded-lg font-medium bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 transition duration-150">
                        Attempts ({{ $attemptsCount }})
                        @if($pendingReviewCount)
                            <span class="ml-2 px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">{{ $pendingReviewCount }} to grade</span>
                        @endif
                    </a>
                    <button wire:click="openImport"
                        class="inline-flex items-center px-4 py-2 rounded-lg font-medium bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 transition duration-150">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        Import
                    </button>
                @endif
                @if($quiz)
                    <!-- Publish Toggle -->
                    <button 
                        wire:click="togglePublish"
                        class="inline-flex items-center px-4 py-2 rounded-lg font-medium transition duration-150 {{ $quiz->is_published ? 'bg-green-600 text-white hover:bg-green-700' : 'bg-gray-200 text-gray-700 hover:bg-gray-300' }}"
                    >
                        @if($quiz->is_published)
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            Published
                        @else
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                            </svg>
                            Unpublished
                        @endif
                    </button>
                @endif

                <!-- Settings Button -->
                <button 
                    wire:click="openQuizSettings"
                    class="inline-flex items-center px-4 py-2 bg-mahogany-600 text-white rounded-lg hover:bg-mahogany-700 transition duration-150 font-medium"
                >
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    </svg>
                    {{ $quiz ? 'Quiz Settings' : 'Create Quiz' }}
                </button>

                @if($quiz)
                    <!-- Add Question Button -->
                    <button 
                        wire:click="openAddQuestion"
                        class="inline-flex items-center px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition duration-150 font-medium"
                    >
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                        </svg>
                        Add Question
                    </button>
                @endif
            </div>
        </div>

        <!-- Quiz Info -->
        @if($quiz)
            <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm text-gray-600">
                <div class="flex items-center">
                    <svg class="w-5 h-5 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span>{{ $quiz->questions_count }} Questions
                        @if($quiz->usesQuestionPool())
                            <span class="text-gray-500">({{ $quiz->questions_per_attempt }} random per attempt)</span>
                        @endif
                    </span>
                </div>
                <div class="flex items-center">
                    <svg class="w-5 h-5 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"></path>
                    </svg>
                    <span>{{ $quiz->total_points }} Total Points</span>
                </div>
                <div class="flex items-center">
                    <svg class="w-5 h-5 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span>{{ $quiz->formatted_time_limit }}</span>
                </div>
                <div class="flex items-center">
                    <svg class="w-5 h-5 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                    <span>{{ $quiz->passing_score }}% Passing Score</span>
                </div>
            </div>
        @endif
    </div>

    <!-- Questions List -->
    @if($quiz && $quiz->questions->count() > 0)
        <!-- Question bank filters -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4 mb-4 flex flex-col md:flex-row md:items-center gap-3">
            <select wire:model.live="filterType" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
                <option value="">All types</option>
                @foreach(config('lms.questions.types') as $typeValue => $typeLabel)
                    <option value="{{ $typeValue }}">{{ $typeLabel }}</option>
                @endforeach
            </select>
            <select wire:model.live="filterCategory" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
                <option value="">All categories</option>
                @foreach($quizCategories as $cat)
                    <option value="{{ $cat }}">{{ $cat }}</option>
                @endforeach
            </select>
            <select wire:model.live="filterDifficulty" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
                <option value="">All difficulties</option>
                @foreach(config('lms.questions.difficulties') as $dValue => $dLabel)
                    <option value="{{ $dValue }}">{{ $dLabel }}</option>
                @endforeach
            </select>
            <div class="md:ml-auto text-sm text-gray-500 flex items-center gap-3">
                <span>Showing {{ $filteredQuestions->count() }} of {{ $quiz->questions->count() }}</span>
                @if($isFiltered)
                    <button wire:click="clearFilters" class="text-primary-600 hover:underline">Clear</button>
                @endif
            </div>
        </div>
        @if($isFiltered)
            <p class="text-xs text-gray-500 mb-2">Drag-and-drop reordering is turned off while filters are active.</p>
        @endif

        <div class="space-y-3" @unless($isFiltered) id="questions-list" @endunless>
            @forelse($filteredQuestions as $question)
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 question-item" data-question-id="{{ $question->id }}" wire:key="question-{{ $question->id }}">
                    <div class="flex items-start justify-between">
                        <div class="flex items-start space-x-4 flex-1">
                            <!-- Drag Handle -->
                            <div class="cursor-move text-gray-400 hover:text-gray-600 mt-1">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"></path>
                                </svg>
                            </div>

                            <!-- Question Type Icon -->
                            <div class="flex-shrink-0 mt-1">
                                @if($question->isMultipleChoice())
                                    <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-5 h-5 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                                        </svg>
                                    </div>
                                @elseif($question->isTrueFalse())
                                    <div class="w-10 h-10 bg-mahogany-100 rounded-lg flex items-center justify-center">
                                        <svg class="w-5 h-5 text-mahogany-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </div>
                                @else
                                    <div class="w-10 h-10 bg-cream-400 rounded-lg flex items-center justify-center">
                                        <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                    </div>
                                @endif
                            </div>

                            <!-- Question Content -->
                            <div class="flex-1">
                                <div class="flex items-start justify-between mb-3">
                                    <h4 class="text-base font-semibold text-gray-900 flex-1">{{ $question->question_text }}</h4>
                                    <span class="ml-4 px-2 py-1 bg-primary-100 text-primary-700 text-xs font-medium rounded">
                                        {{ $question->points }} {{ Str::plural('point', $question->points) }}
                                    </span>
                                </div>

                                <!-- Question Image -->
                                @if($question->image)
                                    <div class="mb-3">
                                        <img loading="lazy" decoding="async" src="{{ Storage::url($question->image) }}" alt="Question image" class="max-w-xs h-32 object-cover rounded-lg border border-gray-200">
                                    </div>
                                @endif

                                <!-- Options Display -->
                                @if($question->isMultipleChoice())
                                    <div class="space-y-2 mb-3">
                                        @foreach($question->options as $index => $option)
                                            <div class="flex items-center">
                                                <div class="w-6 h-6 rounded-full border-2 flex items-center justify-center mr-3 {{ in_array($index, array_map('intval', (array) $question->correct_answers), true) ? 'border-mahogany-600 bg-mahogany-50' : 'border-gray-300' }}">
                                                    @if(in_array($index, array_map('intval', (array) $question->correct_answers), true))
                                                        <svg class="w-4 h-4 text-mahogany-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                                        </svg>
                                                    @endif
                                                </div>
                                                <span class="text-sm {{ in_array($index, array_map('intval', (array) $question->correct_answers), true) ? 'text-mahogany-700 font-medium' : 'text-gray-700' }}">
                                                    {{ $option }}
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                @elseif($question->isTrueFalse())
                                    <div class="flex items-center space-x-4 mb-3">
                                        <span class="text-sm {{ $question->correct_answers[0] === 'true' ? 'text-mahogany-600 font-semibold' : 'text-gray-500' }}">
                                            ✓ True
                                        </span>
                                        <span class="text-sm {{ $question->correct_answers[0] === 'false' ? 'text-mahogany-600 font-semibold' : 'text-gray-500' }}">
                                            ✓ False
                                        </span>
                                    </div>
                                @endif

                                <!-- Type Badge -->
                                <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                                    <span>{{ $question->type_label }}</span>
                                    <span class="px-2 py-0.5 rounded-full {{ $question->difficulty === 'hard' ? 'bg-red-50 text-red-700' : ($question->difficulty === 'easy' ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-700') }}">{{ $question->difficulty_label }}</span>
                                    @if($question->category)
                                        <span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ $question->category }}</span>
                                    @endif
                                    @if($question->needsManualGrading())
                                        <span class="px-2 py-0.5 rounded-full bg-purple-50 text-purple-700">Manual grading</span>
                                    @endif
                                    @if($question->explanation)
                                        <span>•</span>
                                        <span>Has explanation</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex items-center space-x-2 ml-4">
                            <!-- Edit -->
                            <button 
                                wire:click="editQuestion({{ $question->id }})"
                                class="p-2 text-primary-600 hover:bg-primary-50 rounded-lg transition duration-150"
                                title="Edit Question"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                </svg>
                            </button>

                            <!-- Duplicate -->
                            <button
                                wire:click="duplicateQuestion({{ $question->id }})"
                                class="p-2 text-gray-600 hover:bg-gray-100 rounded-lg transition duration-150"
                                title="Duplicate Question"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                                </svg>
                            </button>

                            <!-- Delete -->
                            <button 
                                wire:click="deleteQuestion({{ $question->id }})"
                                wire:confirm="Are you sure you want to delete this question?"
                                class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition duration-150"
                                title="Delete Question"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-lg border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">No questions match these filters.</div>
            @endforelse
        </div>
    @elseif($quiz)
        <!-- Empty State -->
        <div class="bg-white rounded-lg border-2 border-dashed border-gray-300 p-12 text-center">
            <svg class="w-16 h-16 mx-auto mb-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <h3 class="text-lg font-medium text-gray-900 mb-2">No questions yet</h3>
            <p class="text-gray-500 mb-6">Get started by adding your first question to this quiz.</p>
            <button 
                wire:click="openAddQuestion"
                class="inline-flex items-center px-6 py-3 bg-primary-600 text-white rounded-lg hover:bg-primary-700 font-medium"
            >
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                Add First Question
            </button>
        </div>
    @else
        <!-- No Quiz Created -->
        <div class="bg-white rounded-lg border-2 border-dashed border-gray-300 p-12 text-center">
            <svg class="w-16 h-16 mx-auto mb-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
            </svg>
            <h3 class="text-lg font-medium text-gray-900 mb-2">No quiz created</h3>
            <p class="text-gray-500 mb-6">Create quiz settings first to start adding questions.</p>
            <button 
                wire:click="openQuizSettings"
                class="inline-flex items-center px-6 py-3 bg-mahogany-600 text-white rounded-lg hover:bg-mahogany-700 font-medium"
            >
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                </svg>
                Create Quiz Settings
            </button>
        </div>
    @endif

 <!-- Quiz Settings Modal -->
    @if($showQuizSettings)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="closeQuizSettings"></div>
            
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-3xl flex flex-col max-h-[90vh]">
                    
                    <!-- Header -->
                    <div class="flex-shrink-0 px-6 py-4 border-b border-gray-200">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-bold text-gray-900">
                                {{ $quiz ? 'Edit Quiz Settings' : 'Create Quiz' }}
                            </h3>
                            <button 
                                type="button"
                                wire:click="closeQuizSettings"
                                class="text-gray-400 hover:text-gray-500"
                            >
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Body -->
                    <div class="flex-1 overflow-y-auto px-6 py-4">
                        <form wire:submit.prevent="saveQuizSettings" id="quizSettingsForm" class="space-y-6">
                            
                            <!-- Basic Info -->
                            <div>
                                <h4 class="text-sm font-semibold text-gray-900 mb-3">Basic Information</h4>
                                
                                <!-- Quiz Title -->
                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Quiz Title <span class="text-red-500">*</span>
                                    </label>
                                    <input 
                                        type="text" 
                                        wire:model.blur="quizTitle"
                                        class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        placeholder="e.g., HTML Basics Quiz"
                                    >
                                    @error('quizTitle') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <!-- Description -->
                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                                    <textarea 
                                        wire:model.blur="quizDescription"
                                        rows="3"
                                        class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        placeholder="Brief description of this quiz..."
                                    ></textarea>
                                    @error('quizDescription') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <!-- Instructions -->
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Instructions</label>
                                    <textarea 
                                        wire:model.blur="quizInstructions"
                                        rows="3"
                                        class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        placeholder="Instructions for students taking this quiz..."
                                    ></textarea>
                                    @error('quizInstructions') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <!-- Quiz Settings -->
                            <div class="border-t border-gray-200 pt-6">
                                <h4 class="text-sm font-semibold text-gray-900 mb-3">Quiz Settings</h4>
                                
                                <div class="grid grid-cols-2 gap-4">
                                    <!-- Time Limit -->
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Time Limit (minutes)</label>
                                        <input 
                                            type="number" 
                                            wire:model.blur="timeLimit"
                                            min="1"
                                            placeholder="No limit"
                                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        >
                                        <p class="mt-1 text-xs text-gray-500">Leave empty for no time limit</p>
                                        @error('timeLimit') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <!-- Passing Score -->
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Passing Score (%) <span class="text-red-500">*</span>
                                        </label>
                                        <input 
                                            type="number" 
                                            wire:model.blur="passingScore"
                                            min="0"
                                            max="100"
                                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        >
                                        @error('passingScore') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <!-- Max Attempts -->
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Maximum Attempts</label>
                                        <input 
                                            type="number" 
                                            wire:model.blur="maxAttempts"
                                            min="1"
                                            placeholder="Unlimited"
                                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        >
                                        <p class="mt-1 text-xs text-gray-500">Leave empty for unlimited attempts</p>
                                        @error('maxAttempts') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <!-- Question Pool -->
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Questions per Attempt</label>
                                        <input
                                            type="number"
                                            wire:model.blur="questionPoolSize"
                                            min="1"
                                            placeholder="All ({{ $quiz ? $quiz->questions->count() : 0 }})"
                                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        >
                                        <p class="mt-1 text-xs text-gray-500">Question pool: each attempt draws this many questions at random. Leave empty to use all.</p>
                                        @error('questionPoolSize') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            </div>

                            <!-- Options -->
                            <div class="border-t border-gray-200 pt-6">
                                <h4 class="text-sm font-semibold text-gray-900 mb-3">Display Options</h4>
                                
                                <div class="space-y-3">
                                    <!-- Show Correct Answers -->
                                    <div class="flex items-start">
                                        <div class="flex items-center h-5">
                                            <input 
                                                type="checkbox" 
                                                id="showCorrectAnswers"
                                                wire:model="showCorrectAnswers"
                                                class="w-4 h-4 text-primary-600 border-gray-300 rounded focus:ring-primary-600"
                                            >
                                        </div>
                                        <div class="ml-3">
                                            <label for="showCorrectAnswers" class="text-sm font-medium text-gray-700">
                                                Show correct answers after submission
                                            </label>
                                            <p class="text-xs text-gray-500">Students can see which answers were correct</p>
                                        </div>
                                    </div>

                                    <!-- Randomize Questions -->
                                    <div class="flex items-start">
                                        <div class="flex items-center h-5">
                                            <input 
                                                type="checkbox" 
                                                id="randomizeQuestions"
                                                wire:model="randomizeQuestions"
                                                class="w-4 h-4 text-primary-600 border-gray-300 rounded focus:ring-primary-600"
                                            >
                                        </div>
                                        <div class="ml-3">
                                            <label for="randomizeQuestions" class="text-sm font-medium text-gray-700">
                                                Randomize question order
                                            </label>
                                            <p class="text-xs text-gray-500">Questions appear in random order for each attempt</p>
                                        </div>
                                    </div>

                                    <!-- Randomize Options -->
                                    <div class="flex items-start">
                                        <div class="flex items-center h-5">
                                            <input 
                                                type="checkbox" 
                                                id="randomizeOptions"
                                                wire:model="randomizeOptions"
                                                class="w-4 h-4 text-primary-600 border-gray-300 rounded focus:ring-primary-600"
                                            >
                                        </div>
                                        <div class="ml-3">
                                            <label for="randomizeOptions" class="text-sm font-medium text-gray-700">
                                                Randomize answer options
                                            </label>
                                            <p class="text-xs text-gray-500">Answer choices appear in random order</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- Footer -->
                    <div class="flex-shrink-0 px-6 py-4 bg-cream-100 border-t border-gray-200">
                        <div class="flex justify-end space-x-3">
                            <button 
                                type="button"
                                wire:click="closeQuizSettings"
                                class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 font-medium hover:bg-gray-100"
                            >
                                Cancel
                            </button>
                            <button 
                                type="submit"
                                form="quizSettingsForm"
                                class="px-6 py-2.5 bg-mahogany-600 text-white rounded-lg font-medium hover:bg-mahogany-700"
                            >
                                {{ $quiz ? 'Update Settings' : 'Create Quiz' }}
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    @endif

    <!-- Add/Edit Question Modal -->
    @if($showAddQuestion)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="closeAddQuestion"></div>
            
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-4xl flex flex-col max-h-[90vh]">
                    
                    <!-- Header -->
                    <div class="flex-shrink-0 px-6 py-4 border-b border-gray-200">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-bold text-gray-900">
                                {{ $editingQuestionId ? 'Edit Question' : 'Add New Question' }}
                            </h3>
                            <button 
                                type="button"
                                wire:click="closeAddQuestion"
                                class="text-gray-400 hover:text-gray-500"
                            >
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Body -->
                    <div class="flex-1 overflow-y-auto px-6 py-4">
                        <form wire:submit.prevent="saveQuestion" id="questionForm" class="space-y-6">
                            
                            <!-- Question Type -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Question Type</label>
                                <select 
                                    wire:model.live="questionType"
                                    class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                >
                                    @foreach(config('lms.questions.types') as $typeValue => $typeLabel)
                                        <option value="{{ $typeValue }}">{{ $typeLabel }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Category & Difficulty -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Category (optional)</label>
                                    <input type="text" wire:model.blur="questionCategory" list="question-category-list" maxlength="100"
                                        placeholder="e.g. Algebra, Chapter 2"
                                        class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600">
                                    <datalist id="question-category-list">
                                        @foreach($categorySuggestions as $cat)
                                            <option value="{{ $cat }}"></option>
                                        @endforeach
                                    </datalist>
                                    @error('questionCategory') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Difficulty</label>
                                    <select wire:model="questionDifficulty" class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600">
                                        @foreach(config('lms.questions.difficulties') as $dValue => $dLabel)
                                            <option value="{{ $dValue }}">{{ $dLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <!-- Question Text -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    Question <span class="text-red-500">*</span>
                                </label>
                                <textarea 
                                    wire:model.blur="questionText"
                                    rows="3"
                                    class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                    placeholder="Enter your question here..."
                                ></textarea>
                                @error('questionText') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>

                            <!-- Question Image -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Question Image (Optional)</label>
                                
                                @if($existingQuestionImage && !$questionImage)
                                    <div class="mb-3 relative inline-block">
                                        <img loading="lazy" decoding="async" src="{{ Storage::url($existingQuestionImage) }}" class="max-w-xs h-32 object-cover rounded-lg border-2 border-gray-200">
                                        <button 
                                            type="button"
                                            wire:click="removeExistingQuestionImage"
                                            class="absolute -top-2 -right-2 p-1 bg-red-500 text-white rounded-full hover:bg-red-600"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                            </svg>
                                        </button>
                                    </div>
                                @endif

                                @if($questionImage)
                                    <div class="mb-3 relative inline-block">
                                        <img loading="lazy" decoding="async" src="{{ $questionImage->temporaryUrl() }}" class="max-w-xs h-32 object-cover rounded-lg border-2 border-primary-600">
                                        <button 
                                            type="button"
                                            wire:click="removeQuestionImage"
                                            class="absolute -top-2 -right-2 p-1 bg-red-500 text-white rounded-full hover:bg-red-600"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                            </svg>
                                        </button>
                                    </div>
                                @endif

                                @if(!$questionImage)
                                    <input 
                                        type="file" 
                                        wire:model="questionImage"
                                        accept="image/*"
                                        class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-100 file:text-primary-700 hover:file:bg-primary-200"
                                    >
                                @endif
                                
                                @error('questionImage') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                
                                <div wire:loading wire:target="questionImage" class="mt-2 text-sm text-primary-600">Uploading...</div>
                            </div>

                            <!-- Multiple Choice Options -->
                            @if($questionType === 'multiple_choice')
                                <div class="border-t border-gray-200 pt-6">
                                    <div class="flex items-center justify-between mb-3">
                                        <label class="block text-sm font-medium text-gray-700">
                                            Answer Options <span class="text-red-500">*</span>
                                        </label>
                                        <button 
                                            type="button"
                                            wire:click="addOption"
                                            class="text-sm text-primary-600 hover:text-primary-700 font-medium"
                                        >
                                            + Add Option
                                        </button>
                                    </div>

                                    <div class="space-y-3">
                                        @foreach($options as $index => $option)
                                            <div class="flex items-center space-x-3" wire:key="option-{{ $index }}">
                                                <!-- Checkbox for correct answer -->
                                                <input 
                                                    type="checkbox" 
                                                    wire:model="correctAnswers"
                                                    value="{{ $index }}"
                                                    class="w-5 h-5 text-mahogany-600 border-gray-300 rounded focus:ring-mahogany-600"
                                                    title="Mark as correct answer"
                                                >

                                                <!-- Option input -->
                                                <input 
                                                    type="text" 
                                                    wire:model="options.{{ $index }}"
                                                    class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                                    placeholder="Option {{ $index + 1 }}"
                                                >

                                                <!-- Remove button -->
                                                @if(count($options) > 2)
                                                    <button 
                                                        type="button"
                                                        wire:click="removeOption({{ $index }})"
                                                        class="p-2 text-red-600 hover:bg-red-50 rounded-lg"
                                                    >
                                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                                        </svg>
                                                    </button>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                    <p class="mt-2 text-xs text-gray-500">Check the box next to correct answer(s)</p>
                                    @error('options.*') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    @error('correctAnswers') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            <!-- True/False Options -->
                            @if($questionType === 'true_false')
                                <div class="border-t border-gray-200 pt-6">
                                    <label class="block text-sm font-medium text-gray-700 mb-3">
                                        Correct Answer <span class="text-red-500">*</span>
                                    </label>
                                    <div class="flex items-center space-x-6">
                                        <label class="flex items-center">
                                            <input 
                                                type="radio" 
                                                wire:model="trueFalseAnswer"
                                                value="true"
                                                class="w-4 h-4 text-mahogany-600 border-gray-300 focus:ring-mahogany-600"
                                            >
                                            <span class="ml-2 text-sm text-gray-700">True</span>
                                        </label>
                                        <label class="flex items-center">
                                            <input 
                                                type="radio" 
                                                wire:model="trueFalseAnswer"
                                                value="false"
                                                class="w-4 h-4 text-red-600 border-gray-300 focus:ring-red-500"
                                            >
                                            <span class="ml-2 text-sm text-gray-700">False</span>
                                        </label>
                                    </div>
                                </div>
                            @endif

                            <!-- Short Answer / Essay: model answer for graders -->
                            @if(in_array($questionType, ['short_answer', 'essay']))
                                <div class="border-t border-gray-200 pt-6">
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        {{ $questionType === 'essay' ? 'Grading Guide / Model Answer' : 'Sample Answer' }} <span class="text-gray-400">(optional)</span>
                                    </label>
                                    <textarea 
                                        wire:model.blur="sampleAnswer"
                                        rows="3"
                                        class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        placeholder="Provide a sample correct answer for reference..."
                                    ></textarea>
                                    <p class="mt-1 text-xs text-gray-500">
                                        {{ $questionType === 'essay' ? 'Students write a long answer. ' : '' }}This question is graded manually by a teacher or admin; the guide is shown to graders.
                                    </p>
                                    @error('sampleAnswer') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            <!-- Explanation & Points -->
                            <div class="grid grid-cols-2 gap-4 border-t border-gray-200 pt-6">
                                <!-- Explanation -->
                                <div class="col-span-2">
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Explanation (Optional)
                                    </label>
                                    <textarea 
                                        wire:model.blur="questionExplanation"
                                        rows="2"
                                        class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                        placeholder="Explain why this is the correct answer..."
                                    ></textarea>
                                    <p class="mt-1 text-xs text-gray-500">Shown to students after they answer</p>
                                </div>

                                <!-- Points -->
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Points <span class="text-red-500">*</span>
                                    </label>
                                    <input 
                                        type="number" 
                                        wire:model.blur="questionPoints"
                                        min="1"
                                        class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-600"
                                    >
                                    @error('questionPoints') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                        </form>
                    </div>

                    <!-- Footer -->
                    <div class="flex-shrink-0 px-6 py-4 bg-cream-100 border-t border-gray-200">
                        <div class="flex justify-end space-x-3">
                            <button 
                                type="button"
                                wire:click="closeAddQuestion"
                                class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 font-medium hover:bg-gray-100"
                            >
                                Cancel
                            </button>
                            <button 
                                type="submit"
                                form="questionForm"
                                wire:loading.attr="disabled"
                                class="px-6 py-2.5 bg-primary-600 text-white rounded-lg font-medium hover:bg-primary-700 disabled:opacity-50"
                            >
                                <span wire:loading.remove wire:target="saveQuestion">
                                    {{ $editingQuestionId ? 'Update' : 'Add' }} Question
                                </span>
                                <span wire:loading wire:target="saveQuestion">Saving...</span>
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    @endif

    <!-- Import Questions Modal -->
    @if($showImport)
        <div class="fixed inset-0 z-50 overflow-y-auto" wire:key="import-modal">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="closeImport"></div>
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-2xl flex flex-col max-h-[90vh]">
                    <div class="flex-shrink-0 px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                        <h3 class="text-xl font-bold text-gray-900">Import Questions</h3>
                        <button type="button" wire:click="closeImport" class="text-gray-400 hover:text-gray-500">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">
                        <div class="text-sm text-gray-600 space-y-2">
                            <p>Upload a <strong>CSV</strong> or <strong>Excel (.xlsx)</strong> file with one question per row. Imported questions are added to the end of this quiz.</p>
                            <ul class="list-disc pl-5 space-y-1 text-xs text-gray-500">
                                <li><code>type</code>: multiple_choice, true_false, short_answer or essay</li>
                                <li><code>option_a</code> … <code>option_f</code>: answer choices (multiple choice only)</li>
                                <li><code>correct</code>: letter(s) like <code>B</code> or <code>A,C</code> for multiple choice; <code>true</code> / <code>false</code> for true/false</li>
                                <li><code>points</code>, <code>category</code>, <code>difficulty</code> (easy/medium/hard), <code>explanation</code>, <code>sample_answer</code> are optional</li>
                            </ul>
                            <a href="{{ route('admin.quizzes.import-template') }}" class="inline-flex items-center text-primary-600 hover:underline font-medium">
                                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                Download template (CSV)
                            </a>
                        </div>

                        <form wire:submit.prevent="importQuestions" id="importForm">
                            <input type="file" wire:model="importFile" accept=".csv,.txt,.xlsx,.xls"
                                class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                            <div wire:loading wire:target="importFile" class="mt-2 text-sm text-primary-600">Uploading…</div>
                            @error('importFile') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                        </form>

                        @if(!empty($importErrors))
                        <div class="bg-red-50 border border-red-200 rounded-lg p-4">
                            <p class="text-sm font-semibold text-red-800 mb-2">{{ count($importErrors) }} {{ Str::plural('row', count($importErrors)) }} skipped</p>
                            <ul class="text-sm text-red-700 space-y-1 max-h-48 overflow-y-auto">
                                @foreach($importErrors as $line => $message)
                                    <li><span class="font-mono">Row {{ $line }}:</span> {{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                        @endif
                    </div>
                    <div class="flex-shrink-0 px-6 py-4 bg-cream-100 border-t border-gray-200 flex justify-end space-x-3">
                        <button type="button" wire:click="closeImport" class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 font-medium hover:bg-gray-100">Close</button>
                        <button type="submit" form="importForm" wire:loading.attr="disabled" wire:target="importQuestions,importFile"
                            class="px-6 py-2.5 bg-primary-600 text-white rounded-lg font-medium hover:bg-primary-700 disabled:opacity-50">
                            <span wire:loading.remove wire:target="importQuestions">Import Questions</span>
                            <span wire:loading wire:target="importQuestions">Importing…</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Drag & Drop Script (runs once Livewire is ready) -->
    @script
    <script>
        // Also initialize on first load
        initializeQuestionSortable();

        function initializeQuestionSortable() {
            const questionsContainer = document.getElementById('questions-list');
            
            if (questionsContainer && typeof Sortable !== 'undefined' && !Sortable.get(questionsContainer)) {
                new Sortable(questionsContainer, {
                    animation: 150,
                    handle: '.cursor-move',
                    ghostClass: 'opacity-50',
                    dragClass: 'shadow-2xl',
                    onEnd: function(evt) {
                        const questionIds = Array.from(questionsContainer.children)
                            .map(item => item.getAttribute('data-question-id'))
                            .filter(id => id);

                        @this.call('updateQuestionOrder', questionIds);
                    }
                });
            }
        }

        // Re-initialize after Livewire updates
        Livewire.hook('morph.updated', () => {
            setTimeout(() => {
                initializeQuestionSortable();
            }, 100);
        });
    </script>
    @endscript
</div>