@php
    $name = $user->name ?? 'Deleted user';
    $staff = in_array($user->role ?? null, ['teacher', 'org_admin'], true);
@endphp
<span class="{{ $size ?? 'w-9 h-9 text-sm' }} rounded-full flex items-center justify-center font-semibold shrink-0 {{ $staff ? 'bg-mahogany-100 text-mahogany-800' : 'bg-primary-100 text-primary-700' }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
