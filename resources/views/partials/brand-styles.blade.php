{{--
    Applies the organization's brand colours and font (Settings → Branding) on top of the
    default Tailwind palette. Renders nothing when the defaults are in use.
--}}
@php
    $brandOrg = $organization ?? auth()->user()?->organization ?? ($domainOrganization ?? null);
    $fonts = config('lms.fonts', []);
    $brandFont = $brandOrg && $brandOrg->font_family && $brandOrg->font_family !== 'figtree' ? ($fonts[$brandOrg->font_family] ?? null) : null;
    $hex = '/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/';
    $brandPrimary = $brandOrg && preg_match($hex, (string) $brandOrg->primary_color) ? $brandOrg->primary_color : null;
    $brandSecondary = $brandOrg && preg_match($hex, (string) $brandOrg->secondary_color) ? $brandOrg->secondary_color : null;
@endphp
@if($brandFont)
<link href="https://fonts.bunny.net/css?family={{ \Illuminate\Support\Str::slug($brandFont['family']) }}:{{ $brandFont['weights'] }}&display=swap" rel="stylesheet" />
<style>
    body, .font-sans { font-family: '{{ $brandFont['family'] }}', {{ ! empty($brandFont['serif']) ? 'ui-serif, Georgia, serif' : 'ui-sans-serif, system-ui, sans-serif' }} !important; }
</style>
@endif
@if($brandPrimary || $brandSecondary)
<style>
    :root {
        --brand-primary: {{ $brandPrimary ?? '#7E513B' }};
        --brand-secondary: {{ $brandSecondary ?? '#B08470' }};
        --brand-primary-dark: color-mix(in srgb, var(--brand-primary) 82%, black);
        --brand-primary-soft: color-mix(in srgb, var(--brand-primary) 10%, white);
        --brand-primary-softer: color-mix(in srgb, var(--brand-primary) 18%, white);
    }
    @if($brandPrimary)
    .bg-primary-600, .bg-primary-700 { background-color: var(--brand-primary) !important; }
    .hover\:bg-primary-700:hover, .hover\:bg-primary-800:hover, .hover\:bg-mahogany-950:hover { background-color: var(--brand-primary-dark) !important; }
    .bg-primary-50 { background-color: var(--brand-primary-soft) !important; }
    .bg-primary-100, .hover\:bg-primary-100:hover { background-color: var(--brand-primary-softer) !important; }
    .text-primary-600, .text-primary-700, .text-primary-800, .hover\:text-primary-600:hover { color: var(--brand-primary) !important; }
    .border-primary-500, .border-primary-600 { border-color: var(--brand-primary) !important; }
    .focus\:ring-primary-500:focus, .focus\:ring-primary-600:focus { --tw-ring-color: var(--brand-primary) !important; }
    .from-primary-600 { --tw-gradient-from: var(--brand-primary) !important; --tw-gradient-stops: var(--tw-gradient-from), var(--tw-gradient-to) !important; }
    @endif
    @if($brandSecondary)
    .bg-primary-500, .bg-mahogany-600, .bg-mahogany-700 { background-color: var(--brand-secondary) !important; }
    .to-mahogany-600, .to-mahogany-700 { --tw-gradient-to: var(--brand-secondary) !important; }
    .text-mahogany-600, .text-mahogany-700 { color: var(--brand-secondary) !important; }
    @endif
</style>
@endif
