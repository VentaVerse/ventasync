@php
    $wsSymbol = \App\Support\Money::symbolFor(\App\Support\Money::defaultCode());
    $wsDelta = function (float $now, float $before): ?array {
        if ($before <= 0) {
            return null;
        }
        $pct = (int) round((($now - $before) / $before) * 100);

        return [($pct > 0 ? '+' : '') . $pct . '%', $pct < 0 ? 'down' : 'up', $pct < 0 ? 'bad' : 'good'];
    };
@endphp
<x-channel.page :title="\App\Support\StoreLabel::of($channelCard->name, $channelStoreLabel ?? null)" :line="$channelCard->tagline">
    @if($channelAction)
        <x-slot:actions>
            @if($channelState === 'setup')
                <x-ui.button variant="primary" :href="$channelAction['url']" target="_blank" rel="noopener">{{ $channelAction['label'] }}</x-ui.button>
            @else
                <x-ui.button :href="$channelAction['url']">{{ $channelAction['label'] }}</x-ui.button>
            @endif
        </x-slot:actions>
    @endif

    <div class="ch-ws">
        <div class="ch-ws__main">
            @if($channelTrend)
                @php
                    $tr = $channelTrend;
                    $revDelta = $wsDelta((float) $tr['totalRevenue'], (float) $tr['prevRevenue']);
                    $ordDelta = $wsDelta((float) $tr['totalOrders'], (float) $tr['prevOrders']);
                @endphp
                <div class="stats ch-ws__stats">
                    <x-ui.stat-tile label="Revenue" :value="\App\Support\Money::base($tr['totalRevenue'])"
                        :delta="$revDelta[0] ?? null" :direction="$revDelta[1] ?? null" :tone="$revDelta[2] ?? 'neutral'"
                        :note="$revDelta ? 'vs the 30 days before' : 'no prior sales'" />
                    <x-ui.stat-tile label="Orders" :value="number_format($tr['totalOrders'])"
                        :delta="$ordDelta[0] ?? null" :direction="$ordDelta[1] ?? null" :tone="$ordDelta[2] ?? 'neutral'"
                        :note="$ordDelta ? 'vs the 30 days before' : 'no prior orders'" />
                </div>

                <section class="sheet" aria-labelledby="ws-trend-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="ws-trend-title">Last 30 days</h2>
                        <div class="sheet__tools"><span class="sheet__meta">Compared with the 30 days before</span></div>
                    </div>
                    <x-ui.chart type="bar" caption="Revenue, last 30 days" :labels="$tr['labels']" :series="[['label' => 'Revenue', 'values' => $tr['revenue']]]" :prefix="$wsSymbol" :decimals="2" :height="200" />
                    <x-ui.chart type="bar" caption="Orders, last 30 days" :labels="$tr['labels']" :series="[['label' => 'Orders', 'values' => $tr['orders']]]" :height="120" />
                </section>
            @endif

            @if($channelBestSellers)
                <section class="sheet sheet--flush" aria-labelledby="ws-top-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="ws-top-title">Best sellers here</h2>
                        <div class="sheet__tools"><span class="sheet__meta">By revenue, last 30 days</span></div>
                    </div>
                    <div class="tscroll">
                        <table class="table table--phone-columns">
                            <caption class="sr-only">Best sellers here</caption>
                            <thead>
                                <tr>
                                    <th class="ch-ws__rank"><span class="sr-only">Rank</span></th>
                                    <th>Product</th>
                                    <th class="num hide-phone">Sold</th>
                                    <th class="num">Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($channelBestSellers as $i => $product)
                                    <tr>
                                        <td class="ch-ws__rank"><span class="mono ink-3">{{ $i + 1 }}</span></td>
                                        <td>
                                            {{ $product['name'] }}
                                            @if($product['sku'])<span class="rowsub mono">{{ $product['sku'] }}</span>@endif
                                        </td>
                                        <td class="num hide-phone"><span class="mono">{{ number_format($product['units']) }}</span></td>
                                        <td class="num"><span class="mono">{{ \App\Support\Money::base($product['revenue']) }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @unless($channelTrend || $channelBestSellers)
                <section class="sheet" aria-label="Sales">
                    <x-ui.empty icon="chart" title="No sales recorded here yet"
                        line="Revenue, orders and best sellers appear once this channel has imported its first orders. Syncing runs on a schedule, so a channel connected in the last few hours may still be catching up." />
                </section>
            @endunless
        </div>

        <aside class="ch-ws__side">
            @if($channelWaiting)
                <section class="sheet" aria-labelledby="ws-waiting-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="ws-waiting-title">Waiting on you</h2></div>
                    <div class="kvs">
                        @foreach($channelWaiting as $row)
                            <div class="kv">
                                <span>{{ $row['label'] }}</span>
                                <span @class(['mono' => $row['value'] !== null, 'ink-3' => $row['value'] === null])>{{ $row['value'] ?? 'Not tracked' }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if(! empty($channelPayoutCard))
                <div class="bl-legacy ch-ws__legacy">
                    @include('payouts.partials.money-panel', ['card' => $channelPayoutCard, 'compact' => true])
                </div>
            @endif

            <section class="sheet" aria-labelledby="ws-health-title">
                <div class="sheet__head"><h2 class="sheet__title" id="ws-health-title">Connection</h2></div>
                <div class="kvs">
                    @foreach($channelHealth as $row)
                        <div @class(['kv', 'ch-ws__kv--'.$row['tone'] => $row['tone'] ?? null])>
                            <span>{{ $row['label'] }}</span>
                            <span>
                                @if($row['value'] === null)<span class="ink-3">Not tracked</span>@else{{ $row['value'] }}@endif
                                @if($row['note'] ?? null)<small>{{ $row['note'] }}</small>@endif
                            </span>
                        </div>
                    @endforeach
                </div>
            </section>
        </aside>
    </div>
</x-channel.page>
