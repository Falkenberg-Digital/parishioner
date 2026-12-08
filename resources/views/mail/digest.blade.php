{!! __('mail.digest.intro', ['host' => $host]) !!}
@foreach ($groups as $group)

== {!! $group['title'] ?? __('notices.unavailable') !!} ==
@foreach ($group['notices'] as $notice)
- {!! $notice['at'] !!}: {!! $notice['summary'] !!}
@foreach ($notice['lines'] as $line)
  {!! $line !!}
@endforeach
@endforeach
@endforeach

{!! __('mail.digest.inbox') !!}
{!! $inbox !!}

{!! __('mail.digest.settings') !!}
