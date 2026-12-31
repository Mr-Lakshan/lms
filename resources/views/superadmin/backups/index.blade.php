@extends('layouts.superadmin')

@section('title', 'Backups')

@section('content')
@php
    $input = 'block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $size = fn ($b) => \App\Services\BackupService::humanSize((int) $b);
@endphp
<div class="max-w-5xl mx-auto space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Backups</h2>
            <p class="mt-2 text-sm text-gray-600">A zip with the whole database and all uploaded files, saved on this server in <code class="text-xs bg-gray-100 px-1 rounded">storage/app/backups</code>. Download them regularly and keep a copy somewhere else.</p>
        </div>
        <form method="POST" action="{{ route('superadmin.backups.run') }}">
            @csrf
            <button type="submit" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700" onclick="this.disabled=true; this.textContent='Backing up… (this can take a few minutes)'; this.form.submit();">Back up now</button>
        </form>
    </div>

    @if($lastResult)
        <p class="text-sm {{ $lastResult->action === 'backup.failed' ? 'text-red-700' : 'text-gray-600' }}">Last result: {{ $lastResult->description }} · @datetime($lastResult->created_at)</p>
    @endif

    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase">
                <tr><th class="px-4 py-3">Backup</th><th class="px-4 py-3">Made</th><th class="px-4 py-3">Size</th><th class="px-4 py-3 text-right">Actions</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($backups as $backup)
                <tr>
                    <td class="px-4 py-3 font-mono text-xs text-gray-800">{{ $backup['name'] }}</td>
                    <td class="px-4 py-3 text-gray-600">@datetime(\Illuminate\Support\Carbon::createFromTimestamp($backup['time']))</td>
                    <td class="px-4 py-3 text-gray-600">{{ $size($backup['size']) }}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <a href="{{ route('superadmin.backups.download', $backup['name']) }}" class="text-primary-700 hover:underline">Download</a>
                        <form method="POST" action="{{ route('superadmin.backups.destroy', $backup['name']) }}" class="inline ml-3" onsubmit="return confirm('Delete {{ $backup['name'] }}?')">
                            @csrf @method('DELETE')
                            <button class="text-red-600 hover:underline">Delete</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="px-4 py-10 text-center text-gray-500">No backups yet. The first nightly backup runs at 02:30, or click "Back up now".</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($freeSpace)<p class="px-4 py-2 text-xs text-gray-500 border-t border-gray-100">Free disk space on the server: {{ $size($freeSpace) }}</p>@endif
    </div>

    <form method="POST" action="{{ route('superadmin.backups.settings') }}" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 space-y-5">
        @csrf @method('PUT')
        <h3 class="text-lg font-semibold text-gray-900">Settings</h3>
        <label class="flex items-start gap-3">
            <input type="checkbox" name="backup_enabled" value="1" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked($enabled)>
            <span><span class="block text-sm font-medium text-gray-900">Back up every night (02:30)</span><span class="block text-xs text-gray-500">Needs the scheduler cron job, like the other daily tasks.</span></span>
        </label>
        <label class="flex items-start gap-3">
            <input type="checkbox" name="backup_files" value="1" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked($includeFiles)>
            <span><span class="block text-sm font-medium text-gray-900">Include uploaded files</span><span class="block text-xs text-gray-500">Course images, videos, documents, assignment files and logos. Turn off if videos make the backups too big.</span></span>
        </label>
        <div class="grid sm:grid-cols-2 gap-5">
            <div>
                <label for="backup_keep" class="block text-sm font-medium text-gray-700 mb-1">Keep the last</label>
                <div class="flex items-center gap-2"><input id="backup_keep" name="backup_keep" type="number" min="1" max="90" value="{{ old('backup_keep', $keep) }}" class="{{ $input }} w-24"><span class="text-sm text-gray-600">backups</span></div>
                @error('backup_keep')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="backup_password" class="block text-sm font-medium text-gray-700 mb-1">Zip password <span class="font-normal text-gray-400">(optional)</span></label>
                <input id="backup_password" name="backup_password" type="password" autocomplete="new-password" placeholder="{{ $hasPassword ? '•••••••• (saved, leave empty to keep)' : 'At least 8 characters' }}" class="{{ $input }}">
                @if($hasPassword)
                    <label class="mt-1 flex items-center gap-1.5 text-xs text-gray-600"><input type="checkbox" name="clear_backup_password" value="1" class="rounded border-gray-300"> Remove the password</label>
                @endif
                <p class="mt-1 text-xs text-gray-500">AES-256. Open the zip with 7-Zip, WinRAR or macOS Archive Utility. Keep the password safe: without it the backup can't be opened.</p>
                @error('backup_password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="flex justify-end"><button type="submit" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Save</button></div>
    </form>

    <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">
        <p class="font-medium text-gray-900">Restoring a backup</p>
        <ol class="mt-1 list-decimal list-inside space-y-0.5">
            <li>Unzip it (with the password, if you set one).</li>
            <li>Import <code class="text-xs bg-white px-1 rounded">database.sql</code> into an empty database (phpMyAdmin → Import, or <code class="text-xs bg-white px-1 rounded">mysql dbname &lt; database.sql</code>).</li>
            <li>Copy <code class="text-xs bg-white px-1 rounded">files/public</code> to <code class="text-xs bg-white px-1 rounded">storage/app/public</code> and <code class="text-xs bg-white px-1 rounded">files/private</code> to <code class="text-xs bg-white px-1 rounded">storage/app/private</code>.</li>
            <li>Use the same <code class="text-xs bg-white px-1 rounded">APP_KEY</code> in <code class="text-xs bg-white px-1 rounded">.env</code>: encrypted data (keys, phone numbers, two-factor) needs it.</li>
        </ol>
    </div>
</div>
@endsection
