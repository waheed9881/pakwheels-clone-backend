Hi {{ $candidateName }},

You've been invited to complete registration on {{ config('app.name', 'BanglarChaka') }}.

Register here (use the same email address this message was sent to):
{{ $registerUrl }}

@if(! empty($scheduledAt))
Interview slot (reference): {{ $scheduledAt }}
@endif

If you already have an account, you can ignore this email.
