Hi {{ strtok($recipient->name, ' ') }},

{{ $notification->title() }}

@foreach($lines as $line)
{{ $line }}

@endforeach
{{ $notification->actionText() }}: {{ $notification->url() }}

--
{{ $recipient->organization->name ?? config('app.name') }}
You can choose which emails you get here: {{ route('notifications.preferences') }}
@if(config('lms.support_email'))
Need help? {{ config('lms.support_email') }}
@endif
