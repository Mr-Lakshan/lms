@extends('layouts.orgadmin')

@section('title', 'Organization Settings')

@section('content')
<div class="max-w-5xl mx-auto">
    @include('orgadmin.gamification._tabs')

    <!-- Page Header -->
    <div class="mb-8">
        <h2 class="text-3xl font-bold text-gray-900">Organization Settings</h2>
        <p class="mt-2 text-sm text-gray-600">Manage your organization profile, branding, email, language & region, and custom domain</p>
    </div>

    <!-- Settings Form -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200">
        <form action="{{ route('admin.settings.update') }}" method="POST" enctype="multipart/form-data"
            class="p-8 space-y-8" x-data="{
                primary: '{{ old('primary_color', $organization->primary_color ?: '#7E513B') }}',
                secondary: '{{ old('secondary_color', $organization->secondary_color ?: '#B08470') }}'
            }">
            @csrf
            @method('PUT')

            <!-- Organization Information -->
            <div>
                <div class="flex items-center mb-6">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                            <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900">Organization Details</h3>
                        <p class="text-sm text-gray-500">Update your organization information</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Organization Name -->
                    <div>
                        <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                            Organization Name <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="name" id="name" value="{{ old('name', $organization->name) }}" required
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('name') border-red-500 @enderror">
                        @error('name')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Email -->
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                            Contact Email
                        </label>
                        <input type="email" name="email" id="email" value="{{ old('email', $organization->email) }}"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('email') border-red-500 @enderror">
                        @error('email')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Phone -->
                    <div>
                        <label for="phone" class="block text-sm font-medium text-gray-700 mb-2">
                            Contact Phone
                        </label>
                        <input type="text" name="phone" id="phone" value="{{ old('phone', $organization->phone) }}"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('phone') border-red-500 @enderror">
                        @error('phone')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Address -->
                    <div>
                        <label for="address" class="block text-sm font-medium text-gray-700 mb-2">
                            Address
                        </label>
                        <textarea name="address" id="address" rows="4"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('address') border-red-500 @enderror">{{ old('address', $organization->address) }}</textarea>
                        @error('address')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Privacy policy (Phase 14.1) -->
                    <div class="md:col-span-2">
                        <label for="privacy_policy_url" class="block text-sm font-medium text-gray-700 mb-2">Privacy policy link</label>
                        <input type="url" name="privacy_policy_url" id="privacy_policy_url" value="{{ old('privacy_policy_url', $organization->privacy_policy_url) }}" placeholder="https://yourschool.com/privacy"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('privacy_policy_url') border-red-500 @enderror">
                        <p class="mt-1 text-xs text-gray-500">Shown in the cookie notice, on the sign-in page and in everyone's privacy settings. Empty = the platform's link (if any).</p>
                        @error('privacy_policy_url')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <!-- Logo & Branding -->
            <div class="pt-8 border-t border-gray-200">
                <div class="flex items-center mb-6">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                            <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900">Logo & Branding</h3>
                        <p class="text-sm text-gray-500">Your logo and brand colors</p>
                    </div>
                </div>

                <!-- Logo -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 items-start" x-data="{ preview: null }">
                    <div class="md:col-span-1">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Current Logo</label>
                        <div class="w-32 h-32 rounded-lg border border-gray-200 bg-gray-50 flex items-center justify-center overflow-hidden">
                            <template x-if="preview">
                                <img loading="lazy" decoding="async" :src="preview" alt="Logo preview" class="object-contain w-full h-full">
                            </template>
                            <template x-if="!preview">
                                @if($organization->logo_url)
                                    <img loading="lazy" decoding="async" src="{{ $organization->logo_url }}" alt="Logo" class="object-contain w-full h-full">
                                @else
                                    <span class="text-xs text-gray-400">No logo</span>
                                @endif
                            </template>
                        </div>
                    </div>

                    <div class="md:col-span-2">
                        <label for="logo" class="block text-sm font-medium text-gray-700 mb-2">Upload New Logo</label>
                        <input type="file" name="logo" id="logo" accept="image/*"
                            @change="const f=$event.target.files[0]; preview = f ? URL.createObjectURL(f) : null"
                            class="block w-full text-sm text-gray-700 border border-gray-300 rounded-lg cursor-pointer focus:outline-none file:mr-4 file:py-2.5 file:px-4 file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                        <p class="mt-2 text-xs text-gray-500">PNG, JPG, SVG or WEBP. Max 2 MB.</p>
                        @error('logo')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror

                        @if($organization->logo)
                        <label class="inline-flex items-center mt-3 text-sm text-gray-600">
                            <input type="checkbox" name="remove_logo" value="1"
                                class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                            <span class="ml-2">Remove current logo</span>
                        </label>
                        @endif
                    </div>
                </div>

                <!-- Brand Colors -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-6">
                    <div>
                        <label for="primary_color" class="block text-sm font-medium text-gray-700 mb-2">Primary Color</label>
                        <div class="flex items-center space-x-3">
                            <input type="color" x-model="primary"
                                class="h-11 w-14 p-1 border border-gray-300 rounded-lg cursor-pointer">
                            <input type="text" name="primary_color" id="primary_color" x-model="primary"
                                class="block w-full px-4 py-3 font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150">
                        </div>
                        @error('primary_color')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="secondary_color" class="block text-sm font-medium text-gray-700 mb-2">Secondary Color</label>
                        <div class="flex items-center space-x-3">
                            <input type="color" x-model="secondary"
                                class="h-11 w-14 p-1 border border-gray-300 rounded-lg cursor-pointer">
                            <input type="text" name="secondary_color" id="secondary_color" x-model="secondary"
                                class="block w-full px-4 py-3 font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150">
                        </div>
                        @error('secondary_color')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <!-- Font -->
                <div class="mt-6 md:w-1/2">
                    <label for="font_family" class="block text-sm font-medium text-gray-700 mb-2">Font</label>
                    <select name="font_family" id="font_family" class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('font_family') border-red-500 @enderror">
                        @foreach(config('lms.fonts') as $key => $font)
                            <option value="{{ $key }}" @selected(old('font_family', $organization->font_family ?: 'figtree') === $key)>{{ $font['name'] }}</option>
                        @endforeach
                    </select>
                    <p class="mt-2 text-xs text-gray-500">Used for all text in your organization's pages and on your login page.</p>
                    @error('font_family') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <!-- Live preview -->
                <div class="mt-6 rounded-lg border border-gray-200 p-5 bg-gray-50">
                    <p class="text-xs font-medium text-gray-500 uppercase tracking-wider mb-3">Preview</p>
                    <div class="flex items-center space-x-3">
                        <span class="px-4 py-2 rounded-lg text-sm font-semibold text-white" :style="`background:${primary}`">Primary Button</span>
                        <span class="px-4 py-2 rounded-lg text-sm font-semibold text-white" :style="`background:${secondary}`">Secondary</span>
                        <span class="text-sm font-semibold" :style="`color:${primary}`">Brand text</span>
                    </div>
                </div>
            </div>

            <!-- Certificates -->
            <div class="pt-8 border-t border-gray-200">
                <div class="flex items-center mb-6">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                            <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900">Certificates</h3>
                        <p class="text-sm text-gray-500">Signature shown on course completion certificates. Your logo and brand colours are used automatically.</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="certificate_signatory_name" class="block text-sm font-medium text-gray-700 mb-2">Signatory name</label>
                        <input type="text" id="certificate_signatory_name" name="certificate_signatory_name"
                            value="{{ old('certificate_signatory_name', $organization->certificate_signatory_name) }}"
                            placeholder="e.g. Dr. Anna Sharma"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 @error('certificate_signatory_name') border-red-500 @enderror">
                        @error('certificate_signatory_name') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="certificate_signatory_title" class="block text-sm font-medium text-gray-700 mb-2">Signatory title</label>
                        <input type="text" id="certificate_signatory_title" name="certificate_signatory_title"
                            value="{{ old('certificate_signatory_title', $organization->certificate_signatory_title) }}"
                            placeholder="e.g. Director of Studies"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 @error('certificate_signatory_title') border-red-500 @enderror">
                        @error('certificate_signatory_title') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- Email / SMTP Settings -->
            <div class="pt-8 border-t border-gray-200">
                <div class="flex items-center mb-6">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                            <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900">Email (SMTP) Settings</h3>
                        <p class="text-sm text-gray-500">Used to send notifications from your organization</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="mail_host" class="block text-sm font-medium text-gray-700 mb-2">SMTP Host</label>
                        <input type="text" name="mail_host" id="mail_host" value="{{ old('mail_host', $organization->mail_host) }}"
                            placeholder="smtp.mailgun.org"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('mail_host') border-red-500 @enderror">
                        @error('mail_host') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="mail_port" class="block text-sm font-medium text-gray-700 mb-2">SMTP Port</label>
                        <input type="number" name="mail_port" id="mail_port" value="{{ old('mail_port', $organization->mail_port) }}"
                            placeholder="587"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('mail_port') border-red-500 @enderror">
                        @error('mail_port') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="mail_username" class="block text-sm font-medium text-gray-700 mb-2">SMTP Username</label>
                        <input type="text" name="mail_username" id="mail_username" value="{{ old('mail_username', $organization->mail_username) }}"
                            autocomplete="off"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('mail_username') border-red-500 @enderror">
                        @error('mail_username') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="mail_password" class="block text-sm font-medium text-gray-700 mb-2">SMTP Password</label>
                        <input type="password" name="mail_password" id="mail_password"
                            placeholder="{{ $organization->mail_password ? '•••••••• (leave blank to keep)' : '' }}"
                            autocomplete="new-password"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('mail_password') border-red-500 @enderror">
                        @error('mail_password') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="mail_encryption" class="block text-sm font-medium text-gray-700 mb-2">Encryption</label>
                        <select name="mail_encryption" id="mail_encryption"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150">
                            @php $enc = old('mail_encryption', $organization->mail_encryption); @endphp
                            <option value="tls" {{ $enc === 'tls' ? 'selected' : '' }}>TLS</option>
                            <option value="ssl" {{ $enc === 'ssl' ? 'selected' : '' }}>SSL</option>
                            <option value="none" {{ $enc === null || $enc === 'none' ? 'selected' : '' }}>None</option>
                        </select>
                    </div>

                    <div>
                        <label for="mail_from_address" class="block text-sm font-medium text-gray-700 mb-2">From Address</label>
                        <input type="email" name="mail_from_address" id="mail_from_address" value="{{ old('mail_from_address', $organization->mail_from_address) }}"
                            placeholder="no-reply@yourschool.com"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('mail_from_address') border-red-500 @enderror">
                        @error('mail_from_address') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="mail_from_name" class="block text-sm font-medium text-gray-700 mb-2">From Name</label>
                        <input type="text" name="mail_from_name" id="mail_from_name" value="{{ old('mail_from_name', $organization->mail_from_name ?: $organization->name) }}"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('mail_from_name') border-red-500 @enderror">
                        @error('mail_from_name') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- Language & region -->
            <div id="regional" class="pt-8 border-t border-gray-200 scroll-mt-6">
                <div class="flex items-center mb-6">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                            <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        </div>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900">Language & Region</h3>
                        <p class="text-sm text-gray-500">How dates, times and menus appear for everyone in your organization. Users can still pick their own language and timezone in their profile.</p>
                    </div>
                </div>
                @php
                    $platform = [
                        'timezone' => config('lms.display.timezone') ?: config('app.timezone'),
                        'date' => now()->format(\App\Support\Regional::DATE_FORMATS[config('lms.display.date_format')] ?? false ? config('lms.display.date_format') : 'M j, Y'),
                        'time' => \App\Support\Regional::TIME_FORMATS[config('lms.display.time_format')] ?? '2:30 PM (12-hour)',
                        'locale' => \App\Support\Regional::LANGUAGE_NAMES[config('lms.display.locale')] ?? 'English',
                    ];
                @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="timezone" class="block text-sm font-medium text-gray-700 mb-2">Timezone</label>
                        <select name="timezone" id="timezone" class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('timezone') border-red-500 @enderror">
                            <option value="">Platform default ({{ $platform['timezone'] }})</option>
                            @foreach(\App\Support\Regional::timezoneGroups() as $region => $zones)
                                <optgroup label="{{ $region }}">
                                    @foreach($zones as $tz => $name)<option value="{{ $tz }}" @selected(old('timezone', $organization->timezone) === $tz)>{{ $name }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @error('timezone') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="locale" class="block text-sm font-medium text-gray-700 mb-2">Language</label>
                        <select name="locale" id="locale" class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('locale') border-red-500 @enderror">
                            <option value="">Platform default ({{ $platform['locale'] }})</option>
                            @foreach(\App\Support\Regional::enabledLanguages() as $code => $name)
                                <option value="{{ $code }}" @selected(old('locale', $organization->locale) === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('locale') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="date_format" class="block text-sm font-medium text-gray-700 mb-2">Date format</label>
                        <select name="date_format" id="date_format" class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('date_format') border-red-500 @enderror">
                            <option value="">Platform default ({{ $platform['date'] }})</option>
                            @foreach(\App\Support\Regional::DATE_FORMATS as $f => $example)
                                <option value="{{ $f }}" @selected(old('date_format', $organization->date_format) === $f)>{{ now()->format($f) }}</option>
                            @endforeach
                        </select>
                        @error('date_format') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="time_format" class="block text-sm font-medium text-gray-700 mb-2">Time format</label>
                        <select name="time_format" id="time_format" class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 @error('time_format') border-red-500 @enderror">
                            <option value="">Platform default ({{ $platform['time'] }})</option>
                            @foreach(\App\Support\Regional::TIME_FORMATS as $f => $name)
                                <option value="{{ $f }}" @selected(old('time_format', $organization->time_format) === $f)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('time_format') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- Custom domain -->
            <div id="domain" class="pt-8 border-t border-gray-200 scroll-mt-6">
                <div class="flex items-center mb-6">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                            <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                        </div>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900">Custom Domain <span class="ml-1 text-xs font-normal text-gray-400">(optional)</span></h3>
                        <p class="text-sm text-gray-500">Let students and staff sign in at your own address, e.g. learn.yourschool.com, with your logo and colours.</p>
                    </div>
                </div>
                @php $appHost = parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(); @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                    <div>
                        <label for="custom_domain" class="block text-sm font-medium text-gray-700 mb-2">Domain</label>
                        <input type="text" name="custom_domain" id="custom_domain" value="{{ old('custom_domain', $organization->custom_domain) }}" placeholder="learn.yourschool.com" autocapitalize="off" spellcheck="false"
                            class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition duration-150 font-mono @error('custom_domain') border-red-500 @enderror">
                        @error('custom_domain') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                        @if($organization->custom_domain)
                            <p class="mt-2 text-sm">
                                @if($organization->custom_domain_verified_at)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Working</span>
                                    <span class="text-gray-500">last visited {{ $organization->custom_domain_verified_at->diffForHumans() }}</span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">Waiting</span>
                                    <span class="text-gray-500">Not reached yet. Open <a href="http://{{ $organization->custom_domain }}/login" target="_blank" rel="noopener" class="text-primary-700 underline">{{ $organization->custom_domain }}</a> once the DNS record is in place.</span>
                                @endif
                            </p>
                        @endif
                    </div>
                    <div class="rounded-lg bg-gray-50 border border-gray-200 p-4 text-sm text-gray-700 space-y-2">
                        <p class="font-medium text-gray-900">How to set it up</p>
                        <ol class="list-decimal pl-5 space-y-1">
                            @if(filter_var($appHost, FILTER_VALIDATE_IP))
                            <li>At your domain provider, add an <strong>A</strong> record for your subdomain pointing to <code class="font-mono">{{ $appHost }}</code>.</li>
                            @else
                            <li>At your domain provider, add a <strong>CNAME</strong> record for your subdomain pointing to <code class="font-mono">{{ $appHost }}</code>.</li>
                            @endif
                            <li>Ask your platform administrator to add the domain to the web server and its SSL certificate.</li>
                            <li>Enter the domain here and save. It shows <em>Working</em> after the first visit.</li>
                        </ol>
                        <p class="text-xs text-gray-500">Only members of your organization can sign in on this domain. The main address keeps working too.</p>
                    </div>
                </div>
            </div>

            <!-- License Information (Read-only) -->
            <div class="pt-8 border-t border-gray-200">
                <div class="flex items-center mb-6">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-primary-100 rounded-lg flex items-center justify-center">
                            <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900">License Information</h3>
                        <p class="text-sm text-gray-500">Your organization's license details</p>
                    </div>
                </div>

                <div class="bg-gray-50 rounded-lg p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-700">License Key</span>
                        <span class="font-mono text-sm bg-white px-3 py-2 rounded border border-gray-200">{{ $organization->license_key }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-700">Status</span>
                        <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $organization->status === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                            {{ ucfirst($organization->status) }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-700">Organization Slug</span>
                        <span class="font-mono text-sm text-gray-600">{{ $organization->slug }}</span>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center justify-end pt-8 border-t border-gray-200">
                <button type="submit"
                    class="inline-flex items-center px-6 py-3 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition duration-150">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                    Save Settings
                </button>
            </div>
        </form>
    </div>

    <!-- Send Test Email (separate form so it doesn't save other settings) -->
    <div class="bg-white shadow-sm rounded-lg p-6 sm:p-8 mt-6">
        <h3 class="text-lg font-semibold text-gray-900">Send a Test Email</h3>
        <p class="text-sm text-gray-500 mt-1">
            Save your SMTP settings first, then send a test message to check they work.
            @unless($organization->hasCustomMailer())
                No SMTP host is set yet, so the platform's default mail settings will be used.
            @endunless
        </p>
        <form action="{{ route('admin.settings.test-email') }}" method="POST" class="mt-4 flex flex-col sm:flex-row gap-3">
            @csrf
            <input type="email" name="test_email" required placeholder="you@example.com"
                value="{{ old('test_email', auth()->user()->email) }}"
                class="flex-1 px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 @error('test_email') border-red-500 @enderror">
            <button type="submit"
                class="inline-flex items-center justify-center px-6 py-3 rounded-lg text-sm font-medium text-white bg-mahogany-700 hover:bg-mahogany-800 transition duration-150">
                Send Test Email
            </button>
        </form>
        @error('test_email') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>
</div>
@endsection
