@extends('layouts.orgadmin')

@section('title', 'AI settings')

@section('content')
@php
    $field = 'block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $providers = \App\Ai\AiClient::PROVIDERS;
@endphp
<div class="max-w-5xl mx-auto">
    @include('orgadmin.gamification._tabs')

    <div class="mb-6">
        <h2 class="text-3xl font-bold text-gray-900">AI features</h2>
        <p class="mt-2 text-sm text-gray-600">Help for teachers and students from an AI model. Teachers always make the final grading decisions.</p>
    </div>

    {{-- Status --}}
    <div class="mb-6 rounded-lg border p-4 text-sm {{ $connection && ! $limitReached ? 'bg-green-50 border-green-200 text-green-900' : 'bg-amber-50 border-amber-200 text-amber-900' }}">
        @if(! $connection)
            <p class="font-medium">AI is not available yet.</p>
            <p class="mt-1">The platform has no AI key. Add your organization's own key below to use the AI features. (Course recommendations still work with simple rules.)</p>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-medium">
                        Using {{ \App\Ai\AiClient::label($connection[0]) }} ({{ $connection[1] }}) with {{ $connection[3] === 'organization' ? 'your own key' : 'the platform key' }}.
                    </p>
                    <p class="mt-1">
                        This month: {{ number_format($usage['requests']) }} AI {{ Str::plural('request', $usage['requests']) }}
                        @if($connection[3] === 'platform' && $limit) of {{ number_format($limit) }} included @endif
                        @if($byFeature->isNotEmpty())
                            ({{ $byFeature->map(fn ($n, $f) => (\App\Ai\AiService::FEATURES[$f][0] ?? $f) . ': ' . $n)->implode(', ') }})
                        @endif
                    </p>
                    @if($limitReached)
                        <p class="mt-1 font-medium">This month's allowance is used up. AI features pause until the 1st, unless you add your own key.</p>
                    @endif
                </div>
                <form method="POST" action="{{ route('admin.ai.settings.test') }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Test connection</button>
                </form>
            </div>
        @endif
    </div>

    <form method="POST" action="{{ route('admin.ai.settings.update') }}" class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100"
          x-data="{ own: @js((bool) old('own_key', $settings['own_key'])), provider: @js(old('provider', $settings['provider'])), models: @js(collect($providers)->map(fn ($p) => $p[1])) }">
        @csrf @method('PUT')

        <div class="p-6 space-y-4">
            <h3 class="text-lg font-semibold text-gray-900">Features</h3>
            @foreach(\App\Ai\AiService::FEATURES as $key => [$name, $desc])
            <label class="flex items-start gap-3">
                <input type="hidden" name="features[{{ $key }}]" value="0">
                <input type="checkbox" name="features[{{ $key }}]" value="1" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked(old("features.$key", $settings['features'][$key]))>
                <span><span class="block text-sm font-medium text-gray-900">{{ $name }}</span><span class="block text-sm text-gray-500">{{ $desc }}</span></span>
            </label>
            @endforeach
        </div>

        <div class="p-6 space-y-4">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">AI key</h3>
                <p class="text-sm text-gray-500">
                    @if($platformAvailable)
                        By default your organization uses the platform's AI key{{ $limit ? ' (' . number_format($limit) . ' requests a month included)' : '' }}. Add your own key for unlimited use, billed to your own account with the provider.
                    @else
                        Add an API key from OpenAI, Anthropic or Google to turn the AI features on. Usage is billed to your account with that provider.
                    @endif
                </p>
            </div>
            <label class="flex items-center gap-3">
                <input type="hidden" name="own_key" value="0">
                <input type="checkbox" name="own_key" value="1" x-model="own" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                <span class="text-sm font-medium text-gray-900">Use our own AI key</span>
            </label>

            <div x-show="own" x-cloak class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="provider" class="block text-sm font-medium text-gray-700 mb-1">Provider</label>
                    <select id="provider" name="provider" x-model="provider" class="{{ $field }}">
                        @foreach($providers as $key => [$name])
                        <option value="{{ $key }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="model" class="block text-sm font-medium text-gray-700 mb-1">Model</label>
                    <input id="model" name="model" type="text" maxlength="100" value="{{ old('model', $settings['model']) }}" :placeholder="models[provider]" class="{{ $field }}">
                    <p class="mt-1 text-xs text-gray-500">Empty = the default shown.</p>
                    @error('model')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="api_key" class="block text-sm font-medium text-gray-700 mb-1">API key</label>
                    <input id="api_key" name="api_key" type="password" autocomplete="new-password" placeholder="{{ $hasOwnKey ? '•••••••• (saved, leave empty to keep)' : '' }}" class="{{ $field }}">
                    @if($hasOwnKey)
                        <label class="mt-1 flex items-center gap-1.5 text-xs text-gray-600"><input type="checkbox" name="clear_api_key" value="1" class="rounded border-gray-300"> Remove saved key</label>
                    @else
                        <p class="mt-1 text-xs text-gray-500">Stored encrypted. Get a key from
                            @foreach($providers as $key => [$name, $model, $url])
                            <a x-show="provider === '{{ $key }}'" href="{{ $url }}" target="_blank" rel="noopener" class="text-primary-600 hover:underline">{{ parse_url($url, PHP_URL_HOST) }}</a>
                            @endforeach
                        </p>
                    @endif
                    @error('api_key')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="p-6 bg-gray-50 text-sm text-gray-600 space-y-1">
            <p><strong>Privacy:</strong> when a feature is used, the text needed for it (the question and the student's answer, or the chat message with the course and lesson text) is sent to the AI provider. The chat and recommendations also include the student's first name and their course list. Emails and grades are not sent.</p>
            <p>"AI-written?" is only an estimate. Don't treat it as proof.</p>
        </div>

        <div class="p-6 flex justify-end">
            <button type="submit" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Save AI settings</button>
        </div>
    </form>
</div>
@endsection
