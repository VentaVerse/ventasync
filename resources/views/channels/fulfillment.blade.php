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
<x-blotter.page :title="$fhTitle" :header="true" :line="$fhLine"
    :trail="$selectedChannel ? [['Fulfillment', route('channels.fulfillment')]] : []">
    @if(\App\Support\Fulfillment\PackingCheck::enabled())
        @push('admin-head')
            <meta name="packing-check" content="{{ url('/channels/fulfillment/packing-check') }}">
        @endpush
    @endif
    <x-slot:banners>
        @include('partials.channel-banners', ['bannerOnly' => $selectedChannel ?? null])
    </x-slot:banners>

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
            $fhAccentOf = fn (array $c) => '--fq-ch-light: ' . \App\Support\ChannelAccent::lineOnWhite($c['accent'] ?? null)
                . '; --fq-ch-dark: ' . \App\Support\ChannelAccent::onDark($c['accent'] ?? null);
            $fhCountOf = fn (array $c) => $fhIsReturns ? ($fhReturnsCounts[$c['id']] ?? null) : $c['waiting'];
            $fhDotOf = fn (array $c) => $c['stalled'] ? ($c['state'] === 'setup' ? ['bad', 'Not connected'] : ['warn', 'Not syncing']) : null;
            $fhPairsOf = function (array $stores) use ($fhCountOf, $fhIsReturns) {
                $sum = [];
                foreach ($stores as $c) {
                    foreach ((! $fhIsReturns && ! empty($c['stages'])) ? $c['stages'] : [] as $s) {
                        $sum[$s['key']] ??= ['label' => $s['label'], 'count' => 0, 'overdue' => 0];
                        $sum[$s['key']]['count'] += (int) $s['count'];
                        $sum[$s['key']]['overdue'] += (int) ($s['overdue'] ?? 0);
                    }
                }
                $sum = array_values($sum);
                if ($sum !== []) {
                    return count($sum) > 2 ? [$sum[0], $sum[count($sum) - 1]] : $sum;
                }
                $n = array_filter(array_map($fhCountOf, $stores), fn ($v) => $v !== null);

                return $n === [] ? [] : [['label' => $fhIsReturns ? 'returns' : 'waiting', 'count' => array_sum($n), 'overdue' => 0]];
            };
        @endphp
        @if($fhOpen === null)
        <nav class="sheet sheet--flush fq-stores fq-stores--{{ min(count($fhChannels), 4) }}" aria-label="Channels">
            <div class="stores">
                @foreach($fhChannels as $fhCard)
                    @php
                        $fhCardUrl = $fhUrlOf($fhCard);
                        $fhChannelId = strtok((string) $fhCard['id'], ':');
                        $fhMark = \App\Extensions\ExtensionImages::has($fhChannelId, 'logo.png');
                        $fhCardName = $fhMark && ! empty($fhCard['store']) ? $fhCard['store'] : $fhCard['label'];
                        $fhOrphan = $fhCard['stalled'] && $fhCard['state'] === 'setup' && $fhCard['waiting'] !== null && (int) $fhCard['waiting'] > 0;
                        $fhCardReturns = $fhIsReturns ? ($fhReturnsCounts[$fhCard['id']] ?? null) : null;
                        $fhStages = ! $fhIsReturns && ! empty($fhCard['stages']) ? $fhCard['stages'] : null;

                        if ($fhCard['stalled']) {
                            $fhBadge = [$fhCard['state'] === 'setup' ? 'bad' : 'warn', $fhOrphan ? 'Not connected, last known' : ($fhCard['state'] === 'setup' ? 'Not connected' : 'Not syncing')];
                        } else {
                            $fhBadge = ['good', 'Syncing'];
                        }

                        if ($fhIsReturns) {
                            $fhLead = $fhCardReturns === null ? null : [$fhCardReturns, $fhCardReturns === 1 ? 'return' : 'returns'];
                            $fhMore = $fhCardReturns === null ? ['No returns list'] : [];
                        } elseif ($fhCard['waiting'] === null) {
                            $fhLead = null;
                            $fhMore = ['Not tracked'];
                        } elseif ($fhStages) {
                            $fhLead = [$fhStages[0]['count'], $fhStages[0]['count'] === 0 ? 'nothing to pack' : $fhStages[0]['label']];
                            $fhMore = array_map(fn ($s) => number_format($s['count']) . ' ' . $s['label'], array_slice($fhStages, 1));
                        } else {
                            $fhLead = [(int) $fhCard['waiting'], $fhCard['waiting'] === 0 ? 'clear' : 'waiting'];
                            $fhMore = [];
                        }

                        if (! $fhIsReturns && $fhCard['todayOrders'] !== null) {
                            $fhMore[] = number_format($fhCard['todayOrders']) . ' today'
                                . ($fhCard['todayRevenue'] !== null ? ', ' . \App\Support\Money::base((float) $fhCard['todayRevenue']) : '');
                        }
                    @endphp
                    <a href="{{ $fhCardUrl }}" @class(['store', 'fq-store', 'fq-ch', 'is-stalled' => $fhCard['stalled']]) data-channel-card="{{ $fhCard['id'] }}" style="{{ $fhAccentOf($fhCard) }}">
                        @if($fhMark)
                            <span class="store__mark fq-store__logo" aria-hidden="true"><img src="{{ \App\Extensions\ExtensionImages::url($fhChannelId, 'logo.png') }}" alt=""></span>
                        @else
                            <span class="store__mark" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($fhCard['label'], 0, 1)) }}</span>
                        @endif
                        <span class="store__body">
                            <span class="store__name">{{ $fhCardName }}</span>
                            <x-ui.badge :state="$fhBadge[0]">{{ $fhBadge[1] }}</x-ui.badge>
                            @foreach($fhMore as $fhLine2)
                                <span class="store__more">{{ $fhLine2 }}</span>
                            @endforeach
                        </span>
                        @if($fhLead !== null)
                            <span class="store__wait"><span @class(['mono', 'fq-store__n', 'is-clear' => $fhLead[0] === 0, 'is-due' => $fhLead[0] > 0 && ! $fhIsReturns, 'is-stale' => $fhOrphan])>{{ number_format($fhLead[0]) }}</span>{{ $fhLead[1] }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </nav>
        @else
            @php
                $fhGroups = [];
                foreach ($fhChannels as $fhCard) {
                    $fhBase = strtok((string) $fhCard['id'], ':');
                    $fhGroups[$fhBase] ??= [
                        'name' => \Illuminate\Support\Str::before($fhCard['label'], ': '),
                        'stores' => [],
                    ];
                    $fhGroups[$fhBase]['stores'][] = $fhCard;
                }
                $fhOpenBase = strtok((string) $fhOpen['id'], ':');
                $fhOpenStores = $fhGroups[$fhOpenBase]['stores'] ?? [];
            @endphp
            <div class="fq-nav">
                <nav class="tabs fq-chans" aria-label="Channels">
                    @foreach($fhGroups as $fhBase => $fhGroup)
                        @php
                            $fhIsOpenChannel = $fhBase === $fhOpenBase;
                            $fhTarget = $fhIsOpenChannel ? $fhOpen : collect($fhGroup['stores'])
                                ->sortByDesc(fn ($c) => $fhCountOf($c) ?? -1)
                                ->first();
                            $fhDots = array_filter(array_map($fhDotOf, $fhGroup['stores']));
                            $fhSeveral = count($fhGroup['stores']) > 1;
                            $fhDot = match (true) {
                                $fhDots === [] => null,
                                in_array('bad', array_column($fhDots, 0), true) => ['bad', $fhSeveral ? 'A store is not connected' : 'Not connected'],
                                default => ['warn', $fhSeveral ? 'A store is not syncing' : 'Not syncing'],
                            };
                            $fhMark = \App\Extensions\ExtensionImages::has($fhBase, 'logo.png');
                        @endphp
                        <a href="{{ $fhUrlOf($fhTarget) }}" @class(['tab', 'fq-chan', 'fq-ch', 'is-open' => $fhIsOpenChannel]) data-channel="{{ $fhBase }}" style="{{ $fhAccentOf($fhTarget) }}"@if($fhIsOpenChannel) aria-current="page"@endif>
                            <span class="fq-tab__top">
                                @if($fhMark)
                                    <span class="fq-chan__mark" aria-hidden="true"><img src="{{ \App\Extensions\ExtensionImages::url($fhBase, 'logo.png') }}" alt=""></span>
                                @else
                                    <span class="fq-chan__mark fq-chan__mark--letter" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($fhGroup['name'], 0, 1)) }}</span>
                                @endif
                                <span class="fq-chan__name">{{ $fhGroup['name'] }}</span>
                                @if($fhDot)
                                    <span class="fq-dot fq-dot--{{ $fhDot[0] }}" role="img" aria-label="{{ $fhDot[1] }}" title="{{ $fhDot[1] }}"></span>
                                @endif
                            </span>
                            <x-fulfillment.tab-counts :pairs="$fhPairsOf($fhGroup['stores'])" empty="Not tracked" />
                        </a>
                    @endforeach
                </nav>
                @if(count($fhOpenStores) > 1)
                    <div class="fq-storebar">
                        <span class="fq-storebar__label" aria-hidden="true">Store</span>
                        <nav class="tabs fq-storetabs" aria-label="{{ $fhGroups[$fhOpenBase]['name'] }} stores">
                            @foreach($fhOpenStores as $fhCard)
                                @php
                                    $fhIsOpen = $fhCard['id'] === $fhOpen['id'];
                                    $fhDot = $fhDotOf($fhCard);
                                @endphp
                                <a href="{{ $fhUrlOf($fhCard) }}" @class(['tab', 'fq-storetab', 'is-open' => $fhIsOpen]) data-channel-card="{{ $fhCard['id'] }}"@if($fhIsOpen) aria-current="page"@endif>
                                    <span class="fq-tab__top">
                                        <span class="fq-storetab__name">{{ $fhCard['store'] ?? $fhCard['label'] }}</span>
                                        @if($fhDot)
                                            <span class="fq-dot fq-dot--{{ $fhDot[0] }}" role="img" aria-label="{{ $fhDot[1] }}" title="{{ $fhDot[1] }}"></span>
                                        @endif
                                    </span>
                                    <x-fulfillment.tab-counts :pairs="$fhPairsOf([$fhCard])" />
                                </a>
                            @endforeach
                        </nav>
                    </div>
                @endif
            </div>
        @endif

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
            <x-slot:actions>@stack('fq-actions')</x-slot:actions>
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
</x-blotter.page>
