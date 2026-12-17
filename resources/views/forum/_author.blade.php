@php
    $roleLabel = match ($user->role ?? null) { 'teacher' => 'Teacher', 'org_admin' => 'Admin', default => null };
@endphp
<span class="font-semibold text-gray-900">{{ $user->name ?? 'Deleted user' }}</span>
@if($roleLabel)<span class="ml-1 px-1.5 py-0.5 rounded text-[11px] font-semibold bg-mahogany-100 text-mahogany-800 align-middle">{{ $roleLabel }}</span>@endif
