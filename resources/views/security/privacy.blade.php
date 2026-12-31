<x-guest-layout>
    <div class="space-y-6">
        <div>
            <a href="{{ route('dashboard') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ __('Back') }}</a>
            <h1 class="mt-2 text-xl font-semibold text-gray-900">{{ __('Your data & privacy') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('See what is stored about you, or ask for your account to be deleted.') }}</p>
            @if($policyUrl)
                <p class="mt-2 text-sm"><a href="{{ $policyUrl }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline">{{ __('Read the privacy policy') }}</a></p>
            @endif
        </div>

        @foreach(['success' => 'bg-green-50 border-green-200 text-green-800', 'error' => 'bg-red-50 border-red-200 text-red-800'] as $key => $classes)
            @if(session($key))<div class="rounded-lg border px-3 py-2 text-sm {{ $classes }}" role="alert">{{ session($key) }}</div>@endif
        @endforeach

        <section class="space-y-2">
            <h2 class="text-sm font-semibold text-gray-900">{{ __('Download your data') }}</h2>
            <p class="text-sm text-gray-600">{{ __('A file with your profile, courses, progress, quiz answers, assignments, certificates, payments, messages, posts and sign-in history.') }}</p>
            <a href="{{ route('privacy.export') }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Download my data (JSON)') }}</a>
        </section>

        <section class="pt-5 border-t border-gray-100 space-y-3">
            <h2 class="text-sm font-semibold text-gray-900">{{ __('Delete your account') }}</h2>
            @if($pending)
                <div class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    {{ __('You asked on :date. Your school will review the request and let you know.', ['date' => \App\Support\Regional::date($pending->created_at)]) }}
                </div>
                <form method="POST" action="{{ route('privacy.cancel-request') }}">@csrf @method('DELETE')
                    <button class="text-sm text-gray-600 hover:underline">{{ __('Cancel my request') }}</button>
                </form>
            @elseif($canRequest)
                @if($lastRejected)
                    <p class="text-sm text-gray-600">{{ __('Your last request was declined:') }} <em>{{ $lastRejected->note }}</em></p>
                @endif
                <p class="text-sm text-gray-600">{{ __('Your school reviews the request. When it is approved, your name, email, phone, photo, messages and chats are removed and you can no longer sign in. Course results and payments are kept without your name for the school\'s records.') }}</p>
                <form method="POST" action="{{ route('privacy.delete-request') }}" class="space-y-3">
                    @csrf
                    <div>
                        <x-input-label for="reason" :value="__('Reason (optional)')" />
                        <textarea id="reason" name="reason" rows="2" maxlength="1000" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">{{ old('reason') }}</textarea>
                    </div>
                    <div>
                        <x-input-label for="password" :value="__('Your password')" />
                        <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" autocomplete="current-password" required />
                        <x-input-error :messages="$errors->get('password')" class="mt-2" />
                    </div>
                    <x-danger-button>{{ __('Ask to delete my account') }}</x-danger-button>
                </form>
            @else
                <p class="text-sm text-gray-600">{{ __('Administrator accounts are deleted by the platform owner. Please contact them.') }}</p>
            @endif
        </section>
    </div>
</x-guest-layout>
