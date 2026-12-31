{{-- Cookie notice (Phase 14.1, GDPR). Only essential cookies are used, so this informs; it doesn't ask. --}}
@unless(request()->cookie('lms_cookies_ok'))
@php $cookiePolicy = \App\Http\Controllers\Security\PrivacyController::policyUrl(auth()->user()); @endphp
<div id="lms-cookie-notice" role="region" aria-label="{{ __('Cookie notice') }}" class="fixed bottom-4 left-4 right-4 sm:right-auto sm:max-w-md z-50 bg-gray-900 text-white text-sm rounded-lg shadow-lg p-4 flex items-start gap-3 print:hidden">
    <p class="flex-1">
        {{ __('We only use the cookies needed to keep you signed in and secure. No advertising or tracking cookies.') }}
        @if($cookiePolicy)<a href="{{ $cookiePolicy }}" target="_blank" rel="noopener" class="underline hover:no-underline">{{ __('Privacy policy') }}</a>@endif
    </p>
    <button type="button" class="shrink-0 px-3 py-1 rounded bg-white text-gray-900 font-semibold hover:bg-gray-100"
        onclick="document.cookie = 'lms_cookies_ok=1; max-age=31536000; path=/; SameSite=Lax'; document.getElementById('lms-cookie-notice').remove(); document.body.style.paddingBottom = '';">{{ __('OK') }}</button>
</div>
{{-- Phase 15: room under the page so the notice never covers buttons at the bottom (found by the phone tests). --}}
<script>
    (function () {
        var notice = document.getElementById('lms-cookie-notice');
        if (!notice) return;
        var pad = function () { if (document.getElementById('lms-cookie-notice')) document.body.style.paddingBottom = (notice.offsetHeight + 24) + 'px'; };
        pad();
        window.addEventListener('resize', pad);
    })();
</script>
@endunless
