<div>
    <!-- Header -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h3 class="text-xl font-bold text-gray-900">Course Content</h3>
                <p class="text-sm text-gray-500 mt-1">Organize your course with chapters and lessons</p>
            </div>
            <button wire:click="openAddChapter"
                class="inline-flex items-center justify-center px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition duration-150 font-medium">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                Add Chapter
            </button>
        </div>
    </div>

    @include('partials.livewire-flash')

    <!-- Chapters List -->
    <div class="space-y-4" id="chapters-list">
        @forelse($course->chapters as $chapter)
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden"
            data-chapter-id="{{ $chapter->id }}">
            <!-- Chapter Header -->
            <div class="bg-gradient-to-r from-amber-50 to-orange-50 px-4 sm:px-6 py-4 border-b border-amber-200">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex items-start sm:items-center space-x-3 sm:space-x-4 flex-1">
                        <!-- Drag Handle -->
                        <div class="cursor-move text-gray-400 hover:text-gray-600 flex-shrink-0 mt-1 sm:mt-0">
                            <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 8h16M4 16h16"></path>
                            </svg>
                        </div>

                        <div class="flex-1 min-w-0">
                            <h4 class="text-base sm:text-lg font-bold text-gray-900 truncate">{{ $chapter->title }}</h4>
                            @if($chapter->description)
                            <p class="text-xs sm:text-sm text-gray-600 mt-1 line-clamp-2">{{ $chapter->description }}
                            </p>
                            @endif
                            <p class="text-xs text-gray-500 mt-1">
                                {{ $chapter->lessons->count() }} lessons
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2 flex-shrink-0">
                        <!-- Add Lesson -->
                        <button wire:click="openAddLesson({{ $chapter->id }})"
                            class="flex-1 sm:flex-initial px-3 py-1.5 bg-white border border-primary-300 text-primary-700 rounded-lg hover:bg-primary-50 transition duration-150 text-xs sm:text-sm font-medium">
                            <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                            </svg>
                            Add Lesson
                        </button>

                        <!-- Edit Chapter -->
                        <button wire:click="editChapter({{ $chapter->id }})"
                            class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition duration-150"
                            title="Edit Chapter">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                </path>
                            </svg>
                        </button>

                        <!-- Delete Chapter -->
                        <button wire:click="deleteChapter({{ $chapter->id }})"
                            wire:confirm="Are you sure? This will delete all lessons in this chapter."
                            class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition duration-150"
                            title="Delete Chapter">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                </path>
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Lessons List -->
            <div class="p-4">
                @if($chapter->lessons->count() > 0)
                <div class="space-y-2" id="lessons-{{ $chapter->id }}">
                    @foreach($chapter->lessons as $lesson)
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between p-3 sm:p-4 bg-gray-50 rounded-lg border border-gray-200 hover:border-primary-300 transition duration-150 lesson-item gap-3"
                        data-lesson-id="{{ $lesson->id }}">
                        <div class="flex items-start sm:items-center space-x-3 sm:space-x-4 flex-1 min-w-0">
                            <!-- Drag Handle -->
                            <div class="cursor-move text-gray-400 hover:text-gray-600 flex-shrink-0 mt-1 sm:mt-0">
                                <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 8h16M4 16h16"></path>
                                </svg>
                            </div>

                            <!-- Lesson Type Icon -->
                            <div class="flex-shrink-0">
                                @if($lesson->content_type === 'video')
                                <div
                                    class="w-8 h-8 sm:w-10 sm:h-10 bg-red-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-red-600" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z">
                                        </path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                                @elseif($lesson->content_type === 'pdf')
                                <div
                                    class="w-8 h-8 sm:w-10 sm:h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-blue-600" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                                        </path>
                                    </svg>
                                </div>
                                @elseif($lesson->content_type === 'text')
                                <div
                                    class="w-8 h-8 sm:w-10 sm:h-10 bg-green-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-green-600" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                        </path>
                                    </svg>
                                </div>
                                @elseif($lesson->content_type === 'link')
                                <div
                                    class="w-8 h-8 sm:w-10 sm:h-10 bg-amber-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-amber-600" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1">
                                        </path>
                                    </svg>
                                </div>
                                @else
                                <div
                                    class="w-8 h-8 sm:w-10 sm:h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-purple-600" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                        </path>
                                    </svg>
                                </div>
                                @endif
                            </div>

                            <div class="flex-1 min-w-0">
                                <h4 class="font-semibold text-gray-900 text-sm sm:text-base truncate">{{ $lesson->title
                                    }}</h4>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-1 text-xs text-gray-500">
                                    <span>{{ $lesson->type_label }}</span>
                                    @if($lesson->content_type === 'quiz')
                                        @if($lesson->quiz)
                                        <span class="px-2 py-0.5 rounded-full text-xs {{ $lesson->quiz->is_published ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                                            {{ $lesson->quiz->is_published ? 'Quiz published' : 'Quiz draft' }}
                                        </span>
                                        @else
                                        <span class="px-2 py-0.5 bg-amber-100 text-amber-700 rounded-full text-xs">No quiz yet</span>
                                        @endif
                                    @endif
                                    @if($lesson->content_type === 'assignment')
                                        @if($lesson->assignment)
                                        <span class="px-2 py-0.5 rounded-full text-xs {{ $lesson->assignment->is_published ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                                            {{ $lesson->assignment->is_published ? 'Assignment published' : 'Assignment draft' }}
                                        </span>
                                        @if($lesson->assignment->due_at)
                                        <span>• due {{ \App\Support\Regional::format($lesson->assignment->due_at, 'M j') }}</span>
                                        @endif
                                        @else
                                        <span class="px-2 py-0.5 bg-amber-100 text-amber-700 rounded-full text-xs">Not set up yet</span>
                                        @endif
                                    @endif
                                    @if($lesson->content_type === 'link' && $lesson->external_url)
                                    <span class="truncate max-w-[16rem]">• {{ parse_url($lesson->external_url, PHP_URL_HOST) }}</span>
                                    @endif
                                    @if($lesson->duration_minutes)
                                    <span>• {{ $lesson->duration_minutes }} min</span>
                                    @endif
                                    @if($lesson->is_free)
                                    <span
                                        class="px-2 py-0.5 bg-green-100 text-green-700 rounded-full text-xs">Free</span>
                                    @endif
                                </div>

                                {{-- 🆕 File Type Indicators --}}
                                <div class="flex items-center space-x-2 text-xs text-gray-500 mt-1">
                                    @if($lesson->pdf_file)
                                    <span class="flex items-center text-red-600">
                                        <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                            <path
                                                d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z">
                                            </path>
                                        </svg>
                                        PDF
                                    </span>
                                    @endif

                                    @if($lesson->video_file)
                                    <span class="flex items-center text-blue-600">
                                        <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                            <path
                                                d="M2 6a2 2 0 012-2h6a2 2 0 012 2v8a2 2 0 01-2 2H4a2 2 0 01-2-2V6zM14.553 7.106A1 1 0 0014 8v4a1 1 0 00.553.894l2 1A1 1 0 0018 13V7a1 1 0 00-1.447-.894l-2 1z">
                                            </path>
                                        </svg>
                                        Video
                                    </span>
                                    @endif

                                    @if($lesson->images && count($lesson->images) > 0)
                                    <span class="flex items-center text-purple-600">
                                        <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd"
                                                d="M4 3a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V5a2 2 0 00-2-2H4zm12 12H4l4-8 3 6 2-4 3 6z"
                                                clip-rule="evenodd"></path>
                                        </svg>
                                        {{ count($lesson->images) }} {{ count($lesson->images) == 1 ? 'image' : 'images'
                                        }}
                                    </span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center space-x-2 flex-shrink-0 sm:ml-auto">
                            @if($lesson->content_type === 'quiz')
                            <a href="{{ route('admin.lessons.quiz', $lesson) }}"
                                class="p-2 text-purple-600 hover:bg-purple-50 rounded-lg transition duration-150"
                                title="Manage Quiz">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                    </path>
                                </svg>
                            </a>
                            @endif
                            @if($lesson->content_type === 'assignment')
                            <a href="{{ route('admin.lessons.assignment', $lesson) }}"
                                class="p-2 text-teal-600 hover:bg-teal-50 rounded-lg transition duration-150"
                                title="Assignment settings & submissions">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4">
                                    </path>
                                </svg>
                            </a>
                            @endif
                            <a href="{{ route('admin.lessons.preview', $lesson) }}" target="_blank"
                                class="p-2 text-gray-600 hover:bg-gray-100 rounded-lg transition duration-150"
                                title="Preview Lesson">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                </svg>
                            </a>
                            <button wire:click="editLesson({{ $lesson->id }})"
                                class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition duration-150"
                                title="Edit Lesson">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                    </path>
                                </svg>
                            </button>
                            <button wire:click="deleteLesson({{ $lesson->id }})"
                                wire:confirm="Are you sure you want to delete this lesson?"
                                class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition duration-150"
                                title="Delete Lesson">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                    </path>
                                </svg>
                            </button>
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="text-center py-8 text-gray-500">
                    <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                        </path>
                    </svg>
                    <p class="text-sm">No lessons yet. Click "Add Lesson" to get started.</p>
                </div>
                @endif
            </div>
        </div>
        @empty
        <div class="text-center py-12 bg-white rounded-lg shadow-sm border border-gray-200">
            <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                </path>
            </svg>
            <p class="text-gray-500 text-lg">No chapters yet</p>
            <p class="text-gray-400 text-sm mt-1">Click "Add Chapter" to create your first chapter</p>
        </div>
        @endforelse
    </div>

    <!-- Course-level quizzes (final exam etc.) -->
    <div class="mt-8 bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Course Quizzes</h3>
                <p class="text-sm text-gray-500 mt-1">Assessments attached to the whole course rather than a single lesson, e.g. a final exam.</p>
            </div>
            <button wire:click="addCourseQuiz" wire:loading.attr="disabled"
                class="inline-flex items-center justify-center px-4 py-2 bg-mahogany-700 text-white rounded-lg hover:bg-mahogany-800 transition duration-150 font-medium">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                Add Course Quiz
            </button>
        </div>

        @if($course->courseQuizzes->isNotEmpty())
        <div class="mt-4 divide-y divide-gray-100 border border-gray-100 rounded-lg">
            @foreach($course->courseQuizzes as $courseQuiz)
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4" wire:key="course-quiz-{{ $courseQuiz->id }}">
                <div class="min-w-0">
                    <p class="font-semibold text-gray-900 truncate">{{ $courseQuiz->title }}</p>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ $courseQuiz->questions->count() }} {{ Str::plural('question', $courseQuiz->questions->count()) }}
                        · {{ $courseQuiz->passing_score }}% to pass
                        · <span class="{{ $courseQuiz->is_published ? 'text-green-700' : 'text-gray-500' }}">{{ $courseQuiz->is_published ? 'Published' : 'Draft' }}</span>
                    </p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a href="{{ route('admin.quizzes.edit', $courseQuiz) }}"
                        class="px-3 py-1.5 text-sm font-medium text-primary-700 bg-primary-50 hover:bg-primary-100 rounded-lg">Edit quiz</a>
                    <a href="{{ route('admin.grading.index', ['quiz' => $courseQuiz->id]) }}"
                        class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg">Attempts</a>
                    <button wire:click="deleteCourseQuiz({{ $courseQuiz->id }})"
                        wire:confirm="Delete this quiz and all of its questions and attempts?"
                        class="p-2 text-red-600 hover:bg-red-50 rounded-lg" title="Delete quiz">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                        </svg>
                    </button>
                </div>
            </div>
            @endforeach
        </div>
        @else
        <p class="mt-4 text-sm text-gray-400">No course-level quizzes yet.</p>
        @endif
    </div>

    <!-- Add/Edit Chapter Modal -->
    @if($showAddChapter)
    <div class="fixed inset-0 z-50 overflow-y-auto">
        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" wire:click="closeAddChapter"></div>

        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="relative bg-white rounded-lg shadow-xl w-full max-w-2xl mx-auto">
                <!-- Modal Header -->
                <div class="px-6 py-4 border-b border-gray-200">
                    <h3 class="text-xl font-bold text-gray-900">
                        {{ $editingChapterId ? 'Edit Chapter' : 'Add New Chapter' }}
                    </h3>
                </div>

                <form wire:submit.prevent="saveChapter">
                    <!-- Modal Body -->
                    <div class="px-6 py-4 space-y-4">
                        <!-- Chapter Title -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Chapter Title <span class="text-red-500">*</span>
                            </label>
                            <input type="text" wire:model="chapterTitle"
                                class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                                placeholder="e.g., Introduction to HTML">
                            @error('chapterTitle') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <!-- Chapter Description -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Description (Optional)</label>
                            <textarea wire:model="chapterDescription" rows="3"
                                class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                                placeholder="Brief description of this chapter"></textarea>
                            @error('chapterDescription') <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div
                        class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex flex-col-reverse sm:flex-row sm:justify-end gap-3">
                        <button type="button" wire:click="closeAddChapter"
                            class="w-full sm:w-auto px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-100 font-medium">
                            Cancel
                        </button>
                        <button type="submit"
                            class="w-full sm:w-auto px-6 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 font-medium">
                            {{ $editingChapterId ? 'Update' : 'Create' }} Chapter
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    <!-- Add/Edit Lesson Modal -->
    <!-- Add/Edit Lesson Modal -->
    @if($showAddLesson)
    <div class="fixed inset-0 z-50 overflow-y-auto" wire:key="lesson-modal">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="closeAddLesson"></div>

        <div class="flex items-center justify-center min-h-screen p-4">
            <!-- 🔧 Fixed: Added flex-col and max-height -->
            <div class="relative bg-white rounded-lg shadow-xl w-full max-w-4xl flex flex-col max-h-[90vh]">

                <!-- 🔧 Fixed: Modal Header - Sticky -->
                <div class="flex-shrink-0 px-6 py-4 border-b border-gray-200 bg-white rounded-t-lg">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xl font-bold text-gray-900">
                            {{ $editingLessonId ? 'Edit Lesson' : 'Add New Lesson' }}
                        </h3>
                        <button type="button" wire:click="closeAddLesson" class="text-gray-400 hover:text-gray-500">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- 🔧 Fixed: Modal Body - Scrollable -->
                <div class="flex-1 overflow-y-auto px-6 py-4">
                    <form wire:submit.prevent="saveLesson" id="lessonForm" class="space-y-4">
                        <!-- Lesson Title -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Lesson Title <span class="text-red-500">*</span>
                            </label>
                            <input type="text" wire:model.blur="lessonTitle"
                                class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500"
                                placeholder="e.g., What is HTML?">
                            @error('lessonTitle') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <!-- Content Type -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Content Type</label>
                            <select wire:model.live="lessonContentType"
                                class="block w-full px-4 py-3 border border-gray-300 rounded-lg">
                                @foreach(config('lms.lesson_types') as $typeValue => $typeLabel)
                                <option value="{{ $typeValue }}">{{ $typeLabel }}</option>
                                @endforeach
                            </select>
                            @if($lessonContentType === 'quiz')
                            <p class="mt-1 text-xs text-gray-500">Save the lesson, then use the quiz icon next to it to build the quiz.</p>
                            @endif
                            @if($lessonContentType === 'assignment')
                            <p class="mt-1 text-xs text-gray-500">After saving you'll set the instructions, due date, marks and what students hand in.</p>
                            @endif
                        </div>

                        <!-- 🎥 VIDEO SECTION -->
                        @if($lessonContentType === 'video')
                        <!-- Video URL Input -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Video URL
                                (YouTube/Vimeo)</label>
                            <input type="url" wire:model.live.debounce.500ms="lessonVideoUrl"
                                placeholder="https://youtube.com/watch?v=..."
                                class="block w-full px-4 py-3 border border-gray-300 rounded-lg">
                            <p class="mt-1 text-xs text-gray-500">YouTube, Vimeo, or direct video URL</p>
                        </div>

                        <!-- 🔧 VIDEO PREVIEW -->
                        @if($lessonVideoUrl)
                        <div class="bg-gray-50 rounded-lg p-4">
                            <p class="text-sm font-medium text-gray-700 mb-3">Video Preview:</p>

                            @php
                            $embedUrl = null;

                            // YouTube
                            if (str_contains($lessonVideoUrl, 'youtube.com') || str_contains($lessonVideoUrl,
                            'youtu.be')) {
                            preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/',
                            $lessonVideoUrl, $match);
                            if (isset($match[1])) {
                            $embedUrl = 'https://www.youtube.com/embed/' . $match[1];
                            }
                            }
                            // Vimeo
                            elseif (str_contains($lessonVideoUrl, 'vimeo.com')) {
                            preg_match('/vimeo\.com\/(\d+)/', $lessonVideoUrl, $match);
                            if (isset($match[1])) {
                            $embedUrl = 'https://player.vimeo.com/video/' . $match[1];
                            }
                            }
                            @endphp

                            @if($embedUrl)
                            <div class="relative rounded-lg overflow-hidden" style="padding-bottom: 56.25%;">
                                <iframe loading="lazy" src="{{ $embedUrl }}" class="absolute inset-0 w-full h-full" frameborder="0"
                                    allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
                            </div>
                            @else
                            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3">
                                <p class="text-sm text-yellow-800">
                                    ⚠️ Cannot preview this URL. Make sure it's a valid YouTube or Vimeo link.
                                </p>
                                <a href="{{ $lessonVideoUrl }}" target="_blank"
                                    class="text-sm text-primary-600 hover:underline mt-1 inline-block">
                                    {{ Str::limit($lessonVideoUrl, 50) }}
                                </a>
                            </div>
                            @endif
                        </div>
                        @endif

                        <!-- OR Separator -->
                        <div class="relative my-6">
                            <div class="absolute inset-0 flex items-center">
                                <div class="w-full border-t border-gray-300"></div>
                            </div>
                            <div class="relative flex justify-center text-sm">
                                <span class="px-2 bg-white text-gray-500 font-medium">OR Upload Video File</span>
                            </div>
                        </div>

                        <!-- Video File Upload -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Upload Video File</label>

                            @if($existingVideoFile && !$lessonVideoFile)
                            <div class="mb-3 p-3 bg-blue-50 border border-blue-200 rounded-lg">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <svg class="w-5 h-5 text-blue-600 mr-2" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z">
                                            </path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <span class="text-sm text-blue-800">Current video file</span>
                                    </div>
                                    <button type="button" wire:click="removeExistingVideo"
                                        class="text-red-600 hover:text-red-800">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            @endif

                            <input type="file" wire:model="lessonVideoFile" accept="video/*"
                                class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                            <p class="mt-1 text-xs text-gray-500">MP4, MOV, AVI, MKV, WebM (Max: {{ round(config('lms.uploads.max_kb.video') / 1024) }}MB)</p>

                            @error('lessonVideoFile') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

                            <!-- Upload Progress -->
                            <div wire:loading wire:target="lessonVideoFile"
                                class="mt-3 bg-primary-50 border border-primary-200 rounded-lg p-3">
                                <div class="flex items-center">
                                    <svg class="animate-spin h-5 w-5 text-primary-600 mr-3" fill="none"
                                        viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                            stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor"
                                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                        </path>
                                    </svg>
                                    <span class="text-primary-700 font-medium">Uploading video...</span>
                                </div>
                            </div>
                        </div>
                        @endif

                        <!-- 🔗 EXTERNAL LINK SECTION -->
                        @if($lessonContentType === 'link')
                        <div class="p-4 bg-amber-50 rounded-lg border border-amber-100 space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Link URL <span class="text-red-500">*</span></label>
                                <input type="url" wire:model.blur="lessonExternalUrl"
                                    placeholder="https://example.com/article"
                                    class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                                <p class="mt-1 text-xs text-gray-500">Opens in a new tab for students (articles, docs, tools, Google Drive files…).</p>
                                @error('lessonExternalUrl') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Instructions (optional)</label>
                                <textarea wire:model.blur="lessonContent" rows="3"
                                    placeholder="What should students do with this link?"
                                    class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500"></textarea>
                            </div>
                        </div>
                        @endif

                        <!-- 📝 TEXT SECTION -->
                        @if($lessonContentType === 'text')
                        <div class="p-4 bg-green-50 rounded-lg border border-green-100">
                            <div class="flex items-center text-green-700 mb-3">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                    </path>
                                </svg>
                                <span class="font-medium">Text Content</span>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Lesson Content</label>
                                <div wire:ignore>
                                    <textarea id="tinymce-editor-{{ $selectedChapterId ?? 'default' }}"
                                        class="w-full border border-gray-300 rounded-lg">{{ $lessonContent }}</textarea>
                                </div>
                                @error('lessonContent') <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <!-- Additional Images -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Additional Images
                                (Optional)</label>

                            <!-- Existing Images -->
                            @if(!empty($existingImages))
                            <div class="grid grid-cols-3 gap-3 mb-3">
                                @foreach($existingImages as $index => $image)
                                <div class="relative">
                                    <img loading="lazy" decoding="async" src="{{ Storage::url($image) }}"
                                        class="w-full h-24 object-cover rounded-lg border-2 border-gray-200">
                                    <button type="button" wire:click="removeExistingImage({{ $index }})"
                                        class="absolute -top-2 -right-2 p-1 bg-red-500 text-white rounded-full hover:bg-red-600">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                    </button>
                                </div>
                                @endforeach
                            </div>
                            @endif

                            <!-- New Images Preview -->
                            @if(!empty($lessonImages))
                            <div class="grid grid-cols-3 gap-3 mb-3">
                                @foreach($lessonImages as $index => $image)
                                <div class="relative">
                                    <img loading="lazy" decoding="async" src="{{ $image->temporaryUrl() }}"
                                        class="w-full h-24 object-cover rounded-lg border-2 border-primary-500">
                                    <div
                                        class="absolute top-1 left-1 px-2 py-0.5 bg-primary-600 text-white text-xs rounded">
                                        New</div>
                                    <button type="button" wire:click="removeImage({{ $index }})"
                                        class="absolute -top-2 -right-2 p-1 bg-red-500 text-white rounded-full hover:bg-red-600">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                    </button>
                                </div>
                                @endforeach
                            </div>
                            @endif

                            <input type="file" wire:model="lessonImages" multiple accept="image/*"
                                class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                            <p class="mt-1 text-xs text-gray-500">JPG, PNG, GIF, WebP (Max: {{ round(config('lms.uploads.max_kb.image') / 1024) }}MB each). New images are added to the existing ones; large images are resized automatically.</p>

                            @error('lessonImages.*') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

                            <div wire:loading wire:target="lessonImages" class="mt-3 text-sm text-primary-600">Uploading
                                images...</div>
                        </div>
                        @endif

                        <!-- 📄 PDF SECTION -->
                        @if($lessonContentType === 'pdf')
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">PDF Document</label>

                            @if($existingPdfFile && !$lessonPdfFile)
                            <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded-lg">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <svg class="w-5 h-5 text-red-600 mr-2" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                                            </path>
                                        </svg>
                                        <span class="text-sm text-red-800">Current PDF file</span>
                                    </div>
                                    <button type="button" wire:click="removeExistingPdf"
                                        class="text-red-600 hover:text-red-800">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            @endif

                            <input type="file" wire:model="lessonPdfFile" accept=".pdf"
                                class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                            <p class="mt-1 text-xs text-gray-500">PDF only (Max: {{ round(config('lms.uploads.max_kb.pdf') / 1024) }}MB)</p>

                            @error('lessonPdfFile') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

                            <div wire:loading wire:target="lessonPdfFile" class="mt-3 text-sm text-primary-600">
                                Uploading PDF...</div>
                        </div>
                        @endif

                        <!-- Duration -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Duration (minutes)</label>
                            <input type="number" wire:model.blur="lessonDuration" min="1" placeholder="e.g., 15"
                                class="block w-full px-4 py-3 border border-gray-300 rounded-lg">
                        </div>

                        <!-- Free Preview -->
                        <div class="flex items-center">
                            <input type="checkbox" id="lessonIsFree" wire:model="lessonIsFree"
                                class="w-4 h-4 text-primary-600 border-gray-300 rounded focus:ring-primary-500">
                            <label for="lessonIsFree" class="ml-2 text-sm text-gray-700">
                                Make this a free preview lesson
                            </label>
                        </div>
                    </form>
                </div>

                <!-- 🔧 Fixed: Modal Footer - Sticky at Bottom -->
                <div class="flex-shrink-0 px-6 py-4 bg-gray-50 border-t border-gray-200 rounded-b-lg">
                    <div class="flex justify-end space-x-3">
                        <button type="button" wire:click="closeAddLesson"
                            class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 font-medium hover:bg-gray-100 transition duration-150">
                            Cancel
                        </button>
                        <button type="submit" form="lessonForm" wire:loading.attr="disabled"
                            class="px-6 py-2.5 bg-primary-600 text-white rounded-lg font-medium hover:bg-primary-700 transition duration-150 disabled:opacity-50">
                            <span wire:loading.remove wire:target="saveLesson">
                                {{ $editingLessonId ? 'Update' : 'Create' }} Lesson
                            </span>
                            <span wire:loading wire:target="saveLesson">
                                Saving...
                            </span>
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </div>
    @endif

    <!-- Drag & Drop JavaScript -->
    @script

    <script>
        // Initialize sortable when page loads
    document.addEventListener('livewire:navigated', initializeSortable);
    document.addEventListener('DOMContentLoaded', initializeSortable);

    function initializeSortable() {
        // Chapter sorting
        const chaptersContainer = document.getElementById('chapters-list');

        if (chaptersContainer && typeof Sortable !== 'undefined' && !Sortable.get(chaptersContainer)) {
            new Sortable(chaptersContainer, {
                animation: 150,
                handle: '.cursor-move',
                ghostClass: 'opacity-50',
                onEnd: function (evt) {
                    const chapterIds = Array.from(evt.to.children).map(el => el.dataset.chapterId).filter(Boolean);
                    @this.call('updateChapterOrder', chapterIds);
                }
            });
        }

        // Lesson sorting within each chapter
        document.querySelectorAll('[id^="lessons-"]').forEach(container => {
            if (typeof Sortable !== 'undefined' && !Sortable.get(container)) {
                new Sortable(container, {
                    animation: 150,
                    handle: '.cursor-move',
                    ghostClass: 'opacity-50',
                    onEnd: function (evt) {
                        const chapterId = evt.to.id.replace('lessons-', '');
                        const lessonIds = Array.from(evt.to.children).map(el => el.dataset.lessonId).filter(Boolean);
                        @this.call('updateLessonOrder', chapterId, lessonIds);
                    }
                });
            }
        });
    }

    // Initialize TinyMCE (only once per editor element)
    function initTinyMCE() {
        if (typeof tinymce === 'undefined') {
            return; // CDN script not loaded yet
        }

        const editorId = 'tinymce-editor-' + ($wire.selectedChapterId || 'default');
        const editorElement = document.getElementById(editorId);
        if (!editorElement) {
            return;
        }

        // Already running on this exact textarea? Leave it alone, otherwise the
        // text the user is typing gets replaced by the older server value.
        const existing = tinymce.get(editorId);
        if (existing && existing.getElement() === editorElement && document.body.contains(existing.getContainer())) {
            return;
        }

        // Clean up editors whose textarea is gone (closed modal, other chapter).
        tinymce.get().forEach(function (ed) {
            if (ed.id === editorId || !document.body.contains(ed.getElement())) {
                ed.remove();
            }
        });

        tinymce.init({
            target: editorElement,
            height: 400,
            menubar: false,
            plugins: [
                'advlist', 'autolink', 'lists', 'link', 'image', 'charmap',
                'searchreplace', 'visualblocks', 'code', 'fullscreen',
                'insertdatetime', 'media', 'table', 'help', 'wordcount'
            ],
            toolbar: 'undo redo | blocks | bold italic underline | alignleft aligncenter alignright | bullist numlist | link image | removeformat code',
            content_style: 'body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 14px; padding: 10px; }',
            promotion: false,
            branding: false,
            setup: function (editor) {
                editor.on('init', function () {
                    editor.setContent($wire.lessonContent || '');
                });

                // Keep the value in the browser only (third argument false = no server
                // request). It is sent together with "Create/Update Lesson".
                const sync = function () {
                    $wire.set('lessonContent', editor.getContent(), false);
                };
                editor.on('input change keyup undo redo SetContent blur', sync);
            }
        }).catch(function (error) {
            console.error('TinyMCE initialization error:', error);
        });
    }

    // Open the editor when the lesson modal opens
    Livewire.on('lessonModalOpened', () => {
        setTimeout(initTinyMCE, 300);
    });

    // After a Livewire update (e.g. content type switched to "Text"), create the
    // editor if its textarea is new. Existing editors are not touched.
    Livewire.hook('morph.updated', () => {
        setTimeout(() => {
            if ($wire.lessonContentType === 'text' && $wire.showAddLesson) {
                initTinyMCE();
            }
        }, 200);
    });

    // Reinitialize sortable when Livewire updates
    Livewire.hook('morph.updated', ({ component }) => {
        setTimeout(initializeSortable, 100);
    });

    // Remove the editor when its textarea leaves the page (modal closed / type changed)
    Livewire.hook('morph.removing', ({ el }) => {
        if (typeof tinymce === 'undefined' || !el.querySelectorAll) {
            return;
        }
        const areas = el.id && el.id.startsWith('tinymce-editor-') ? [el] : el.querySelectorAll('[id^="tinymce-editor-"]');
        areas.forEach((area) => {
            const ed = tinymce.get(area.id);
            if (ed) {
                ed.remove();
            }
        });
    });
    </script>
    @endscript

    {{-- 🆕 TinyMCE Rich Text Editor CDN - Replace no-api-key with your actual key --}}
    @push('scripts')
    <script src="https://cdn.tiny.cloud/1/lverhoqqpxd0i5mcrc76ixyjx0ntdmvkdba84so7j78h0hu4/tinymce/6/tinymce.min.js"
        referrerpolicy="origin"></script>
    @endpush
</div>