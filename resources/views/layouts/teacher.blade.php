<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Teacher Dashboard') - {{ auth()->user()->organization->name ?? config('app.name', 'LMS') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.brand-styles')
</head>

@php
    // Phase 14.1: items depend on the teacher's staff role permissions.
    $can = fn (string $permission) => auth()->user()->hasPermission($permission);
    $panelNavLinks = array_values(array_filter([
        ['route' => 'teacher.dashboard', 'match' => 'teacher.dashboard', 'label' => 'Dashboard'],
        ['route' => 'admin.courses.index', 'match' => 'admin.courses.*', 'label' => $can('courses.manage_all') ? 'Courses' : 'My Courses'],
        $can('grading') ? ['route' => 'admin.grading.index', 'match' => ['admin.grading.*', 'admin.assignments.*'], 'label' => 'Grading', 'badge' => auth()->user()->pendingGradingCount()] : null,
        $can('reports.view') ? ['route' => 'admin.reports.index', 'match' => 'admin.reports.*', 'label' => 'Reports'] : null,
        $can('announcements.send')
            ? ['route' => 'admin.announcements.index', 'match' => ['admin.announcements.*', 'announcements.inbox'], 'label' => 'Announcements']
            : ['route' => 'announcements.inbox', 'match' => 'announcements.inbox', 'label' => 'Announcements'],
        $can('live_classes.manage') ? ['route' => 'admin.live-classes.index', 'match' => 'admin.live-classes.*', 'label' => 'Live Classes'] : null,
        ['route' => 'forum.overview', 'match' => 'forum.*', 'label' => 'Discussions'],
        ['route' => 'messages.index', 'match' => 'messages.*', 'label' => 'Messages', 'badge' => auth()->user()->unreadConversationsCount()],
    ]));
@endphp
<body class="bg-cream-100">
    <div class="min-h-screen">
        <!-- Navigation -->
        <nav class="bg-white border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between h-16">
                    <div class="flex">
                        <div class="flex-shrink-0 flex items-center">
                            <a href="{{ route('teacher.dashboard') }}" class="flex items-center text-xl font-bold text-primary-600">
                                @if(auth()->user()->organization?->logo_url)
                                    <img src="{{ auth()->user()->organization->logo_url }}" alt="" class="h-8 w-8 rounded object-contain mr-2 inline-block align-middle">
                                @endif
                                
                                {{ auth()->user()->organization->name ?? config('app.name', 'LMS') }}
                            </a>
                        </div>

                        <div class="hidden space-x-7 sm:-my-px sm:ml-10 xl:flex">
                            @include('partials.panel-nav', ['links' => $panelNavLinks, 'variant' => 'desktop'])
                        </div>
                    </div>

                    <div class="flex items-center ml-4 sm:ml-6 shrink-0">
                        @include('partials.notification-bell')
                        <div class="mr-4 text-right hidden sm:block xl:hidden">
                            <div class="text-sm font-medium text-gray-900 whitespace-nowrap">{{ auth()->user()->name }}</div>
                            <div class="text-xs text-gray-500">{{ ucfirst(str_replace('_', ' ', auth()->user()->role)) }}</div>
                        </div>

                        <div class="relative" x-data="{ open: false }">
                            <button @click="open = !open" class="flex items-center space-x-2 text-sm focus:outline-none">
                                <div class="h-8 w-8 rounded-full bg-primary-500 flex items-center justify-center">
                                    <span class="text-white font-semibold text-xs">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span>
                                </div>
                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>

                            <div x-show="open" @click.away="open = false" x-cloak
                                class="absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg py-1 z-50">
                                <div class="hidden xl:block px-4 py-2 border-b border-gray-100">
                                    <p class="text-sm font-medium text-gray-900 truncate">{{ auth()->user()->name }}</p>
                                    <p class="text-xs text-gray-500 truncate">{{ auth()->user()->email }}</p>
                                </div>
                                <a href="{{ route('profile.edit') }}"
                                    class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('Profile') }}</a>
                                <a href="{{ route('notifications.preferences') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('Notification settings') }}</a>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit"
                                        class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">
                                        {{ __('Log Out') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @include('partials.panel-nav', ['links' => $panelNavLinks, 'variant' => 'mobile', 'wide' => true])
        </nav>

        <main class="py-6 sm:py-10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                @if(session('success'))
                <div class="mb-4 bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded-lg" role="alert">
                    {{ session('success') }}
                </div>
                @endif

                @if(session('error'))
                <div class="mb-4 bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded-lg" role="alert">
                    {{ session('error') }}
                </div>
                @endif

                @yield('content')
            </div>
        </main>
    </div>

    {{-- Alpine comes from resources/js/app.js (or from Livewire on Livewire pages). Loading it again from a CDN breaks wire:model. --}}
    <style>[x-cloak]{display:none !important;}</style>
    @stack('scripts')
    @include('partials.cookie-notice')
</body>

</html>
