<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Super Admin Dashboard') - {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-cream-100">
    <div class="min-h-screen">
        <!-- Navigation -->
        <nav class="bg-white border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between h-16">
                    <div class="flex">
                        <!-- Logo -->
                        <div class="flex-shrink-0 flex items-center">
                            <a href="{{ route('superadmin.dashboard') }}" class="text-xl font-bold text-primary-600">
                                LMS System
                            </a>
                        </div>

                        <!-- Navigation Links -->
                        <div class="hidden space-x-8 sm:-my-px sm:ml-10 sm:flex">
                            <a href="{{ route('superadmin.dashboard') }}"
                                class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('superadmin.dashboard') ? 'border-primary-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-primary-600 hover:border-primary-300' }} text-sm font-medium transition duration-150">
                                Dashboard
                            </a>
                            <a href="{{ route('superadmin.organizations.index') }}"
                                class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('superadmin.organizations.*') ? 'border-primary-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-primary-600 hover:border-primary-300' }} text-sm font-medium transition duration-150">
                                Organizations
                            </a>
                            <a href="{{ route('superadmin.settings.index') }}"
                                class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('superadmin.settings.*') ? 'border-primary-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-primary-600 hover:border-primary-300' }} text-sm font-medium transition duration-150">
                                System Settings
                            </a>
                            <a href="{{ route('superadmin.activity.index') }}"
                                class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('superadmin.activity.*') ? 'border-primary-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-primary-600 hover:border-primary-300' }} text-sm font-medium transition duration-150">
                                Activity Log
                            </a>
                            <a href="{{ route('superadmin.backups.index') }}"
                                class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('superadmin.backups.*') ? 'border-primary-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-primary-600 hover:border-primary-300' }} text-sm font-medium transition duration-150">
                                Backups
                            </a>
                        </div>
                    </div>

                    <!-- Settings Dropdown -->
                    <div class="hidden sm:flex sm:items-center sm:ml-6">
                        <div class="ml-3 relative">
                            <div class="flex items-center space-x-4">
                                <a href="{{ route('profile.edit') }}" class="text-sm font-medium text-gray-700 hover:text-primary-600" title="{{ __('Profile & security') }}">{{ auth()->user()->name }}</a>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="text-sm text-gray-500 hover:text-primary-600 transition duration-150">
                                        {{ __('Log Out') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Page Content -->
        <main class="py-10">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <!-- Success Message -->
                @if(session('success'))
                <div class="mb-4 bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded-lg">
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                        </svg>
                        {{ session('success') }}
                    </div>
                </div>
                @endif

                @if(session('error'))
                <div class="mb-4 bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded-lg" role="alert">{{ session('error') }}</div>
                @endif

                <!-- Error Messages -->
                @if($errors->any())
                <div class="mb-4 bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded-lg">
                    <div class="flex items-start">
                        <svg class="w-5 h-5 mr-2 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                        </svg>
                        <ul>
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
    @include('partials.cookie-notice')
</body>

</html>