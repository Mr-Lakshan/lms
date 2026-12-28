@extends('layouts.orgadmin')

@section('title', 'Staff roles')

@section('content')
@php
    $perms = \App\Support\StaffPermissions::PERMISSIONS;
    $field = 'block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
@endphp
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.users.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Users</a>
        <h2 class="mt-2 text-3xl font-bold text-gray-900">Staff roles</h2>
        <p class="mt-2 text-sm text-gray-600">Choose what teachers may do. Every teacher uses the <strong>Teacher</strong> role unless you give them another one on their user page. Administrators can always do everything.</p>
    </div>

    {{-- One card per role (the built-in Teacher role first) --}}
    @foreach($roles->prepend($default) as $role)
    @php $people = $members->get($role->id, collect()); @endphp
    <form id="role-{{ $role->id }}" method="POST" action="{{ route('admin.roles.update', $role) }}" class="scroll-mt-6 bg-white rounded-lg shadow-sm border border-gray-200">
        @csrf @method('PUT')
        <div class="p-5 border-b border-gray-100 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                @if($role->is_default)
                    <h3 class="text-lg font-semibold text-gray-900">Teacher <span class="ml-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 align-middle">built-in</span></h3>
                    <p class="text-sm text-gray-500">For every teacher without another role.</p>
                @else
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Name</label>
                            <input type="text" name="name" value="{{ $role->name }}" maxlength="60" required class="{{ $field }}">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                            <input type="text" name="description" value="{{ $role->description }}" maxlength="255" class="{{ $field }}" placeholder="What this role is for">
                        </div>
                    </div>
                @endif
            </div>
            <p class="text-sm text-gray-600">
                {{ $people->count() }} {{ Str::plural('teacher', $people->count()) }}@if($people->isNotEmpty()): {{ $people->take(4)->pluck('name')->implode(', ') }}{{ $people->count() > 4 ? ' and ' . ($people->count() - 4) . ' more' : '' }}@endif
            </p>
        </div>
        <div class="p-5 grid sm:grid-cols-2 gap-x-6 gap-y-3">
            @foreach($perms as $key => [$label, $desc])
            <label class="flex items-start gap-3">
                <input type="checkbox" name="permissions[]" value="{{ $key }}" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked($role->allows($key))>
                <span><span class="block text-sm font-medium text-gray-900">{{ $label }}</span><span class="block text-xs text-gray-500">{{ $desc }}</span></span>
            </label>
            @endforeach
        </div>
        <div class="px-5 py-3 bg-gray-50 rounded-b-lg flex items-center justify-between gap-3">
            @if($role->is_default)
                <span class="text-xs text-gray-500">Out of the box, teachers can do what they could before roles existed.</span>
            @else
                <button type="submit" form="delete-role-{{ $role->id }}" class="text-sm text-red-600 hover:text-red-800">Delete role</button>
            @endif
            <button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700">Save</button>
        </div>
    </form>
    @unless($role->is_default)
    <form id="delete-role-{{ $role->id }}" method="POST" action="{{ route('admin.roles.destroy', $role) }}" class="hidden"
          onsubmit="return confirm('Delete the role {{ addslashes($role->name) }}? Its teachers will use the Teacher role.')">@csrf @method('DELETE')</form>
    @endunless
    @endforeach

    {{-- New role --}}
    <form method="POST" action="{{ route('admin.roles.store') }}" class="bg-white rounded-lg shadow-sm border border-dashed border-gray-300" x-data="{ open: @js($errors->any()) }">
        @csrf
        <button type="button" @click="open = !open" class="w-full p-5 text-left flex items-center justify-between">
            <span><span class="block text-lg font-semibold text-gray-900">New role</span><span class="block text-sm text-gray-500">For example "Coordinator" (manages all courses and enrolls students) or "Assistant" (grades only).</span></span>
            <span class="text-primary-600 text-sm font-medium" x-text="open ? 'Close' : 'Add'"></span>
        </button>
        <div x-show="open" x-cloak class="px-5 pb-5 space-y-4">
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label for="new-name" class="block text-xs font-medium text-gray-500 mb-1">Name</label>
                    <input id="new-name" type="text" name="name" value="{{ old('name') }}" maxlength="60" class="{{ $field }}">
                    @error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="new-description" class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                    <input id="new-description" type="text" name="description" value="{{ old('description') }}" maxlength="255" class="{{ $field }}">
                </div>
            </div>
            <div class="grid sm:grid-cols-2 gap-x-6 gap-y-3">
                @foreach($perms as $key => [$label, $desc, $on])
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="permissions[]" value="{{ $key }}" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked(in_array($key, old('permissions', \App\Support\StaffPermissions::defaults())))>
                    <span><span class="block text-sm font-medium text-gray-900">{{ $label }}</span><span class="block text-xs text-gray-500">{{ $desc }}</span></span>
                </label>
                @endforeach
            </div>
            <div class="flex justify-end"><button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700">Create role</button></div>
        </div>
    </form>
</div>
@endsection
