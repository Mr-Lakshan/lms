@extends('layouts.superadmin')

@section('title', 'System Settings')

@section('content')
@php
    use App\Support\Regional;
    $input = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-600 focus:ring-primary-600 text-sm';
    $label = 'block text-sm font-medium text-gray-700';
    $help = 'mt-1 text-xs text-gray-500';
    $card = 'bg-white shadow-sm sm:rounded-lg scroll-mt-6';
    $save = 'px-5 py-2 bg-primary-600 text-white rounded-md text-sm font-medium hover:bg-primary-700';
    $val = fn ($key) => old($key, $saved[$key] ?? '');
    $mb = fn ($kb) => $kb ? rtrim(rtrim(number_format($kb / 1024, 1, '.', ''), '0'), '.') : '';
    $sections = ['general' => 'General', 'email' => 'Email (SMTP)', 'uploads' => 'File upload limits', 'regional' => 'Date & time', 'language' => 'Language', 'ai' => 'AI', 'security' => 'Security & privacy', 'performance' => 'Performance'];
@endphp
<div class="max-w-6xl mx-auto">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-gray-800">System Settings</h2>
        <p class="mt-1 text-sm text-gray-600">Platform-wide defaults. Organizations can change their own branding, email server, timezone, date format and language in their settings. Leave a field empty to use the value from the server's <code>.env</code> file.</p>
    </div>

    <div class="lg:grid lg:grid-cols-[200px_1fr] lg:gap-8">
        <nav class="hidden lg:block" aria-label="Settings sections">
            <ul class="sticky top-6 space-y-1 text-sm">
                @foreach($sections as $id => $name)
                <li><a href="#{{ $id }}" class="block px-3 py-2 rounded-md text-gray-600 hover:bg-gray-100 hover:text-gray-900">{{ $name }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="space-y-8">
            {{-- General --}}
            <section id="general" class="{{ $card }}">
                <form method="POST" action="{{ route('superadmin.settings.update', 'general') }}" class="p-6 space-y-5">
                    @csrf @method('PUT')
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">General</h3>
                        <p class="text-sm text-gray-500">How the platform introduces itself.</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-5">
                        <div>
                            <label for="platform_name" class="{{ $label }}">Platform name</label>
                            <input id="platform_name" name="platform_name" type="text" maxlength="100" value="{{ $val('platform_name') }}" placeholder="{{ $defaults['platform_name'] }}" class="{{ $input }}">
                            <p class="{{ $help }}">Shown in page titles, on the login page and as the sender name of platform emails.</p>
                        </div>
                        <div>
                            <label for="support_email" class="{{ $label }}">Support email</label>
                            <input id="support_email" name="support_email" type="email" value="{{ $val('support_email') }}" placeholder="support@example.com" class="{{ $input }}">
                            <p class="{{ $help }}">Shown on the login page and at the bottom of notification emails. Empty = not shown.</p>
                        </div>
                    </div>
                    <div class="flex justify-end"><button type="submit" class="{{ $save }}">Save general settings</button></div>
                </form>
            </section>

            {{-- Email --}}
            <section id="email" class="{{ $card }}">
                <form method="POST" action="{{ route('superadmin.settings.update', 'email') }}" class="p-6 space-y-5">
                    @csrf @method('PUT')
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">Email (SMTP)</h3>
                            <p class="text-sm text-gray-500">Default mail server for the platform. Organizations without their own SMTP settings send through this one.</p>
                        </div>
                        @if(! empty($saved['mail_host']))
                            <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">Using {{ $saved['mail_host'] }}</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-700">Using .env mail settings ({{ config('mail.default') }})</span>
                        @endif
                    </div>
                    <div class="grid sm:grid-cols-3 gap-5">
                        <div class="sm:col-span-2">
                            <label for="mail_host" class="{{ $label }}">SMTP host</label>
                            <input id="mail_host" name="mail_host" type="text" value="{{ $val('mail_host') }}" placeholder="smtp.example.com" class="{{ $input }}">
                        </div>
                        <div>
                            <label for="mail_port" class="{{ $label }}">Port</label>
                            <input id="mail_port" name="mail_port" type="number" min="1" max="65535" value="{{ $val('mail_port') }}" placeholder="587" class="{{ $input }}">
                        </div>
                        <div>
                            <label for="mail_username" class="{{ $label }}">Username</label>
                            <input id="mail_username" name="mail_username" type="text" autocomplete="off" value="{{ $val('mail_username') }}" class="{{ $input }}">
                        </div>
                        <div>
                            <label for="mail_password" class="{{ $label }}">Password</label>
                            <input id="mail_password" name="mail_password" type="password" autocomplete="new-password" placeholder="{{ $hasMailPassword ? '•••••••• (saved)' : '' }}" class="{{ $input }}">
                            @if($hasMailPassword)
                            <label class="mt-1 flex items-center gap-1.5 text-xs text-gray-600"><input type="checkbox" name="clear_mail_password" value="1" class="rounded border-gray-300"> Remove saved password</label>
                            @else
                            <p class="{{ $help }}">Stored encrypted.</p>
                            @endif
                        </div>
                        <div>
                            <label for="mail_encryption" class="{{ $label }}">Encryption</label>
                            <select id="mail_encryption" name="mail_encryption" class="{{ $input }}">
                                @foreach(['' => 'TLS (STARTTLS), port 587', 'ssl' => 'SSL, port 465', 'none' => 'None'] as $v => $t)
                                <option value="{{ $v }}" @selected(($val('mail_encryption') ?: '') === $v || ($v === '' && $val('mail_encryption') === 'tls'))>{{ $t }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="mail_from_address" class="{{ $label }}">From address</label>
                            <input id="mail_from_address" name="mail_from_address" type="email" value="{{ $val('mail_from_address') }}" placeholder="{{ $defaults['mail_from_address'] }}" class="{{ $input }}">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="mail_from_name" class="{{ $label }}">From name</label>
                            <input id="mail_from_name" name="mail_from_name" type="text" value="{{ $val('mail_from_name') }}" placeholder="{{ $saved['platform_name'] ?? $defaults['mail_from_name'] }}" class="{{ $input }}">
                        </div>
                    </div>
                    <div class="flex justify-end"><button type="submit" class="{{ $save }}">Save email settings</button></div>
                </form>
                <form method="POST" action="{{ route('superadmin.settings.test-email') }}" class="px-6 pb-6 pt-4 border-t border-gray-100 flex flex-col sm:flex-row sm:items-end gap-3">
                    @csrf
                    <div class="flex-1">
                        <label for="test_email" class="{{ $label }}">Send a test email</label>
                        <input id="test_email" name="test_email" type="email" required value="{{ old('test_email', auth()->user()->email) }}" class="{{ $input }}">
                        @error('test_email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="px-5 py-2 border border-gray-300 bg-white text-gray-700 rounded-md text-sm font-medium hover:bg-gray-50">Send test</button>
                </form>
            </section>

            {{-- Uploads --}}
            <section id="uploads" class="{{ $card }}">
                <form method="POST" action="{{ route('superadmin.settings.update', 'uploads') }}" class="p-6 space-y-5">
                    @csrf @method('PUT')
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">File upload limits</h3>
                        <p class="text-sm text-gray-500">Largest file allowed for each kind of upload, in MB.</p>
                    </div>
                    <div class="p-3 rounded-md bg-gray-50 border border-gray-200 text-sm text-gray-700">
                        Server (PHP) limits: <strong>upload_max_filesize {{ $php['upload_max_filesize'] }}</strong>, <strong>post_max_size {{ $php['post_max_size'] }}</strong>.
                        Uploads bigger than {{ $mb($php['effective_kb']) }} MB are stopped by the server before these settings apply. Raise them in <code>php.ini</code> (and your web server's upload limit) for large videos.
                    </div>
                    <div class="grid sm:grid-cols-2 gap-5">
                        @foreach($uploads as $key => [$name, $text])
                        @php $current = old($key, isset($saved[$key]) ? $mb($saved[$key]) : ''); $effective = $saved[$key] ?? $defaults[$key]; @endphp
                        <div>
                            <label for="{{ $key }}" class="{{ $label }}">{{ $name }}</label>
                            <div class="mt-1 flex rounded-md shadow-sm">
                                <input id="{{ $key }}" name="{{ $key }}" type="number" step="0.1" min="0.1" max="51200" value="{{ $current }}" placeholder="{{ $mb($defaults[$key]) }}" class="block w-full rounded-l-md border-gray-300 focus:border-primary-600 focus:ring-primary-600 text-sm">
                                <span class="inline-flex items-center px-3 rounded-r-md border border-l-0 border-gray-300 bg-gray-50 text-gray-500 text-sm">MB</span>
                            </div>
                            <p class="{{ $help }}">{{ $text }}
                                @if($php['effective_kb'] > 0 && $effective > $php['effective_kb'])
                                    <span class="text-amber-700 font-medium">Above the server limit ({{ $mb($php['effective_kb']) }} MB).</span>
                                @endif
                            </p>
                        </div>
                        @endforeach
                        <div>
                            <label for="storage_quota_mb" class="{{ $label }}">Storage per organization</label>
                            <div class="mt-1 flex rounded-md shadow-sm">
                                <input id="storage_quota_mb" name="storage_quota_mb" type="number" min="0" value="{{ old('storage_quota_mb', $saved['storage_quota_mb'] ?? '') }}" placeholder="{{ $defaults['storage_quota_mb'] }}" class="block w-full rounded-l-md border-gray-300 focus:border-primary-600 focus:ring-primary-600 text-sm">
                                <span class="inline-flex items-center px-3 rounded-r-md border border-l-0 border-gray-300 bg-gray-50 text-gray-500 text-sm">MB</span>
                            </div>
                            <p class="{{ $help }}">Shown as the quota on each organization's Media page. 0 = unlimited.</p>
                        </div>
                    </div>
                    <div class="flex justify-end"><button type="submit" class="{{ $save }}">Save upload limits</button></div>
                </form>
            </section>

            {{-- Date & time --}}
            <section id="regional" class="{{ $card }}">
                <form method="POST" action="{{ route('superadmin.settings.update', 'regional') }}" class="p-6 space-y-5" x-data="{ date: @js(old('date_format', $saved['date_format'] ?? 'M j, Y')), time: @js(old('time_format', $saved['time_format'] ?? 'g:i A')) }">
                    @csrf @method('PUT')
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Date & time</h3>
                        <p class="text-sm text-gray-500">Defaults for every organization that hasn't chosen its own. Users can also pick their own timezone.</p>
                    </div>
                    <div class="grid sm:grid-cols-3 gap-5">
                        <div>
                            <label for="timezone" class="{{ $label }}">Default timezone</label>
                            <select id="timezone" name="timezone" class="{{ $input }}">
                                <option value="">Server default ({{ $defaults['timezone'] }})</option>
                                @foreach($timezones as $region => $zones)
                                <optgroup label="{{ $region }}">
                                    @foreach($zones as $tz => $name)<option value="{{ $tz }}" @selected($val('timezone') === $tz)>{{ $name }}</option>@endforeach
                                </optgroup>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="date_format" class="{{ $label }}">Date format</label>
                            <select id="date_format" name="date_format" x-model="date" class="{{ $input }}">
                                @foreach(Regional::DATE_FORMATS as $f => $example)<option value="{{ $f }}">{{ now()->format($f) }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label for="time_format" class="{{ $label }}">Time format</label>
                            <select id="time_format" name="time_format" x-model="time" class="{{ $input }}">
                                @foreach(Regional::TIME_FORMATS as $f => $name)<option value="{{ $f }}">{{ $name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end"><button type="submit" class="{{ $save }}">Save date & time</button></div>
                </form>
            </section>

            {{-- Language --}}
            <section id="language" class="{{ $card }}">
                <form method="POST" action="{{ route('superadmin.settings.update', 'language') }}" class="p-6 space-y-5">
                    @csrf @method('PUT')
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Language</h3>
                        <p class="text-sm text-gray-500">The default language, and which languages organizations and users may choose. A language appears here once its translation file (<code>lang/&lt;code&gt;.json</code>) is installed.</p>
                    </div>
                    @php $enabled = old('languages', $saved['languages'] ?? ['en']); $default = old('locale', $saved['locale'] ?? 'en'); @endphp
                    <div class="grid sm:grid-cols-2 gap-5">
                        <div>
                            <label for="locale" class="{{ $label }}">Default language</label>
                            <select id="locale" name="locale" class="{{ $input }}">
                                @foreach($installedLanguages as $code => $name)<option value="{{ $code }}" @selected($default === $code)>{{ $name }}</option>@endforeach
                            </select>
                        </div>
                        <fieldset>
                            <legend class="{{ $label }}">Available to choose</legend>
                            <div class="mt-2 space-y-2">
                                @foreach($installedLanguages as $code => $name)
                                <label class="flex items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="languages[]" value="{{ $code }}" class="rounded border-gray-300 text-primary-600 focus:ring-primary-600" @checked(in_array($code, $enabled, true) || $code === 'en') @disabled($code === 'en')>
                                    {{ $name }} @if($code === 'en')<span class="text-xs text-gray-400">(always available)</span>@endif
                                </label>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>
                    <p class="text-xs text-gray-500">The included Hindi file translates the menus and notification bell. Page content stays in English until more text is translated in <code>lang/hi.json</code>.</p>
                    <div class="flex justify-end"><button type="submit" class="{{ $save }}">Save language settings</button></div>
                </form>
            </section>

            {{-- Security & privacy (Phase 14.1) --}}
            <section id="security" class="{{ $card }}">
                <form method="POST" action="{{ route('superadmin.settings.update', 'security') }}" class="p-6 space-y-5">
                    @csrf @method('PUT')
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Security & privacy</h3>
                        <p class="text-sm text-gray-500">Secure connections, the privacy policy and how long sign-in records are kept. Backups have their own page (top menu → Backups).</p>
                    </div>
                    <label class="flex items-start gap-3">
                        <input type="checkbox" name="force_https" value="1" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked((int) ($saved['force_https'] ?? 0))>
                        <span>
                            <span class="block text-sm font-medium text-gray-900">Always use HTTPS</span>
                            <span class="block text-xs text-gray-500">Sends visitors from http:// to https://, tells browsers to only use https (HSTS) and sends sign-in cookies only over https. Turn on only when https works for your domain(s), including custom domains. Not applied when APP_ENV=local.</span>
                        </span>
                    </label>
                    <div class="grid sm:grid-cols-2 gap-5">
                        <div>
                            <label for="privacy_policy_url" class="{{ $label }}">Privacy policy link</label>
                            <input id="privacy_policy_url" name="privacy_policy_url" type="url" maxlength="500" value="{{ $val('privacy_policy_url') }}" placeholder="https://example.com/privacy" class="{{ $input }}">
                            <p class="{{ $help }}">Shown in the cookie notice, on the sign-in page and in privacy settings, unless an organization has its own.</p>
                            @error('privacy_policy_url')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="activity_log_days" class="{{ $label }}">Keep activity log for (days)</label>
                            <input id="activity_log_days" name="activity_log_days" type="number" min="30" max="3650" value="{{ $val('activity_log_days') }}" placeholder="365" class="{{ $input }}">
                            <p class="{{ $help }}">Older sign-in and change records are deleted every night. 30 to 3650 days; empty = 365.</p>
                            @error('activity_log_days')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="flex justify-end"><button type="submit" class="{{ $save }}">Save security settings</button></div>
                </form>
            </section>

            {{-- Performance (Phase 14.2) --}}
            <section id="performance" class="{{ $card }}">
                <div class="p-6 space-y-5">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Performance</h3>
                        <p class="text-sm text-gray-500">How this server is set up for speed, and a CDN for media files. Dashboard and analytics numbers are cached automatically and refresh as soon as the data changes.</p>
                    </div>
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="min-w-full text-sm">
                            <tbody class="divide-y divide-gray-100">
                                @foreach($performance as $row)
                                <tr>
                                    <td class="px-4 py-2.5 font-medium text-gray-700 whitespace-nowrap">{{ $row['label'] }}</td>
                                    <td class="px-4 py-2.5">
                                        <span class="inline-flex items-center gap-1.5 {{ $row['ok'] === true ? 'text-green-700' : ($row['ok'] === false ? 'text-amber-700' : 'text-gray-700') }}">
                                            @if($row['ok'] === true)✓@elseif($row['ok'] === false)!@endif {{ $row['value'] }}
                                        </span>
                                        @if($row['tip'])<span class="block text-xs text-gray-500">{{ $row['tip'] }}</span>@endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <form method="POST" action="{{ route('superadmin.settings.update', 'performance') }}" class="px-6 pb-6 space-y-3">
                    @csrf @method('PUT')
                    <label for="cdn_url" class="{{ $label }}">CDN address <span class="font-normal text-gray-400">(optional)</span></label>
                    <input id="cdn_url" name="cdn_url" type="url" maxlength="255" value="{{ $val('cdn_url') }}" placeholder="https://cdn.example.com" class="{{ $input }}">
                    <p class="{{ $help }}">Serve uploaded media (course images, videos, documents) and CSS/JS through a "pull" CDN such as Cloudflare, BunnyCDN or Amazon CloudFront. Create a pull zone with this site ({{ config('app.url') }}) as the origin, then enter its address here. Private files (assignment uploads, invoices) are never sent through the CDN. Empty = off.</p>
                    @error('cdn_url')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    <div class="flex justify-end"><button type="submit" class="{{ $save }}">Save performance settings</button></div>
                </form>
                <form method="POST" action="{{ route('superadmin.settings.clear-cache') }}" class="px-6 pb-6 pt-4 border-t border-gray-100 flex items-center justify-between gap-3">
                    @csrf
                    <p class="text-sm text-gray-600">Something looks out of date after an update? Clear the application cache.</p>
                    <button type="submit" class="px-5 py-2 border border-gray-300 bg-white text-gray-700 rounded-md text-sm font-medium hover:bg-gray-50">Clear cache</button>
                </form>
            </section>

            {{-- AI (Phase 13.5) --}}
            <section id="ai" class="{{ $card }}">
                <form method="POST" action="{{ route('superadmin.settings.update', 'ai') }}" class="p-6 space-y-5" x-data="{ provider: @js(old('ai_provider', $saved['ai_provider'] ?? 'openai')), models: @js(collect(\App\Ai\AiClient::PROVIDERS)->map(fn ($p) => $p[1])) }">
                    @csrf @method('PUT')
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">AI</h3>
                            <p class="text-sm text-gray-500">Platform AI key for the grading assistant, the student chat and course recommendations. Every organization uses it unless it adds its own key (Settings → AI). Organizations can switch each feature off.</p>
                        </div>
                        @if($hasAiKey)
                            <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">On · {{ \App\Ai\AiClient::label($saved['ai_provider'] ?? 'openai') }}</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-700">No platform key</span>
                        @endif
                    </div>
                    <div class="grid sm:grid-cols-2 gap-5">
                        <div>
                            <label for="ai_provider" class="{{ $label }}">Provider</label>
                            <select id="ai_provider" name="ai_provider" x-model="provider" class="{{ $input }}">
                                @foreach(\App\Ai\AiClient::PROVIDERS as $key => [$name])
                                <option value="{{ $key }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            @error('ai_provider')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="ai_model" class="{{ $label }}">Model</label>
                            <input id="ai_model" name="ai_model" type="text" maxlength="100" value="{{ $val('ai_model') }}" :placeholder="models[provider]" class="{{ $input }}">
                            <p class="{{ $help }}">Empty = the default shown. Smaller, cheaper models work well for these features.</p>
                            @error('ai_model')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="ai_api_key" class="{{ $label }}">API key</label>
                            <input id="ai_api_key" name="ai_api_key" type="password" autocomplete="new-password" placeholder="{{ $hasAiKey ? '•••••••• (saved, leave empty to keep)' : '' }}" class="{{ $input }}">
                            @if($hasAiKey)
                            <label class="mt-1 flex items-center gap-1.5 text-xs text-gray-600"><input type="checkbox" name="clear_ai_api_key" value="1" class="rounded border-gray-300"> Remove saved key (turns AI off for organizations without their own key)</label>
                            @else
                            <p class="{{ $help }}">Stored encrypted. Get one from
                                @foreach(\App\Ai\AiClient::PROVIDERS as $key => [$name, $model, $url])
                                <a x-show="provider === '{{ $key }}'" href="{{ $url }}" target="_blank" rel="noopener" class="text-primary-600 hover:underline">{{ parse_url($url, PHP_URL_HOST) }}</a>
                                @endforeach
                            </p>
                            @endif
                            @error('ai_api_key')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="ai_monthly_limit" class="{{ $label }}">Monthly limit per organization</label>
                            <input id="ai_monthly_limit" name="ai_monthly_limit" type="number" min="0" value="{{ $val('ai_monthly_limit') }}" placeholder="No limit" class="{{ $input }}">
                            <p class="{{ $help }}">AI requests each organization may make on the platform key per month (one chat message or one grading suggestion = 1). Controls your cost. Empty = no limit.</p>
                            @error('ai_monthly_limit')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <p class="text-sm text-gray-600">This month: <strong>{{ number_format($aiUsage['requests']) }}</strong> AI requests ({{ number_format($aiUsage['platform_requests']) }} on the platform key, {{ number_format($aiUsage['tokens']) }} tokens). {{ $aiOrgsWithOwnKey }} {{ Str::plural('organization', $aiOrgsWithOwnKey) }} use their own key.</p>
                    <div class="flex justify-end"><button type="submit" class="{{ $save }}">Save AI settings</button></div>
                </form>
                @if($hasAiKey)
                <form method="POST" action="{{ route('superadmin.settings.test-ai') }}" class="px-6 pb-6 pt-4 border-t border-gray-100 flex items-center justify-between gap-3">
                    @csrf
                    <p class="text-sm text-gray-600">Check that the saved key and model work (one tiny request).</p>
                    <button type="submit" class="px-5 py-2 border border-gray-300 bg-white text-gray-700 rounded-md text-sm font-medium hover:bg-gray-50">Test connection</button>
                </form>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
