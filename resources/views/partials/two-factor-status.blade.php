{{-- Profile pages: two-factor sign-in status with a link to set it up / manage it. --}}
@php
    $tf = app(\App\Security\TwoFactor::class);
    $tfOn = $tf->enabled(auth()->user());
@endphp
<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">{{ __('Two-factor sign-in') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('Protect your account with a code from your phone in addition to your password.') }}</p>
    </header>
    <div class="mt-4 flex flex-wrap items-center gap-3">
        <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $tfOn ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' }}">{{ $tfOn ? __('On') : __('Off') }}</span>
        <a href="{{ route('two-factor.show') }}" class="text-sm font-medium text-primary-700 hover:underline">{{ $tfOn ? __('Manage') : __('Set up') }}</a>
        @if(! $tfOn && $tf->requiredFor(auth()->user()))<span class="text-sm text-amber-700">{{ __('Required by your organization') }}</span>@endif
    </div>
</section>

<section class="mt-8">
    <header>
        <h2 class="text-lg font-medium text-gray-900">{{ __('Your data & privacy') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('Download a copy of your data or ask for your account to be deleted.') }}</p>
    </header>
    <a href="{{ route('privacy.show') }}" class="mt-3 inline-block text-sm font-medium text-primary-700 hover:underline">{{ __('Open privacy settings') }}</a>
</section>
