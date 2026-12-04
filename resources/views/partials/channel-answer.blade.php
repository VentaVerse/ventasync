@php
    $headline = \App\Support\ChannelWords::headline($channel, (string) $raw);
    $lapsed = $headline !== null && str_contains($headline, 'sign-in has lapsed');
    $actClass = 'btn btn--secondary btn--row ch-answer__act';
@endphp
@if($headline)
    {{ $headline }}
    @if(($settingsRoute ?? null) && $lapsed)
        <a class="{{ $actClass }}" href="{{ route($settingsRoute) }}">Reconnect {{ $channel }}</a>
    @endif
    <details class="ch-answer__more">
        <summary>What {{ $channel }} said</summary>
        <span>{{ $raw }}</span>
    </details>
@else
    {{ $raw }}
    @if($settingsRoute ?? null)
        <a class="{{ $actClass }}" href="{{ route($settingsRoute) }}">Open {{ $channel }} settings</a>
    @endif
@endif
