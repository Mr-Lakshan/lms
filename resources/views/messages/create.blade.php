@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'New message')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('messages.index') }}" class="hover:text-primary-600">Messages</a>
        <span class="mx-2">/</span>
        <span class="text-gray-700 font-medium">New message</span>
    </nav>

    <form method="POST" action="{{ route('messages.store') }}" class="bg-white rounded-lg shadow-sm p-6 space-y-5"
        x-data="{ to: @js((string) old('to', $selectedTo ?? '')) }">
        @csrf
        <h2 class="text-2xl font-bold text-gray-900">New message</h2>

        @php $hasPeople = collect($groups)->flatten()->isNotEmpty(); @endphp
        @if(! $hasPeople && $courses->isEmpty())
            <p class="text-sm text-gray-600 bg-gray-50 border border-gray-200 rounded-lg p-4">
                There's nobody you can message yet. {{ auth()->user()->isStudent() ? 'Enroll in a course to message its teacher.' : '' }}
            </p>
        @else
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">To</label>
            <select name="to" x-model="to" required class="block w-full pl-3 pr-10 py-2.5 border border-gray-300 rounded-lg text-sm @error('to') border-red-500 @enderror">
                <option value="">Choose a person…</option>
                @if($courses->isNotEmpty())
                    <option value="all">All students of a course</option>
                @endif
                @foreach($groups as $label => $people)
                    <optgroup label="{{ $label }}">
                        @foreach($people as $person)
                            <option value="{{ $person->id }}">{{ $person->name }} ({{ $person->email }})</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            @error('to') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>

        @if($courses->isNotEmpty())
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Course <span class="text-gray-400" x-show="to !== 'all'">(optional)</span></label>
            <select name="course_id" class="block w-full pl-3 pr-10 py-2.5 border border-gray-300 rounded-lg text-sm">
                <option value="">No specific course</option>
                @foreach($courses as $c)
                    <option value="{{ $c->id }}" @selected((int) old('course_id', $selectedCourse) === $c->id)>{{ $c->title }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500" x-show="to === 'all'">Each student gets the message privately; replies come back only to you.</p>
        </div>
        @endif

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Subject <span class="text-gray-400">(optional)</span></label>
            <input type="text" name="subject" value="{{ old('subject') }}" maxlength="255" class="block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Message</label>
            <textarea name="body" rows="7" required class="block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm @error('body') border-red-500 @enderror">{{ old('body') }}</textarea>
            @error('body') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="flex justify-end gap-3">
            <a href="{{ route('messages.index') }}" class="px-5 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
            <button type="submit" class="px-6 py-2.5 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700">Send</button>
        </div>
        @endif
    </form>
</div>
@endsection
