<x-guest-layout>
    <div x-data="{ recovery: @js($errors->has('recovery_code')) }">
        <h1 class="text-lg font-semibold text-gray-900">{{ __('Two-factor sign-in') }}</h1>

        <p class="mt-1 text-sm text-gray-600" x-show="!recovery">{{ __('Enter the 6-digit code from your authenticator app, or a code we emailed you.') }}</p>
        <p class="mt-1 text-sm text-gray-600" x-show="recovery" x-cloak>{{ __('Enter one of the recovery codes you saved when you set up two-factor sign-in. Each code works once.') }}</p>

        <x-auth-session-status class="mt-4" :status="session('status')" />

        <form method="POST" action="{{ route('two-factor.challenge') }}" class="mt-4 space-y-4">
            @csrf
            <div x-show="!recovery">
                <x-input-label for="code" :value="__('Code')" />
                <x-text-input id="code" class="block mt-1 w-full tracking-[0.4em] text-lg" type="text" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" autofocus x-bind:disabled="recovery" />
                <x-input-error :messages="$errors->get('code')" class="mt-2" />
            </div>
            <div x-show="recovery" x-cloak>
                <x-input-label for="recovery_code" :value="__('Recovery code')" />
                <x-text-input id="recovery_code" class="block mt-1 w-full" type="text" name="recovery_code" autocomplete="off" x-bind:disabled="!recovery" />
                <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
            </div>

            <label class="flex items-center gap-2 text-sm text-gray-600">
                <input type="checkbox" name="trust_device" value="1" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                {{ __('Trust this device for :days days', ['days' => \App\Security\TwoFactor::DEVICE_DAYS]) }}
            </label>

            <x-primary-button class="w-full justify-center">{{ __('Verify and sign in') }}</x-primary-button>
        </form>

        <div class="mt-5 pt-4 border-t border-gray-100 space-y-2 text-sm">
            <form method="POST" action="{{ route('two-factor.email') }}" x-show="!recovery">
                @csrf
                <button type="submit" class="text-primary-700 hover:underline">{{ __('Email me a code at :email', ['email' => $maskedEmail]) }}</button>
            </form>
            @if($recoveryLeft > 0)
                <button type="button" class="text-primary-700 hover:underline" x-on:click="recovery = !recovery; $nextTick(() => document.getElementById(recovery ? 'recovery_code' : 'code').focus())"
                        x-text="recovery ? @js(__('Use a code instead')) : @js(__('Lost your phone? Use a recovery code'))"></button>
            @endif
            <p><a href="{{ route('login') }}" class="text-gray-500 hover:underline">{{ __('Cancel and go back') }}</a></p>
        </div>
    </div>
</x-guest-layout>
