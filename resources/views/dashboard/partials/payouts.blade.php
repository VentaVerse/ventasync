@php
    $peso = \App\Support\Money::symbolFor('PHP');
    $poPeso = fn (?float $v) => $v === null ? '-' : (($v < 0 ? '−' : '') . $peso . number_format(abs($v), 2));
    $mayReport = Route::has('ext.reports.payouts') && (auth()->user()?->hasPermission('view_reports/report') ?? false);
@endphp
<section class="sheet card" aria-labelledby="dash-payouts-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="dash-payouts-title">Payouts</h2>
        @if ($mayReport)
            <div class="sheet__tools"><a class="link" href="{{ route('ext.reports.payouts') }}">Payouts report</a></div>
        @endif
    </div>
    @foreach ($cards as $card)
        @php
            $poBal = $card['balance'];
            $poSum = $card['summary'];
            $poFacts = array_slice($poBal['facts'] ?? [], 0, 2);
        @endphp
        <div class="kv-block" aria-label="{{ $card['channel']->name }} · {{ $card['storeName'] }} payouts">
            <div class="kv-block__head">
                <a class="kv-block__name link" href="{{ $card['url'] }}">{{ $card['channel']->name }} · {{ $card['storeName'] }}</a>
                @if ($poBal && ($poBal['ok'] ?? false))
                    <span class="mono">{{ $poPeso($poBal['lead']['amount']) }}</span>
                @endif
            </div>
            @if ($poBal && ($poBal['ok'] ?? false))
                <p class="kv-block__note">{{ $poBal['lead']['label'] }}</p>
                <div class="kvs">
                    @foreach ($poFacts as $fact)
                        <div class="kv">
                            <span>{{ $fact['label'] }}@if (! empty($fact['sub']))<small>{{ $fact['sub'] }}</small>@endif</span>
                            <span class="mono">{{ array_key_exists('text', $fact) ? $fact['text'] : $poPeso($fact['amount']) }}</span>
                        </div>
                    @endforeach
                </div>
                @if (! empty($poBal['note']))<p class="kv-block__note">{{ $poBal['note'] }}</p>@endif
            @elseif ($poBal)
                <p class="kv-block__note">{{ $card['channel']->name }} did not answer. Nothing is guessed, so no balance is shown.</p>
            @else
                <p class="kv-block__note">Reading the balance from {{ $card['channel']->name }}. It shows on your next look.</p>
            @endif
            @if ($poSum && $poSum['not_paid_count'] > 0)
                <a class="kv dpay__bad" href="{{ $card['url'] }}">
                    <span>Not paid</span>
                    <span><span class="mono">{{ $poPeso($poSum['not_paid']) }}</span> · {{ $poSum['not_paid_count'] === 1 ? '1 order' : $poSum['not_paid_count'] . ' orders' }}</span>
                </a>
            @elseif ($poSum)
                <p class="kv-block__note dpay__good"><x-ui.icon name="check" />Every order paid or on time</p>
            @endif
        </div>
    @endforeach
</section>
