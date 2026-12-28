{{-- Staff role select (Phase 14.1): only for teachers. $staffRoles, $current (selected id or null). --}}
<div x-data="{ role: '' }" x-init="const r = document.getElementById('role'); role = r.value; r.addEventListener('change', e => role = e.target.value)" x-show="role === 'teacher'" x-cloak class="mt-6">
    <label for="staff_role_id" class="block text-sm font-medium text-gray-700 mb-2">Staff role</label>
    <select name="staff_role_id" id="staff_role_id" class="block w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
        <option value="">Teacher (default)</option>
        @foreach($staffRoles as $staffRole)
            <option value="{{ $staffRole->id }}" @selected((string) old('staff_role_id', $current) === (string) $staffRole->id)>{{ $staffRole->name }}</option>
        @endforeach
    </select>
    <p class="mt-1 text-xs text-gray-500">What this teacher may do. <a href="{{ route('admin.roles.index') }}" class="text-primary-600 hover:underline">Manage staff roles</a></p>
    @error('staff_role_id')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
</div>
