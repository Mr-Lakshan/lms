<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Student Dashboard') - {{ auth()->user()->organization->name ?? config('app.name', 'LMS') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.brand-styles')
</head>

<body class="bg-cream-100">
    @php
        $navUser = auth()->user();
        $navLinks = [
            ['route' => 'student.dashboard', 'match' => 'student.dashboard', 'label' => 'Dashboard'],
            ['route' => 'student.courses.index', 'match' => 'student.courses.index', 'label' => 'Courses'],
            ['route' => 'student.courses.mine', 'match' => 'student.courses.mine', 'label' => 'My Learning'],
            ['route' => 'student.assignments.index', 'match' => 'student.assignments.*', 'label' => 'Assignments', 'badge' => $navUser->assignmentsToDoCount()],
            ['route' => 'student.reports.index', 'match' => ['student.reports.*', 'quizzes.history'], 'label' => 'My Progress'],
            ['route' => 'student.certificates.index', 'match' => 'student.certificates.*', 'label' => 'Certificates'],
            ['route' => 'student.live-classes.index', 'match' => 'student.live-classes.*', 'label' => 'Live Classes'],
            ['route' => 'forum.overview', 'match' => 'forum.*', 'label' => 'Discussions'],
            ['route' => 'messages.index', 'match' => 'messages.*', 'label' => 'Messages', 'badge' => $navUser->unreadConversationsCount()],
        ];
    @endphp
    <div class="min-h-screen">
        <!-- Navigation -->
        <nav class="bg-white border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between h-16">
                    <div class="flex min-w-0">
                        <div class="flex-shrink-0 flex items-center">
                            <a href="{{ route('student.dashboard') }}" class="flex items-center text-xl font-bold text-primary-600">
                                @if($navUser->organization?->logo_url)
                                    <img src="{{ $navUser->organization->logo_url }}" alt="" class="h-8 w-8 rounded object-contain mr-2 inline-block align-middle">
                                @endif
                                <span class="truncate">{{ $navUser->organization->name ?? config('app.name', 'LMS') }}</span>
                            </a>
                        </div>

                        <div class="hidden space-x-5 sm:-my-px sm:ml-8 xl:flex">
                            @include('partials.panel-nav', ['links' => $navLinks, 'variant' => 'desktop'])
                        </div>
                    </div>

                    <div class="flex items-center ml-6 shrink-0">
                        @include('partials.notification-bell')
                        <div class="mr-3 text-right hidden sm:block xl:hidden">
                            <div class="text-sm font-medium text-gray-900 whitespace-nowrap">{{ $navUser->name }}</div>
                            <div class="text-xs text-gray-500">Student</div>
                        </div>

                        <div class="relative" x-data="{ open: false }">
                            <button @click="open = !open" class="flex items-center space-x-2 text-sm focus:outline-none" aria-label="Account menu">
                                @if($navUser->avatar_url)
                                    <img src="{{ $navUser->avatar_url }}" alt="" class="h-9 w-9 rounded-full object-cover border border-gray-200">
                                @else
                                    <div class="h-9 w-9 rounded-full bg-primary-500 flex items-center justify-center">
                                        <span class="text-white font-semibold text-xs">{{ $navUser->initials }}</span>
                                    </div>
                                @endif
                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>

                            <div x-show="open" @click.away="open = false" x-cloak
                                class="absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg py-1 z-50">
                                <div class="hidden xl:block px-4 py-2 border-b border-gray-100">
                                    <p class="text-sm font-medium text-gray-900 truncate">{{ $navUser->name }}</p>
                                    <p class="text-xs text-gray-500 truncate">{{ auth()->user()->email }}</p>
                                </div>
                                <a href="{{ route('student.profile') }}"
                                    class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('My Profile') }}</a>
                                @if(auth()->user()->organization?->gamificationEnabled())
                                <a href="{{ route('student.achievements') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('Achievements') }}</a>
                                <a href="{{ route('student.rewards') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('Rewards') }}</a>
                                @endif
                                @if(auth()->user()->organization?->payment_gateway || auth()->user()->payments()->exists())
                                <a href="{{ route('student.plans') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('Plans') }}</a>
                                <a href="{{ route('student.billing') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('Payments & invoices') }}</a>
                                @endif
                                <a href="{{ route('notifications.preferences') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('Notification settings') }}</a>
                                <a href="{{ route('student.certificates.index') }}"
                                    class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream-100 hover:text-primary-600 transition duration-150">{{ __('Certificates') }}</a>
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

            <!-- Mobile navigation -->
            @include('partials.panel-nav', ['links' => $navLinks, 'variant' => 'mobile', 'wide' => true])
        </nav>

        <main class="@yield('main_class', 'py-10')">
            <div class="@yield('container_class', 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8')">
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

    @if(auth()->check() && empty($aiChatHidden) && app(\App\Ai\AiService::class)->enabled(auth()->user()->organization, 'chatbot'))
        @include('partials.ai-chat', ['chatCourse' => ($aiChatCourse ?? null) instanceof \App\Models\Course ? $aiChatCourse : null, 'chatLesson' => ($aiChatLesson ?? null) instanceof \App\Models\Lesson ? $aiChatLesson : null])
    @endif

    {{-- Alpine comes from resources/js/app.js (or from Livewire on Livewire pages). Loading it again from a CDN breaks wire:model. --}}
    <style>[x-cloak]{display:none !important;}</style>
    @stack('scripts')
    @include('partials.cookie-notice')
</body>

</html>
