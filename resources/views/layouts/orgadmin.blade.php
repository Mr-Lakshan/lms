<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin Dashboard') - {{ auth()->user()->organization->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.brand-styles')
</head>

@php
    $panelNavLinks = [
        ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'label' => 'Dashboard'],
        ['route' => 'admin.analytics', 'match' => 'admin.analytics*', 'label' => 'Analytics'],
        ['route' => 'admin.users.index', 'match' => ['admin.users.*', 'admin.roles.*', 'admin.privacy.*'], 'label' => 'Users'],
        ['route' => 'admin.courses.index', 'match' => ['admin.courses.*', 'admin.lessons.*', 'admin.quizzes.*'], 'label' => 'Courses'],
        ['route' => 'admin.grading.index', 'match' => ['admin.grading.*', 'admin.assignments.*'], 'label' => 'Grading', 'badge' => auth()->user()->pendingGradingCount()],
        ['route' => 'admin.announcements.index', 'match' => ['admin.announcements.*', 'announcements.inbox'], 'label' => 'Announcements'],
        ['route' => 'messages.index', 'match' => 'messages.*', 'label' => 'Messages', 'badge' => auth()->user()->unreadConversationsCount()],
        ['route' => 'admin.payments.index', 'match' => 'admin.payments.*', 'label' => 'Payments'],
        ['route' => 'admin.media.index', 'match' => 'admin.media.*', 'label' => 'Media'],
        ['route' => 'admin.settings.index', 'match' => ['admin.settings.*', 'admin.gamification.*', 'admin.ai.*', 'admin.security.*', 'admin.activity.*'], 'label' => 'Settings', 'badge' => \App\Models\RewardRedemption::where('organization_id', auth()->user()->organization_id)->where('status', 'pending')->count()],
    ];
@endphp
<body class="bg-cream-100">
    <div class="min-h-screen">
        <!-- Navigation -->
        <nav class="bg-white border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between h-16">
                    <div class="flex">
                        <!-- Logo -->
                        <div class="flex-shrink-0 flex items-center">
                            <a href="{{ route('admin.dashboard') }}" class="flex items-center text-xl font-bold text-primary-600">
                                @if(auth()->user()->organization?->logo_url)
                                    <img src="{{ auth()->user()->organization->logo_url }}" alt="" class="h-8 w-8 rounded object-contain mr-2 inline-block align-middle">
                                @endif
                                
                                {{ auth()->user()->organization->name }}
                            </a>
                        </div>

                        <!-- Navigation Links -->
                        <div class="hidden space-x-5 sm:-my-px sm:ml-8 xl:flex">
                            @include('partials.panel-nav', ['links' => $panelNavLinks, 'variant' => 'desktop'])
                        </div>
                    </div>

                    <!-- Right Side -->
                    <div class="flex items-center ml-4 sm:ml-6 shrink-0">
                        @include('partials.notification-bell')
                        <!-- Organization Info -->
                        <div class="mr-4 text-right hidden sm:block xl:hidden">
                            <div class="text-sm font-medium text-gray-900 whitespace-nowrap">{{ auth()->user()->name }}</div>
                            <div class="text-xs text-gray-500">{{ ucfirst(str_replace('_', ' ', auth()->user()->role))
                                }}</div>
                        </div>

                        <!-- Profile Dropdown -->
                        <div class="relative" x-data="{ open: false }">
                            <button @click="open = !open"
                                class="flex items-center space-x-2 text-sm focus:outline-none">
                                <div class="h-8 w-8 rounded-full bg-primary-500 flex items-center justify-center">
                                    <span class="text-white font-semibold text-xs">{{ substr(auth()->user()->name,
                                        0, 2) }}</span>
                                </div>
                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>

                            <!-- Dropdown Menu -->
                            <div x-show="open" @click.away="open = false"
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

        <!-- Page Content -->
        <main class="py-6 sm:py-10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <!-- Success Message -->
                @if(session('success'))
                <div class="mb-4 bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded-lg relative"
                    role="alert">
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                clip-rule="evenodd"></path>
                        </svg>
                        <span class="block sm:inline">{{ session('success') }}</span>
                    </div>
                </div>
                @endif

                @if(session('error'))
                <div class="mb-4 bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded-lg" role="alert">
                    {{ session('error') }}
                </div>
                @endif

                <!-- Error Messages -->
                @if($errors->any())
                <div class="mb-4 bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded-lg relative"
                    role="alert">
                    <div class="flex items-start">
                        <svg class="w-5 h-5 mr-2 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"
                                clip-rule="evenodd"></path>
                        </svg>
                        <ul class="list-disc list-inside">
                            @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                @endif

                @yield('content')
            </div>
        </main>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>


    {{-- Alpine comes from resources/js/app.js (or from Livewire on Livewire pages). Loading it again from a CDN breaks wire:model. --}}
    @stack('scripts')
    @include('partials.cookie-notice')
</body>

</html>