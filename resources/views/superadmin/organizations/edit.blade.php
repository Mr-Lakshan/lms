@extends('layouts.superadmin')

@section('title', 'Edit Organization')

@section('content')
<div class="max-w-3xl mx-auto">
    <!-- Page Header -->
    <div class="mb-6">
        <div class="flex items-center space-x-2 text-sm text-gray-500 mb-2">
            <a href="{{ route('superadmin.organizations.index') }}" class="hover:text-gray-700">Organizations</a>
            <span>/</span>
            <span class="text-gray-900">Edit</span>
        </div>
        <h2 class="text-2xl font-bold text-gray-800">Edit Organization</h2>
        <p class="mt-1 text-sm text-gray-600">Update organization details</p>
    </div>

    <!-- Form -->
    <div class="bg-white shadow-sm sm:rounded-lg">
        <form action="{{ route('superadmin.organizations.update', $organization) }}" method="POST"
            class="p-6 space-y-6">
            @csrf
            @method('PUT')

            <!-- Organization Name -->
            <div>
                <label for="name" class="block text-sm font-medium text-gray-700">Organization Name <span
                        class="text-red-500">*</span></label>
                <input type="text" name="name" id="name" value="{{ old('name', $organization->name) }}" required
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-600 focus:ring-primary-600 @error('name') border-red-500 @enderror">
                @error('name')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <!-- Email -->
            <div>
                <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
                <input type="email" name="email" id="email" value="{{ old('email', $organization->email) }}"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-600 focus:ring-primary-600 @error('email') border-red-500 @enderror">
                @error('email')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <!-- Phone -->
            <div>
                <label for="phone" class="block text-sm font-medium text-gray-700">Phone</label>
                <input type="text" name="phone" id="phone" value="{{ old('phone', $organization->phone) }}"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-600 focus:ring-primary-600 @error('phone') border-red-500 @enderror">
                @error('phone')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <!-- Address -->
            <div>
                <label for="address" class="block text-sm font-medium text-gray-700">Address</label>
                <textarea name="address" id="address" rows="3"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-600 focus:ring-primary-600 @error('address') border-red-500 @enderror">{{ old('address', $organization->address) }}</textarea>
                @error('address')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <!-- Status -->
            <div>
                <label for="status" class="block text-sm font-medium text-gray-700">Status <span
                        class="text-red-500">*</span></label>
                <select name="status" id="status" required
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-600 focus:ring-primary-600 @error('status') border-red-500 @enderror">
                    <option value="active" {{ old('status', $organization->status) === 'active' ? 'selected' : ''
                        }}>Active</option>
                    <option value="inactive" {{ old('status', $organization->status) === 'inactive' ? 'selected' : ''
                        }}>Inactive</option>
                    <option value="suspended" {{ old('status', $organization->status) === 'suspended' ? 'selected' : ''
                        }}>Suspended</option>
                </select>
                @error('status')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <!-- Read-only Info -->
            <div class="bg-gray-50 rounded-md p-4 space-y-3">
                <h4 class="text-sm font-medium text-gray-900">System Information</h4>

                <div class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <span class="text-gray-500">Slug:</span>
                        <span class="ml-2 font-medium text-gray-900">{{ $organization->slug }}</span>
                    </div>
                    <div>
                        <span class="text-gray-500">Created:</span>
                        <span class="ml-2 font-medium text-gray-900">{{ \App\Support\Regional::format($organization->created_at, 'M d, Y')
                            }}</span>
                    </div>
                </div>

                <div>
                    <span class="text-gray-500 text-sm">License Key:</span>
                    <div class="mt-1 font-mono text-xs bg-white px-3 py-2 rounded border border-gray-200">
                        {{ $organization->license_key }}
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center justify-end space-x-3 pt-4 border-t border-gray-200">
                <a href="{{ route('superadmin.organizations.index') }}"
                    class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-600">
                    Cancel
                </a>
                <button type="submit"
                    class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-mahogany-950 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-600">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                    Update Organization
                </button>
    
            </div>
        </form>
    </div>
</div>
@endsection