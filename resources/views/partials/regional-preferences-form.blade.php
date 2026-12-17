{{-- Language & timezone for the signed-in user (profile pages). --}}
@php
    $u = auth()->user();
    $org = $u->organization;
    $orgTz = $org?->timezone ?: (config('lms.display.timezone') ?: config('app.timezone'));
    $orgLang = \App\Support\Regional::LANGUAGE_NAMES[$org?->locale ?: config('lms.display.locale')] ?? 'English';
    $languages = \App\Support\Regional::enabledLanguages();
    $field = 'block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
@endphp
<section id="language-region" class="scroll-mt-6">
    <h3 class="text-lg font-semibold text-gray-900">{{ __('Language & region') }}</h3>
    <p class="mt-1 text-sm text-gray-600">Choose how menus, dates and times appear for you. Right now: {{ \App\Support\Regional::datetime(now()) }}.</p>
    <form method="POST" action="{{ route('preferences.regional.update') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
        @csrf
        @method('PUT')
        <div>
            <label for="pref_locale" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Language') }}</label>
            <select id="pref_locale" name="locale" class="{{ $field }}" @disabled(count($languages) < 2)>
                <option value="">{{ __('Use organization default') }} ({{ $orgLang }})</option>
                @foreach($languages as $code => $name)
                    <option value="{{ $code }}" @selected(old('locale', $u->locale) === $code)>{{ $name }}</option>
                @endforeach
            </select>
            @if(count($languages) < 2)<p class="mt-1 text-xs text-gray-500">Only English is available on this platform.</p>@endif
            @error('locale')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="pref_timezone" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Timezone') }}</label>
            <select id="pref_timezone" name="timezone" class="{{ $field }}">
                <option value="">{{ __('Use organization default') }} ({{ $orgTz }})</option>
                @foreach(\App\Support\Regional::timezoneGroups() as $region => $zones)
                    <optgroup label="{{ $region }}">
                        @foreach($zones as $tz => $name)<option value="{{ $tz }}" @selected(old('timezone', $u->timezone) === $tz)>{{ $name }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
            @error('timezone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2 flex items-center gap-3">
            <button type="submit" class="px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">{{ __('Save') }}</button>
            @if(session('status') === 'regional-updated')<span class="text-sm text-green-700">{{ __('Saved.') }}</span>@endif
        </div>
    </form>
</section>
