@php
    $fh = $summary ?? [];
    $fhChannels = $fh['channels'] ?? [];
    $fhStalled = $fh['stalled'] ?? [];
    $fhIsReturns = ($selectedView ?? 'orders') === 'returns';

    $fhOpen = $selectedChannel
        ? collect($fhChannels)->firstWhere('id', $selectedChannel)
        : null;

    $fhWaiting = $fhOpen !== null
        ? (int) ($fhOpen['waiting'] ?? 0)
        : ($fh['waiting'] ?? 0);

    $fhWork = match (true) {
        $fhChannels === [] => null,
        $fhWaiting === 1 => '1 order waiting',
        $fhWaiting > 0 => number_format($fhWaiting) . ' orders waiting',
        default => 'Nothing waiting',
    };

    $fhNamed = array_slice($fhStalled, 0, 2);
    $fhRest = count($fhStalled) - count($fhNamed);
    if ($fhRest > 0) {
        $fhNamed[] = $fhRest . ' more';
    }
    $fhList = count($fhNamed) > 1
        ? implode(', ', array_slice($fhNamed, 0, -1)) . ' and ' . end($fhNamed)
        : ($fhNamed[0] ?? '');

    if ($fhOpen !== null) {
        $fhLink = ($fhOpen['stalled'] ?? false)
            ? (($fhOpen['state'] ?? '') === 'setup' ? 'not connected' : 'not syncing')
            : 'syncing';
    } else {
        $fhLink = $fhStalled === []
            ? 'all ' . count($fhChannels) . ' ' . (count($fhChannels) === 1 ? 'channel' : 'channels') . ' syncing'
            : $fhList . (count($fhStalled) === 1 ? ' is not syncing' : ' are not syncing');
    }

    $fhTitle = $selectedChannelLabel
        ? ($fhIsReturns ? $selectedChannelLabel . ' returns and refunds' : $selectedChannelLabel)
        : ($fhIsReturns ? 'Returns and refunds' : 'Fulfillment');

    if ($fhIsReturns) {
        $fhReturnsN = (int) ($fhReturnsTotal ?? 0);
        $fhLine = number_format($fhReturnsN) . ' ' . ($fhReturnsN === 1 ? 'return' : 'returns')
            . ((($active_tab ?? 'ALL') !== 'ALL' && isset($tabs[$active_tab])) ? ' in ' . $tabs[$active_tab] : '') . '.';
    } elseif ($fhWork) {
        $fhLine = $fhWork . ', ' . $fhLink . '.';
    } else {
        $fhLine = 'Work orders across every channel.';
    }

    $fhStates = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $fhPanels = [
        'shopee' => ['ext-shopee::orders._panel', 'ext-shopee::orders._returns_panel'],
        'lazada' => ['ext-lazada::orders._panel', 'ext-lazada::orders._returns_panel'],
        'tiktok' => ['ext-tiktok::orders._panel', 'ext-tiktok::orders._returns_panel'],
        'ventacart' => ['ext-ventacart::orders._panel', null],
        'woocommerce' => ['ext-woocommerce::orders._panel', null],
        'magento' => ['ext-magento::orders._panel', null],
        'opencart' => ['ext-opencart::orders._panel', null],
        'shopify' => ['ext-shopify::orders._panel', null],
        'pedallion' => ['ext-pedallion::orders._panel', null],
    ];
    $fhPanel = $fhPanels[$selectedChannelBase ?? ''] ?? null;
    $fhPanelId = match (true) {
        $fhPanel === null => null,
        $fhIsReturns && in_array($selectedChannelBase, ['shopee', 'tiktok'], true) => $selectedChannelBase . '-returns-page',
        default => $selectedChannelBase . '-orders-page',
    };
@endphp
<x-blotter.page :title="$fhTitle">
    @if(\App\Support\Fulfillment\PackingCheck::enabled())
        @push('admin-head')
            <meta name="packing-check" content="{{ url('/channels/fulfillment/packing-check') }}">
        @endpush
    @endif
    <x-slot:banners>
        @include('partials.channel-banners', ['bannerOnly' => $selectedChannel ?? null])
    </x-slot:banners>

    @php
        $fhColors = fn (?array $c) => $c === null ? null
            : '--ch: ' . \App\Support\ChannelAccent::raw($c['accent'] ?? null)
            . '; --ch-deep: ' . \App\Support\ChannelAccent::deep($c['accent'] ?? null)
            . '; --ch-lift: ' . \App\Support\ChannelAccent::onDark($c['accent'] ?? null);
    @endphp
    <div class="fqh" @if($fhOpen) style="{{ $fhColors($fhOpen) }}" @endif>
    <div class="phead fqh-top">
        <div class="phead__body">
            @if($selectedChannel)
                <a class="phead__back" href="{{ route('channels.fulfillment', $fhIsReturns ? ['view' => 'returns'] : []) }}"><x-ui.icon name="chevron-left" />All channels</a>
            @endif
            <h1 class="phead__title">{{ $fhTitle }}</h1>
            @if($fhIsReturns)
                <p class="phead__line">{{ $fhLine }}</p>
            @elseif($fhWork)
                @php $fhLinkBad = $fhOpen !== null ? ($fhOpen['stalled'] ?? false) : $fhStalled !== []; @endphp
                <p class="phead__line fqh-state">
                    <span @class(['fqh-state__work', 'is-live' => $fhWaiting > 0])>{{ $fhWork }}</span>
                    <span class="fqh-state__sep" aria-hidden="true">&middot;</span>
                    <span @class(['fqh-state__link', 'is-bad' => $fhLinkBad])>{{ $fhLink }}</span>
                </p>
            @else
                <p class="phead__line">{{ $fhLine }}</p>
            @endif
        </div>
    </div>

    @if(empty($hasOrderTabs))
        <section class="sheet" aria-label="Fulfillment">
            <x-ui.empty icon="truck" title="No channel orders available" line="Add a store, or ask for the orders permission for a channel that is already connected.">
                @if(\App\Support\Navigation::allows('extensions.index'))
                    <x-ui.button :href="route('extensions.index')">Open Extensions</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        @php
            $fhUrlOf = fn (array $c) => $fhIsReturns && str_contains($c['url'], '/channels/fulfillment')
                ? $c['url'] . (str_contains($c['url'], '?') ? '&' : '?') . 'view=returns'
                : $c['url'];
            $fhCards = [];
            foreach ($fhChannels as $fhCard) {
                $fhChannelId = strtok((string) $fhCard['id'], ':');
                $fhMark = \App\Extensions\ExtensionImages::has($fhChannelId, 'logo.png');
                $fhReturns = $fhIsReturns ? ($fhReturnsCounts[$fhCard['id']] ?? null) : null;
                $fhStages = ! $fhIsReturns && ! empty($fhCard['stages']) ? $fhCard['stages'] : null;
                $fhOrphan = $fhCard['stalled'] && $fhCard['state'] === 'setup' && $fhCard['waiting'] !== null && (int) $fhCard['waiting'] > 0;
                $fhPairs = match (true) {
                    $fhIsReturns => $fhReturns === null ? [] : [[$fhReturns, $fhReturns === 1 ? 'return' : 'returns']],
                    $fhStages !== null => array_map(fn ($st) => [(int) $st['count'], $st['label']], $fhStages),
                    $fhCard['waiting'] === null => [],
                    default => [[(int) $fhCard['waiting'], 'waiting']],
                };
                $fhCards[] = $fhCard + [
                    'channelId' => $fhChannelId,
                    'mark' => $fhMark ? \App\Extensions\ExtensionImages::url($fhChannelId, 'logo.png') : null,
                    'name' => $fhMark && ! empty($fhCard['store']) ? $fhCard['store'] : $fhCard['label'],
                    'channelName' => \Illuminate\Support\Str::before($fhCard['label'], ': '),
                    'href' => $fhUrlOf($fhCard),
                    'isOpen' => $selectedChannel === $fhCard['id'],
                    'returns' => $fhReturns,
                    'stagesShown' => $fhStages,
                    'orphan' => $fhOrphan,
                    'pairs' => $fhPairs,
                    'waitingNow' => array_sum(array_column($fhPairs, 0)),
                ];
            }
        @endphp
        @if($fhOpen !== null)
            <div class="fqh-band" aria-hidden="true">
                <span class="fqh-band__k">Open</span>
                <span class="fqh-band__name">{{ $fhOpen['label'] }}</span>
                @if($fhWork && ! $fhIsReturns)<span class="fqh-band__r">{{ $fhWork }}</span>@endif
            </div>
        @endif
        <div class="fqh-row" data-store-cards>
            <nav class="fqh-grid" aria-label="Stores" data-store-grid data-store-unit="{{ $fhIsReturns ? 'returns' : 'waiting' }}">
                @foreach($fhCards as $fhCard)
                    <x-fulfillment.store-card :card="$fhCard" :returns="$fhIsReturns" :style="$fhColors($fhCard)" />
                @endforeach
                <div class="fqh-more" data-store-more hidden>
                    <button type="button" class="fqh-store fqh-store--more" aria-expanded="false" aria-controls="fqh-more-list" data-store-more-open>
                        <span class="fqh-store__top">
                            <span class="fqh-store__name">More (<span data-store-more-n>0</span>)</span>
                            <x-ui.icon name="chevron-down" class="icon fqh-more__chev" />
                        </span>
                        <span class="fqh-store__figures">
                            <span class="fqh-store__fig">
                                <span class="fqh-store__fig-l"><span data-store-more-label>waiting</span></span>
                                <span class="fqh-store__fig-n" data-store-more-total>0</span>
                            </span>
                        </span>
                    </button>
                    <div class="fqh-pop" id="fqh-more-list" data-store-more-list hidden>
                        <label class="fqh-pop__find">
                            <span class="sr-only">Find a store</span>
                            <input class="input" type="search" placeholder="Find a store" autocomplete="off" data-store-more-find>
                        </label>
                        <ul class="fqh-pop__list">
                            @foreach($fhCards as $fhCard)
                                <li data-store-item="{{ $fhCard['id'] }}" data-store-find="{{ \Illuminate\Support\Str::lower($fhCard['label']) }}">
                                    <a class="fqh-pop__item" href="{{ $fhCard['href'] }}" style="{{ $fhColors($fhCard) }}">
                                        <span class="fqh-pop__mark" aria-hidden="true">
                                            @if($fhCard['mark'])<img src="{{ $fhCard['mark'] }}" alt="">@else{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($fhCard['label'], 0, 1)) }}@endif
                                        </span>
                                        <span class="fqh-pop__text">
                                            <span class="fqh-pop__name">{{ $fhCard['name'] }}</span>
                                            <span @class(['fqh-pop__chan', 'is-bad' => $fhCard['stalled'] && $fhCard['state'] === 'setup', 'is-attn' => $fhCard['stalled'] && $fhCard['state'] !== 'setup'])>{{ $fhCard['channelName'] }}@if($fhCard['stalled']), {{ $fhCard['state'] === 'setup' ? 'not connected' : 'not syncing' }}@endif</span>
                                        </span>
                                        <span class="fqh-pop__counts">@forelse($fhCard['pairs'] as $fhPairI => $fhPair){{ $fhPairI > 0 ? ', ' : '' }}<span @class(['fqh-pop__n', 'is-due' => $fhPairI === 0 && $fhPair[0] > 0 && ! $fhIsReturns])>{{ number_format($fhPair[0]) }}</span> {{ $fhPair[1] }}@empty{{ $fhIsReturns ? 'No returns list' : 'Not tracked' }}@endforelse</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <p class="fqh-pop__empty" data-store-more-none hidden>No store matches.</p>
                    </div>
                </div>
            </nav>
        </div>

        @if($fhPanel !== null)
            @php
                $fhPanelView = $fhIsReturns && $fhPanel[1] !== null ? $fhPanel[1] : $fhPanel[0];
                $fhPanelArgs = [
                    'panelInHub' => true,
                    'panelBaseUrl' => route('channels.fulfillment'),
                    'panelHiddenParams' => $fhIsReturns ? ['channel' => $selectedChannel, 'view' => 'returns'] : ['channel' => $selectedChannel],
                ];
                if ($fhPanel[1] !== null) {
                    $fhPanelArgs[$fhIsReturns ? 'panelOrdersUrl' : 'panelReturnsUrl'] = $fhIsReturns
                        ? route('channels.fulfillment', ['channel' => $selectedChannel])
                        : route('channels.fulfillment', ['channel' => $selectedChannel, 'view' => 'returns']);
                }
            @endphp
            <div class="fq-panel" id="{{ $fhPanelId }}"
                @if($selectedChannelBase === 'lazada')
                    data-awb-url="{{ session('lazada_awb_url') }}"
                    data-pack-print-order="{{ session('open_pack_print_modal_order_id') }}"
                    data-awb-template="{{ route('ext.lazada.orders.awb', ['orderId' => '__OID__']) }}"
                    data-ship-print-template="{{ route('ext.lazada.orders.ship_print_post', ['orderId' => '__OID__']) }}"
                    data-recreate-template="{{ route('ext.lazada.orders.recreate_package', ['orderId' => '__OID__']) }}"
                @elseif($selectedChannelBase === 'tiktok')
                    data-awb-url="{{ $last_result['awb_url'] ?? '' }}"
                @endif>
                @include($fhPanelView, $fhPanelArgs)
            </div>
        @else
            <div class="fq-split">
                <section class="sheet sheet--flush" aria-labelledby="fq-today-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="fq-today-title">Today's orders</h2>
                        <div class="sheet__tools">
                            <span class="sheet__meta">
                                @if(($fh['todayOrders'] ?? 0) > 0)
                                    {{ number_format($fh['todayOrders']) }} {{ $fh['todayOrders'] === 1 ? 'order' : 'orders' }}, <span class="mono">{{ \App\Support\Money::base((float) ($fh['todayRevenue'] ?? 0)) }}</span>@if(($fh['todayTracked'] ?? 0) < count($fhChannels)) from {{ $fh['todayTracked'] }} of {{ count($fhChannels) }} channels @endif
                                @elseif($fh['lastOrderAt'] ?? null)
                                    Last order {{ \Illuminate\Support\Carbon::instance($fh['lastOrderAt'])->diffForHumans() }}
                                @endif
                            </span>
                            @if(! empty($fh['feed']))
                                <a class="link" href="{{ route('orders.index') }}">View all orders</a>
                            @endif
                        </div>
                    </div>
                    @if(empty($fh['feed']))
                        <x-ui.empty class="empty--flush" icon="inbox" title="No orders yet today" line="Nothing has come in yet today." />
                    @else
                        <div class="tscroll">
                            <table class="table fq-feed">
                                <caption class="sr-only">Today's orders</caption>
                                <thead>
                                    <tr>
                                        <th>Time</th>
                                        <th>Channel</th>
                                        <th>Order</th>
                                        <th class="hide-phone">Customer</th>
                                        <th class="num">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($fh['feed'] as $fhRow)
                                        @php($fhOrder = $fhRow['order'])
                                        @php($fhTab = $fhRow['tab'])
                                        <tr>
                                            <td><span class="mono">{{ $fhOrder->orderedAt ? \Illuminate\Support\Carbon::instance($fhOrder->orderedAt)->format('H:i') : '' }}</span></td>
                                            <td class="fq-feed__chan">{{ $fhTab->label }}</td>
                                            <td>
                                                @if($fhOrder->url)
                                                    <a class="rowlink mono" href="{{ $fhOrder->url }}">{{ $fhOrder->reference }}</a>
                                                @else
                                                    <span class="mono">{{ $fhOrder->reference }}</span>
                                                @endif
                                            </td>
                                            <td class="hide-phone">{{ $fhOrder->customerName ?: 'Not provided' }}</td>
                                            <td class="num"><span class="mono">{{ \App\Support\Money::base((float) $fhOrder->total) }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="sheet sheet--flush" aria-labelledby="fq-top-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="fq-top-title">Top products today</h2>
                    </div>
                    @if(empty($fh['topProducts']))
                        <x-ui.empty class="empty--flush" icon="box" title="Nothing sold yet today" />
                    @else
                        <div class="tscroll">
                            <table class="table fq-top">
                                <caption class="sr-only">Top products today</caption>
                                <thead>
                                    <tr>
                                        <th><span class="sr-only">Rank</span></th>
                                        <th>Product</th>
                                        <th class="num">Sold</th>
                                        <th class="num">Revenue</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($fh['topProducts'] as $fhIndex => $fhProduct)
                                        <tr>
                                            <td class="fq-top__rank"><span class="mono">{{ $fhIndex + 1 }}</span></td>
                                            <td>
                                                {{ $fhProduct['name'] }}
                                                <span class="rowsub fq-top__meta">
                                                    <x-fulfillment.variation :sku="$fhProduct['sku']" :fallback="$fhProduct['variation'] ?? null" />
                                                    <span class="mono fq-top__sku">{{ $fhProduct['sku'] }}</span>
                                                </span>
                                            </td>
                                            <td class="num"><span class="mono">{{ number_format($fhProduct['qtySold']) }}</span></td>
                                            <td class="num"><span class="mono">{{ \App\Support\Money::base((float) $fhProduct['revenue']) }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if(($fh['topProductsMore'] ?? 0) > 0)
                            <p class="note fq-top__more">and <span class="mono">{{ number_format($fh['topProductsMore']) }}</span> more {{ $fh['topProductsMore'] === 1 ? 'product' : 'products' }} sold today</p>
                        @endif
                    @endif
                </section>
            </div>
        @endif
    @endif
    </div>
</x-blotter.page>
