@php
    $headline = \App\Support\ChannelWords::headline($channel, (string) $raw);
    $lapsed = $headline !== null && str_contains($headline, 'sign-in has lapsed');
    $kit = (bool) ($kit ?? false);
    $actClass = $kit ? 'btn btn--secondary btn--row ch-answer__act' : 'x-btn x-btn--secondary x-btn--sm fm-note__act';
@endphp
@if($headline)
    {{ $headline }}
    @if(($settingsRoute ?? null) && $lapsed)
        <a class="{{ $actClass }}" href="{{ route($settingsRoute) }}">Reconnect {{ $channel }}</a>
    @endif
    <details class="{{ $kit ? 'ch-answer__more' : 'fm-note__more' }}">
        <summary>What {{ $channel }} said</summary>
        <span>{{ $raw }}</span>
    </details>
@else
    {{ $raw }}
    @if($settingsRoute ?? null)
        <a class="{{ $actClass }}" href="{{ route($settingsRoute) }}">Open {{ $channel }} settings</a>
    @endif
@endif
