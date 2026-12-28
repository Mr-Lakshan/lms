@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Courses')

@section('content')
<div class="space-y-6">
    <!-- Page Header -->
    <div class="flex justify-between items-center">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Courses</h2>
            <p class="mt-2 text-sm text-gray-600">Manage your organization's courses</p>
        </div>
        <div class="flex flex-wrap gap-2">
        @if(auth()->user()->hasPermission('live_classes.manage'))
        <a href="{{ route('admin.live-classes.index') }}" class="inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg hover:bg-gray-50">Live classes</a>
        @endif
        @if(auth()->user()->hasPermission('courses.create'))
        <a href="{{ route('admin.courses.create') }}"
            class="inline-flex items-center px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6">
                </path>
            </svg>
            Create Course
        </a>
        @endif
        </div>
    </div>

    <!-- 🧠 Learning: Livewire Component ko include karo -->
    <!-- This loads our CourseList component -->
    @livewire('course-list')
</div>
@endsection