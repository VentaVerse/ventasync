{{-- A row of pills on a channel's order queue: the statuses (with the queue's other list, such as
     Returns and refunds, on the right), a stage's steps, or the couriers. links: label, count, url,
     current, alarm. size: status for the order statuses, step for the larger step and courier rows. --}}
@props(['links' => [], 'label', 'lead' => null, 'size' => 'status', 'asideUrl' => null, 'asideLabel' => null])
@php $pillsEnd = trim((string) $slot) !== ''; @endphp
@if($links !== [] || $asideUrl || $pillsEnd)
    <div {{ $attributes->class(['fqt-row', 'fqt-row--' . $size]) }}>
        @if($links !== [])
            <nav class="fqt-pills fqt-pills--{{ $size }}" aria-label="{{ $label }}">
                @if($lead !== null)<span class="fqt-pills__lead">{{ $lead }}</span>@endif
                @foreach($links as $link)
                    <a href="{{ $link['url'] }}" @class(['fqt-pill', 'is-alarm' => ! empty($link['alarm'])]) @if(! empty($link['current'])) aria-current="true" @endif>
                        @if(! empty($link['alarm']))<x-ui.icon name="alert" />@endif<span>{{ $link['label'] }}</span>@if(($link['count'] ?? null) !== null)<span @class(['fqt-pill__n', 'mono', 'is-bad' => ! empty($link['alarm']) && (int) $link['count'] > 0, 'is-zero' => (int) $link['count'] === 0])>{{ number_format((int) $link['count']) }}</span>@endif
                    </a>
                @endforeach
            </nav>
        @endif
        @if($asideUrl)
            <a class="fqt-aside" href="{{ $asideUrl }}">{{ $asideLabel }}<x-ui.icon name="chevron-right" /></a>
        @endif
        @if($pillsEnd)
            <div class="fqt-row__end">{{ $slot }}</div>
        @endif
    </div>
@endif
