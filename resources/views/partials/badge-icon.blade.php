{{-- Round emoji badge. $badge, optional $size ('lg'|'md'|'sm'), $locked --}}
@php
    $sizeClasses = ['lg' => 'w-16 h-16 text-3xl', 'md' => 'w-12 h-12 text-2xl', 'sm' => 'w-9 h-9 text-lg'][$size ?? 'md'];
@endphp
<span class="{{ $sizeClasses }} inline-flex items-center justify-center rounded-full ring-2 shrink-0 {{ ($locked ?? false) ? 'bg-gray-100 ring-gray-200 grayscale opacity-50' : $badge->colorClasses() }}" aria-hidden="true">{{ $badge->icon }}</span>
