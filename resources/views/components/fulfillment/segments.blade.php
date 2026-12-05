@props(['links' => [], 'label', 'lead' => null])
@if($links !== [])
    <nav {{ $attributes->class('seg fq-seg') }} aria-label="{{ $label }}">
        @if($lead !== null)<span class="fq-seg__lead">{{ $lead }}</span>@endif
        @foreach($links as $link)
            <a href="{{ $link['url'] }}" @class(['seg__opt', 'fq-seg__alarm' => ! empty($link['alarm'])]) @if(! empty($link['current'])) aria-current="true" @endif>
                @if(! empty($link['alarm']))<x-ui.icon name="alert" />@endif<span>{{ $link['label'] }}</span>@if(($link['count'] ?? null) !== null)<span @class(['seg__count', 'seg__count--bad' => ! empty($link['alarm']), 'is-zero' => (int) $link['count'] === 0])>{{ number_format((int) $link['count']) }}</span>@endif
            </a>
        @endforeach
    </nav>
@endif
