<div>
    @include('partials.livewire-flash')

    <!-- Filters Section -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <!-- Search -->
            <div>
                <label for="search" class="block text-sm font-medium text-gray-700 mb-2">Search Courses</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <svg class="h-5 w-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                    </div>
                    <input type="text" id="search" wire:model.live.debounce.300ms="search"
                        placeholder="Search by title..."
                        class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150">
                </div>
            </div>

            <!-- Status Filter -->
            <div>
                <label for="status" class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select id="status" wire:model.live="status"
                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150">
                    <option value="">All Status</option>
                    <option value="draft">Draft</option>
                    <option value="published">Published</option>
                    <option value="archived">Archived</option>
                </select>
            </div>

            <!-- Level Filter -->
            <div>
                <label for="level" class="block text-sm font-medium text-gray-700 mb-2">Level</label>
                <select id="level" wire:model.live="level"
                    class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150">
                    <option value="">All Levels</option>
                    <option value="beginner">Beginner</option>
                    <option value="intermediate">Intermediate</option>
                    <option value="advanced">Advanced</option>
                </select>
            </div>
        </div>

        <!-- Active Filters Info -->
        @if($search || $status || $level)
        <div class="mt-4 flex items-center justify-between">
            <div class="flex items-center space-x-2 text-sm text-gray-600">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z">
                    </path>
                </svg>
                <span>Active filters applied</span>
            </div>
            <button wire:click="$set('search', ''); $set('status', ''); $set('level', '')"
                class="text-sm text-primary-600 hover:text-primary-800 font-medium">
                Clear all filters
            </button>
        </div>
        @endif
    </div>

    <!-- Loading Indicator -->
    <div wire:loading class="mb-4">
        <div class="bg-primary-50 border border-primary-200 rounded-lg p-4 flex items-center">
            <svg class="animate-spin h-5 w-5 text-primary-600 mr-3" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor"
                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                </path>
            </svg>
            <span class="text-primary-700 font-medium">Loading courses...</span>
        </div>
    </div>

    <!-- Courses Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($courses as $course)
        <div
            class="bg-white rounded-lg shadow-md border border-gray-200 overflow-hidden hover:shadow-xl transition duration-300 group">
            <!-- Thumbnail -->
            <div class="relative overflow-hidden">
                @if($course->thumbnail)
                {{-- asset('storage/' . $album->cover_image) --}}
                <img loading="lazy" decoding="async" src="{{ Storage::url($course->thumbnail) }}" alt="{{ $course->title }}"
                    class="w-full h-48 object-cover group-hover:scale-105 transition duration-300">
                @else
                <div
                    class="w-full h-48 bg-gradient-to-br from-primary-100 to-mahogany-100 flex items-center justify-center">
                    <svg class="w-16 h-16 text-primary-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                        </path>
                    </svg>
                </div>
                @endif

                <!-- Status Badge Overlay -->
                <div class="absolute top-3 right-3">
                    <span class="px-3 py-1 rounded-full text-xs font-semibold border backdrop-blur-sm
                            @if($course->status === 'published') bg-green-100/90 text-green-800 border-green-200
                            @elseif($course->status === 'draft') bg-yellow-100/90 text-yellow-800 border-yellow-200
                            @else bg-gray-100/90 text-gray-800 border-gray-200
                            @endif">
                        {{ ucfirst($course->status) }}
                    </span>
                </div>
            </div>

            <!-- Content -->
            <div class="p-6">
                <!-- Title & Description -->
                <div class="mb-4">
                    <h3
                        class="text-lg font-bold text-gray-900 mb-2 line-clamp-1 group-hover:text-primary-600 transition">
                        {{ $course->title }}
                    </h3>
                    <p class="text-gray-600 text-sm line-clamp-2">
                        {{ $course->description ?? 'No description available' }}
                    </p>
                </div>

                <!-- Meta Info -->
                <div class="flex items-center justify-between mb-4 pb-4 border-b border-gray-100">
                    <!-- Level Badge -->
                    <div class="flex items-center space-x-2">
                        <svg class="w-4 h-4 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                        </svg>
                        <span class="text-sm font-medium text-primary-700">
                            {{ ucfirst($course->level) }}
                        </span>
                    </div>

                    <!-- Price (if applicable) -->
                    @if($course->price > 0)
                    <span class="text-sm font-semibold text-gray-900">
                        {{ config('lms.currency_symbol', '$') }}{{ number_format($course->price, 2) }}
                    </span>
                    @else
                    <span class="text-sm font-semibold text-green-600">Free</span>
                    @endif
                </div>

                <!-- Teacher Info -->
                <div class="flex items-center text-sm text-gray-500 mb-4">
                    <div
                        class="flex-shrink-0 w-8 h-8 bg-gradient-to-br from-primary-400 to-primary-600 rounded-full flex items-center justify-center mr-2">
                        <span class="text-white text-xs font-semibold">
                            {{ strtoupper(substr($course->teacher->name ?? '?', 0, 2)) }}
                        </span>
                    </div>
                    <span class="font-medium text-gray-700">{{ $course->teacher->name ?? 'Unassigned' }}</span>
                </div>

                <!-- Course Stats -->
                <div class="flex items-center justify-between text-xs text-gray-500 mb-4">
                    <div class="flex items-center">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                            </path>
                        </svg>
                        <span>{{ $course->chapters_count }} {{ Str::plural('Chapter', $course->chapters_count) }}</span>
                    </div>
                    <div class="flex items-center">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z">
                            </path>
                        </svg>
                        <span>{{ $course->enrollments_count }} {{ Str::plural('Student', $course->enrollments_count) }}</span>
                    </div>
                </div>

                <!-- Actions -->


                <div class="flex gap-2">

                    <a href="{{ route('admin.courses.content', $course->id) }}"
                        class="flex-1 text-center px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition duration-150 font-medium text-sm shadow-sm">
                        <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                            </path>
                        </svg>
                        Content
                    </a>
                    <a href="{{ route('admin.courses.edit', $course->id) }}"
                        class="flex-1 text-center px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition duration-150 font-medium text-sm shadow-sm">
                        <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                            </path>
                        </svg>
                        Edit
                    </a>
                    @if(auth()->user()->hasPermission('courses.delete'))
                    <button wire:click="confirmDelete({{ $course->id }})"
                        class="px-4 py-2 border border-red-300 text-red-600 rounded-lg hover:bg-red-50 transition duration-150 font-medium text-sm">
                        <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                            </path>
                        </svg>
                    </button>
                    @endif
                </div>
                <!-- Secondary actions -->
                <div class="mt-3 flex items-center justify-center gap-4 text-xs font-medium text-gray-500">
                    <a href="{{ route('admin.courses.students', $course->id) }}" class="inline-flex items-center hover:text-primary-600">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Students
                    </a>
                    @if(auth()->user()->hasPermission('courses.create'))
                    <button type="button" wire:click="duplicateCourse({{ $course->id }})"
                        wire:confirm="Duplicate this course with all its chapters, lessons and quizzes?"
                        wire:loading.attr="disabled" wire:target="duplicateCourse({{ $course->id }})"
                        title="Duplicate course"
                        class="inline-flex items-center hover:text-primary-600 disabled:opacity-50">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                        Duplicate
                    </button>
                    @endif
                </div>
            </div>
        </div>
        @empty
        <!-- Empty State -->
        <div class="col-span-3">
            <div class="bg-white rounded-lg border-2 border-dashed border-gray-300 p-12 text-center">
                <svg class="mx-auto h-16 w-16 text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                    </path>
                </svg>
                <h3 class="text-lg font-medium text-gray-900 mb-2">
                    @if($search || $status || $level)
                    No courses found matching your filters
                    @else
                    No courses yet
                    @endif
                </h3>
                <p class="text-gray-500 mb-6">
                    @if($search || $status || $level)
                    Try adjusting your search or filters to find what you're looking for.
                    @else
                    Get started by creating your first course to share knowledge with your students.
                    @endif
                </p>
                @if($search || $status || $level)
                <button wire:click="$set('search', ''); $set('status', ''); $set('level', '')"
                    class="inline-flex items-center px-6 py-3 border border-gray-300 rounded-lg hover:bg-gray-50 font-medium text-gray-700">
                    Clear Filters
                </button>
                @else
                @if(auth()->user()->hasPermission('courses.create'))
                <a href="{{ route('admin.courses.create') }}"
                    class="inline-flex items-center px-6 py-3 bg-primary-600 text-white rounded-lg hover:bg-primary-700 font-medium shadow-sm">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                    </svg>
                    Create Your First Course
                </a>
                @endif
                @endif
            </div>
        </div>
        @endforelse
    </div>

    <!-- Pagination -->
    @if($courses->hasPages())
    <div class="mt-8">
        {{ $courses->links() }}
    </div>
    @endif

    <!-- Delete Confirmation Modal -->
    @if($confirmingDeletion)
    <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="cancelDelete"></div>

        <!-- Modal Container -->
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="relative bg-white rounded-lg shadow-xl max-w-lg w-full p-6 transform transition-all">
                <!-- Icon -->
                <div class="mx-auto flex items-center justify-center h-12 w-12 rounded-full bg-red-100 mb-4">
                    <svg class="h-6 w-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                        </path>
                    </svg>
                </div>

                <!-- Content -->
                <div class="text-center">
                    <h3 class="text-lg font-semibold text-gray-900 mb-2">Delete Course</h3>
                    <p class="text-sm text-gray-500 mb-6">
                        Are you sure you want to delete this course? This action cannot be undone. All chapters,
                        lessons, and student progress will be permanently deleted.
                    </p>
                </div>

                <!-- Actions -->
                <div class="flex gap-3">
                    <button wire:click="cancelDelete" type="button"
                        class="flex-1 px-4 py-2 bg-white border border-gray-300 rounded-lg text-gray-700 font-medium hover:bg-gray-50 transition duration-150">
                        Cancel
                    </button>
                    <button wire:click="deleteCourse" type="button"
                        class="flex-1 px-4 py-2 bg-red-600 border border-transparent rounded-lg text-white font-medium hover:bg-red-700 transition duration-150">
                        <span wire:loading.remove wire:target="deleteCourse">Delete</span>
                        <span wire:loading wire:target="deleteCourse">Deleting...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>