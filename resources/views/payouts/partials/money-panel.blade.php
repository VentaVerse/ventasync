{{-- A store's payouts beside its workspace, as a kit sheet: the balance the marketplace last
     reported with its parts, then what is not paid yet, linked to the payouts report. --}}
@php
    $mpPeso = fn (?float $v) => $v === null ? '-' : (($v < 0 ? '−' : '').\App\Support\Money::symbolFor('PHP').number_format(abs($v), 2));
    $bal = $card['balance'];
    $sum = $card['summary'];
    $ok = $bal && ($bal['ok'] ?? false);
@endphp
<section class="sheet mp-panel" aria-labelledby="ws-payouts-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="ws-payouts-title">Payouts</h2>
        @if ($card['report_url'])
            <a class="link sheet__tools" href="{{ $card['report_url'] }}">Payouts report</a>
        @endif
    </div>
    @if ($ok)
        <div class="kv mp-panel__lead"><span>{{ $bal['lead']['label'] }}</span><span class="mono">{{ $mpPeso($bal['lead']['amount']) }}</span></div>
        <div class="kvs">
            @foreach ($bal['facts'] as $f)
                <div class="kv">
                    <span>{{ $f['label'] }}@if (! empty($f['sub']))<small>{{ $f['sub'] }}</small>@endif</span>
                    <span class="mono">{{ array_key_exists('text', $f) ? $f['text'] : $mpPeso($f['amount']) }}</span>
                </div>
            @endforeach
        </div>
        @if (! empty($bal['note']))<p class="note">{{ $bal['note'] }}</p>@endif
    @elseif ($bal)
        <p class="note">{{ $card['channel']->name }} did not answer, so no balance is shown.</p>
    @else
        <p class="note">Reading the balance from {{ $card['channel']->name }}. It shows on your next look.</p>
    @endif
    @if ($sum && $sum['not_paid_count'] > 0)
        <a class="kv mp-panel__due" href="{{ $card['unpaid_url'] ?? $card['url'] }}">
            <span><x-ui.icon name="alert" />{{ $sum['not_paid_count'] }} not paid</span>
            <span class="mono">{{ $mpPeso($sum['not_paid']) }}</span>
        </a>
    @elseif ($sum)
        <p class="note mp-panel__ok"><x-ui.icon name="check" />All paid or on time</p>
    @endif
</section>
