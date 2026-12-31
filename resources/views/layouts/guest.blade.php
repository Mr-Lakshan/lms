<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ ($domainOrganization ?? null)?->name ?? config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @if($domainOrganization ?? null)
            @include('partials.brand-styles', ['organization' => $domainOrganization])
        @endif
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-cream-200">
            <div>
                <a href="/" class="flex flex-col items-center gap-2">
                    @if(($domainOrganization ?? null)?->logo_url)
                        <img src="{{ $domainOrganization->logo_url }}" alt="{{ $domainOrganization->name }}" class="h-20 max-w-[240px] object-contain">
                    @else
                        <x-application-logo class="w-20 h-20 fill-current text-primary-600" />
                    @endif
                    @if($domainOrganization ?? null)
                        <span class="text-lg font-semibold text-gray-800">{{ $domainOrganization->name }}</span>
                    @endif
                </a>
            </div>

            <div class="w-full sm:max-w-md mt-6 px-6 py-4 bg-white shadow-md overflow-hidden sm:rounded-lg">
                {{ $slot }}
            </div>

            @if(config('lms.support_email'))
                <p class="mt-6 text-sm text-gray-600">{{ __('Need help?') }} <a href="mailto:{{ config('lms.support_email') }}" class="text-primary-700 hover:underline">{{ config('lms.support_email') }}</a></p>
            @endif
        </div>
        @include('partials.cookie-notice')
</body>
</html>