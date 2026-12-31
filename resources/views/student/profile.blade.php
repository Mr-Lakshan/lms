@extends('layouts.student')

@section('title', 'My Profile')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-gray-900">My Profile</h2>
        <p class="mt-2 text-sm text-gray-600">Your details, password and learning statistics.</p>
    </div>

    <!-- Learning statistics -->
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-7 gap-4">
        @foreach([
            ['Courses', $stats['courses_enrolled']],
            ['Completed', $stats['courses_completed']],
            ['Lessons done', $stats['lessons_completed']],
            ['Time learning', $stats['time_spent']],
            ['Quizzes taken', $stats['quizzes_taken']],
            ['Quizzes passed', $stats['quizzes_passed']],
            ['Avg score', $stats['average_score'] . '%'],
        ] as [$label, $value])
        <div class="bg-white rounded-lg shadow-sm p-4">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-xl font-semibold text-gray-900">{{ $value }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Profile form -->
        <div class="lg:col-span-2 bg-white rounded-lg shadow-sm p-6" x-data="{ preview: null }">
            <h3 class="text-lg font-semibold text-gray-900">Profile information</h3>
            <form method="POST" action="{{ route('student.profile.update') }}" enctype="multipart/form-data" class="mt-5 space-y-5">
                @csrf
                @method('PATCH')

                <div class="flex items-center gap-5">
                    <div class="h-20 w-20 rounded-full overflow-hidden bg-primary-500 flex items-center justify-center flex-shrink-0">
                        <template x-if="preview"><img loading="lazy" decoding="async" :src="preview" alt="" class="h-full w-full object-cover"></template>
                        <template x-if="!preview">
                            @if($user->avatar_url)
                                <img loading="lazy" decoding="async" src="{{ $user->avatar_url }}" alt="" class="h-full w-full object-cover">
                            @else
                                <span class="text-white text-xl font-semibold">{{ $user->initials }}</span>
                            @endif
                        </template>
                    </div>
                    <div class="space-y-2">
                        <label class="inline-flex px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Choose photo
                            <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp" class="hidden"
                                @change="const f = $event.target.files[0]; preview = f ? URL.createObjectURL(f) : null">
                        </label>
                        <p class="text-xs text-gray-500">JPG, PNG or WebP, up to {{ round(config('lms.uploads.max_kb.avatar') / 1024) }} MB.</p>
                        @if($user->avatar)
                        <label class="flex items-center text-xs text-gray-600">
                            <input type="checkbox" name="remove_avatar" value="1" class="rounded border-gray-300 text-primary-600 mr-2"> Remove current photo
                        </label>
                        @endif
                        @error('avatar') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                        <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                            class="block w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 @error('name') border-red-500 @enderror">
                        @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                        <input id="phone" name="phone" type="text" value="{{ old('phone', $user->phone) }}"
                            class="block w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                        @error('phone') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required
                            class="block w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 @error('email') border-red-500 @enderror">
                        @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-2.5 bg-primary-600 text-white rounded-lg font-medium hover:bg-primary-700">Save changes</button>
                </div>
            </form>
        </div>

        <!-- Password -->
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h3 class="text-lg font-semibold text-gray-900">Change password</h3>
            <form method="POST" action="{{ route('student.profile.password') }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Current password</label>
                    <input name="current_password" type="password" autocomplete="current-password"
                        class="block w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    @error('current_password', 'password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">New password</label>
                    <input name="password" type="password" autocomplete="new-password"
                        class="block w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    @error('password', 'password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Confirm new password</label>
                    <input name="password_confirmation" type="password" autocomplete="new-password"
                        class="block w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                </div>
                <button type="submit" class="w-full px-5 py-2.5 bg-gray-800 text-white rounded-lg font-medium hover:bg-gray-900">Update password</button>
            </form>
        </div>
    </div>

    <!-- Two-factor sign-in -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        @include('partials.two-factor-status')
    </div>

    <!-- Language & region -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        @include('partials.regional-preferences-form')
    </div>

    <!-- Certificates -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <h3 class="text-lg font-semibold text-gray-900">Certificates</h3>
        @if($certificates->isEmpty())
            <p class="mt-3 text-sm text-gray-500">Complete a course to earn a certificate.</p>
        @else
        <div class="mt-4 divide-y divide-gray-100">
            @foreach($certificates as $certificate)
            <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <p class="font-medium text-gray-900">{{ $certificate->course_title }}</p>
                    <p class="text-xs text-gray-500">{{ \App\Support\Regional::format($certificate->issued_at, 'M j, Y') }} · {{ $certificate->certificate_number }}</p>
                </div>
                <div class="flex gap-3 text-sm">
                    <a href="{{ route('student.certificates.show', $certificate) }}" class="text-primary-600 hover:underline">View</a>
                    <a href="{{ route('student.certificates.download', $certificate) }}" class="text-primary-600 hover:underline">Download PDF</a>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>
@endsection
