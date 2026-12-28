Hi {{ strtok($user->name, ' ') }},

Your sign-in code is: {{ $code }}

It works once and expires in {{ $minutes }} minutes.

If you didn't just try to sign in, someone may know your password. Change it now: {{ route('password.request') }}

--
{{ $user->organization->name ?? config('app.name') }}
