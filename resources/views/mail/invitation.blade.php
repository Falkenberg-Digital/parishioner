{!! __('mail.invitation.greeting', ['name' => $name]) !!}

{!! __('mail.invitation.invited', ['host' => $host]) !!}

{!! trans_choice('mail.invitation.link', $days, ['days' => $days]) !!}

{!! $link !!}

{!! __('mail.invitation.unexpected') !!}
