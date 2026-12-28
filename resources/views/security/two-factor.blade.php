<x-guest-layout>
    <div class="space-y-5">
        <div>
            <a href="{{ $backUrl }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ __('Back') }}</a>
            <h1 class="mt-2 text-xl font-semibold text-gray-900">{{ __('Two-factor sign-in') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('After your password, you also enter a code from an app on your phone. Even if someone learns your password, they can\'t sign in.') }}</p>
        </div>

        @foreach(['success' => 'bg-green-50 border-green-200 text-green-800', 'error' => 'bg-red-50 border-red-200 text-red-800'] as $key => $classes)
            @if(session($key))<div class="rounded-lg border px-3 py-2 text-sm {{ $classes }}" role="alert">{{ session($key) }}</div>@endif
        @endforeach

        @if($recoveryCodes)
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-4" x-data>
                <p class="font-semibold text-amber-900">{{ __('Save your recovery codes') }}</p>
                <p class="mt-1 text-sm text-amber-900">{{ __('If you lose your phone, each of these codes lets you sign in once. Keep them somewhere safe (a password manager or a printout). They won\'t be shown again.') }}</p>
                <pre id="recovery-codes" class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 rounded bg-white p-3 font-mono text-sm text-gray-900 border border-amber-200">@foreach($recoveryCodes as $code)<span>{{ $code }}</span>@endforeach</pre>
                <button type="button" class="mt-2 text-sm text-amber-900 underline" x-on:click="navigator.clipboard.writeText(@js(implode("\n", $recoveryCodes))); $el.textContent = @js(__('Copied'))">{{ __('Copy codes') }}</button>
            </div>
        @endif

        @if($enabled)
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-900">
                <p class="font-semibold">{{ __('On') }}</p>
                <p class="mt-1">{{ __('Turned on :date. :count recovery codes left.', ['date' => \App\Support\Regional::date($user->two_factor_confirmed_at), 'count' => $recoveryLeft]) }}</p>
            </div>

            <form method="POST" action="{{ route('two-factor.recovery-codes') }}" class="space-y-2">
                @csrf
                <p class="text-sm font-medium text-gray-900">{{ __('New recovery codes') }}</p>
                <div class="flex gap-2">
                    <x-text-input name="password" type="password" class="flex-1" placeholder="{{ __('Your password') }}" autocomplete="current-password" required />
                    <x-secondary-button type="submit">{{ __('Make new codes') }}</x-secondary-button>
                </div>
            </form>

            @if($required)
                <p class="text-sm text-gray-500">{{ __('Your organization requires two-factor sign-in, so it can\'t be turned off.') }}</p>
            @else
                <form method="POST" action="{{ route('two-factor.disable') }}" class="space-y-2">
                    @csrf @method('DELETE')
                    <p class="text-sm font-medium text-gray-900">{{ __('Turn off two-factor sign-in') }}</p>
                    <div class="flex gap-2">
                        <x-text-input name="password" type="password" class="flex-1" placeholder="{{ __('Your password') }}" autocomplete="current-password" required />
                        <x-danger-button type="submit">{{ __('Turn off') }}</x-danger-button>
                    </div>
                </form>
            @endif
            <x-input-error :messages="$errors->get('password')" />
        @else
            @if($required)
                <div class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('Your organization requires two-factor sign-in. Set it up to continue.') }}</div>
            @endif

            <ol class="space-y-5 text-sm text-gray-700">
                <li>
                    <p class="font-medium text-gray-900">1. {{ __('Install an authenticator app') }}</p>
                    <p class="mt-1">{{ __('For example Google Authenticator, Microsoft Authenticator or Authy (free, for Android and iPhone).') }}</p>
                </li>
                <li>
                    <p class="font-medium text-gray-900">2. {{ __('Scan this QR code with the app') }}</p>
                    <div class="mt-2 flex justify-center">
                        <div data-qr="{{ $qrUri }}" class="w-[200px] h-[200px] bg-gray-50 border border-gray-200 rounded flex items-center justify-center text-xs text-gray-400">{{ __('Loading…') }}</div>
                    </div>
                    <p class="mt-2">{{ __('Can\'t scan? Enter this setup key in the app:') }}</p>
                    <p class="mt-1 font-mono text-sm bg-gray-50 border border-gray-200 rounded px-2 py-1 break-all select-all">{{ trim(chunk_split($secret, 4, ' ')) }}</p>
                </li>
                <li>
                    <form method="POST" action="{{ route('two-factor.enable') }}" class="space-y-3">
                        @csrf
                        <p class="font-medium text-gray-900">3. {{ __('Enter the 6-digit code the app shows') }}</p>
                        <div>
                            <x-text-input id="code" name="code" type="text" inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="block w-full tracking-[0.4em] text-lg" required />
                            <x-input-error :messages="$errors->get('code')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="password" :value="__('Your password')" />
                            <x-text-input id="password" name="password" type="password" autocomplete="current-password" class="block mt-1 w-full" required />
                            <x-input-error :messages="$errors->get('password')" class="mt-2" />
                        </div>
                        <x-primary-button class="w-full justify-center">{{ __('Turn on two-factor sign-in') }}</x-primary-button>
                    </form>
                </li>
            </ol>
            @vite('resources/js/two-factor.js')
        @endif

        @if($required && ! $enabled)
            <form method="POST" action="{{ route('logout') }}" class="text-center">@csrf<button class="text-sm text-gray-500 hover:underline">{{ __('Sign out') }}</button></form>
        @endif
    </div>
</x-guest-layout>
