<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Quiz') - {{ config('app.name', 'LMS') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.brand-styles')
    <style>[x-cloak]{display:none !important;}</style>
</head>

<body class="font-sans antialiased bg-cream-100 min-h-screen">
    <!-- Top bar -->
    <header class="bg-white border-b border-gray-200">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center">
                <span class="text-lg font-bold text-primary-600">
                    {{ auth()->user()->organization->name ?? config('app.name', 'LMS') }}
                </span>
            </div>
            <div class="text-right">
                <div class="text-sm font-medium text-gray-900">{{ auth()->user()->name }}</div>
                <div class="text-xs text-gray-500">{{ ucfirst(str_replace('_', ' ', auth()->user()->role)) }}</div>
            </div>
        </div>
    </header>

    <main class="py-10">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            {{ $slot }}
        </div>
    </main>
</body>

</html>
