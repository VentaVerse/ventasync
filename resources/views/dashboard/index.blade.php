@php
    use App\Support\Money;
    use Illuminate\Support\Facades\Route as RouteFacade;
    use Illuminate\Support\Str;

    $user = auth()->user();

    $delta = function (float $now, float $then): ?float {
        if ($then <= 0.0) {
            return null;
        }
        return ($now - $then) / $then * 100;
    };
    $deltaLine = fn (?float $d, string $against) => $d === null ? null : ($d >= 0 ? '+' : '').number_format($d, 1).'% '.$against;

    $ordersDelta = $delta((float) $todayOrders, (float) $yesterdayOrders);
    $revenueDelta = $delta((float) $todayRevenue, (float) $yesterdayRevenue);
    $weekDelta = $delta((float) $weekRevenue, (float) $lastWeekRevenue);

    $statusTone = function (?string $name): string {
        $n = strtolower((string) $name);
        foreach (['cancel', 'refund', 'fail', 'void', 'denied', 'reject'] as $needle) {
            if (str_contains($n, $needle)) { return 'bad'; }
        }
        foreach (['pending', 'processing', 'unpaid', 'hold', 'await', 'partial'] as $needle) {
            if (str_contains($n, $needle)) { return 'warn'; }
        }
        foreach (['ship', 'complete', 'deliver', 'paid', 'done', 'fulfil'] as $needle) {
            if (str_contains($n, $needle)) { return 'good'; }
        }
        return 'neutral';
    };

    $freshness = function ($timestamp, $expiresAt = null): array {
        if ($expiresAt && !$expiresAt->isFuture()) {
            return ['tone' => 'bad', 'text' => 'reconnect needed, the access token expired'];
        }
        if (!$timestamp) {
            return ['tone' => 'neutral', 'text' => 'never synced'];
        }
        $when = is_string($timestamp) ? \Carbon\Carbon::parse($timestamp) : $timestamp;
        $hours = abs(now()->diffInHours($when));
        $tone = $hours < 1 ? 'good' : ($hours < 6 ? 'warn' : 'bad');
        return ['tone' => $tone, 'text' => 'synced ' . $when->diffForHumans()];
    };

    $syncFor = [
        'shopee' => $shopeeSyncStatus ?? null,
        'lazada' => $lazadaSyncStatus ?? null,
        'tiktok' => $tiktokSyncStatus ?? null,
    ];
    foreach (($syncStatuses ?? collect()) as $store) {
        if (isset($store->id)) {
            $syncFor['opencart:' . $store->id] = $store;
        }
    }
    foreach ((array) ($channelSyncStatuses ?? []) as $key => $status) {
        $syncFor[$key] = $status;
    }

    $pendingFor = [
        'shopee' => $shopeePending ?? null,
        'lazada' => $lazadaPending ?? null,
        'tiktok' => $tiktokPending ?? null,
    ];
    foreach (($syncStatuses ?? collect()) as $store) {
        if (isset($store->id) && isset($store->pending_count)) {
            $pendingFor['opencart:' . $store->id] = (int) $store->pending_count;
        }
    }
    foreach ((array) ($channelPending ?? []) as $key => $count) {
        $pendingFor[$key] = (int) $count;
    }

    $channels = [];
    try {
        foreach (app(\App\Channels\ChannelRegistry::class)->visibleOrderTabs($user) as $tab) {
            $tabBase = explode(':', $tab->id, 2)[0];
            $sync = $syncFor[$tab->id] ?? $syncFor[$tabBase] ?? null;

            if ($sync && ($sync->last_status ?? null) === 'failed') {
                $state = ['tone' => 'bad', 'text' => 'last sync failed'];
            } elseif ($sync) {
                $state = $freshness($sync->order_sync_at ?? $sync->last_order_sync_at ?? null, $sync->expires_at ?? null);
            } else {
                $state = ['tone' => 'neutral', 'text' => 'connected'];
            }

            $channels[] = [
                'name' => $tab->label,
                'state' => $state,
                'figures' => is_array($sync->listing_flags ?? null) ? $sync->listing_flags : [],
                'pending' => $pendingFor[$tab->id] ?? $pendingFor[$tabBase] ?? $tab->unprocessedCount(),
                'link' => RouteFacade::has($tab->routeName) ? route($tab->routeName, $tab->routeParams) : null,
            ];
        }
    } catch (\Throwable $e) {
        $channels = [];
    }

    $pendingTotal = array_sum(array_map(static fn ($c) => (int) ($c['pending'] ?? 0), $channels));
    $channelLinks = [];
    foreach ($channels as $c) {
        if ($c['link']) {
            $channelLinks[$c['name']] ??= $c['link'];
        }
    }

    $rangeHeading = $ranges[$range]['heading'] ?? $ranges['30d']['heading'];
    $rangeTitle = $ranges[$range]['title'] ?? $ranges['30d']['title'];

    $canSeePurchasing = RouteFacade::has('ext.purchasing.purchase_orders.index')
        && $user?->hasPermission('manage_purchasing/purchase_order');

    $plotRevenue = array_map('floatval', $chartRevenue ?? []);
    $plotOrders = array_map('intval', $chartOrders ?? []);
    $hasPlot = min(count($plotRevenue), count($plotOrders)) > 1 && max(array_merge($plotRevenue, $plotOrders) ?: [0]) > 0;
    $symbol = Money::symbolFor(Money::defaultCode());
    $sliceTotal = max(1, collect($channelSlices ?? [])->sum('orders'));
    $line = $greeting.'. Trading since 00:00'.($pendingTotal > 0 ? ', '.number_format($pendingTotal).' waiting to ship.' : '.');
@endphp
<x-blotter.page :title="now()->format('l, j F Y')" :header="true" :line="$line" :legacy-confirm="false" :band="false" :styles="['resources/css/pages/dashboard.css']">
    <x-slot:actions>
        @include('dashboard.partials.store-control')
        <x-ui.button variant="primary" icon="search" :href="route('search')">Find an order</x-ui.button>
    </x-slot:actions>

    <section class="figs-row" aria-label="Today">
        <a class="fig fig--1" href="{{ route('orders.index') }}" data-stat="orders-today">
            <span class="fig__top"><span class="fig__label">Orders today</span><span class="fig__icon"><x-ui.icon name="cart" /></span></span>
            <span class="fig__value mono">{{ number_format($todayOrders) }}</span>
            <span class="fig__line">{{ $deltaLine($ordersDelta, 'vs yesterday') ?? 'None yesterday to compare' }}</span>
        </a>
        <a class="fig fig--2" href="{{ route('orders.index') }}" data-stat="revenue-today">
            <span class="fig__top"><span class="fig__label">Revenue today</span><span class="fig__icon"><x-ui.icon name="wallet" /></span></span>
            <span class="fig__value mono">{{ Money::base($todayRevenue) }}</span>
            <span class="fig__line">{{ $deltaLine($revenueDelta, 'vs yesterday') ?? 'None yesterday to compare' }}</span>
        </a>
        <a class="fig fig--3" href="{{ route('orders.index') }}" data-stat="week">
            <span class="fig__top"><span class="fig__label">Week to date</span><span class="fig__icon"><x-ui.icon name="trend" /></span></span>
            <span class="fig__value mono">{{ Money::base($weekRevenue) }}</span>
            <span class="fig__line">{{ number_format($weekOrders) }} {{ Str::plural('order', $weekOrders) }}@if ($weekDelta !== null), {{ $deltaLine($weekDelta, 'vs last week') }}@endif</span>
        </a>
        <a class="fig fig--4" href="{{ route('channels.fulfillment') }}" data-stat="waiting">
            <span class="fig__top"><span class="fig__label">Waiting to ship</span><span class="fig__icon"><x-ui.icon name="truck" /></span></span>
            <span class="fig__value mono">{{ number_format($pendingTotal) }}</span>
            <span class="fig__line">{{ $pendingTotal === 0 ? 'Nothing pending' : 'Across your channels' }}</span>
        </a>
        <a class="fig fig--5" href="{{ route('products.index') }}" data-stat="stock">
            <span class="fig__top"><span class="fig__label">Stock at cost</span><span class="fig__icon"><x-ui.icon name="box" /></span></span>
            <span class="fig__value mono">{{ abs($stockAtCost) >= 1000000 ? Money::compactAxis($stockAtCost) : Money::base($stockAtCost) }}</span>
            <span class="fig__line">{{ number_format($stockMargin, 1) }}% margin at list</span>
        </a>
    </section>

    @if ($channels !== [])
        <section class="sheet stores-sheet" aria-labelledby="dash-channels-title">
            <div class="sheet__head">
                <h2 class="sheet__title" id="dash-channels-title">Channels</h2>
                <div class="sheet__tools"><span class="sheet__meta">{{ number_format($pendingTotal) }} waiting</span></div>
            </div>
            <div class="stores">
                @foreach ($channels as $channel)
                    <div class="store" data-channel="{{ $channel['name'] }}">
                        <span class="store__mark" aria-hidden="true">{{ Str::upper(Str::substr($channel['name'], 0, 1)) }}</span>
                        <span class="store__body">
                            @if ($channel['link'])
                                <a class="store__name dstore__go" href="{{ $channel['link'] }}">{{ $channel['name'] }}</a>
                            @else
                                <span class="store__name">{{ $channel['name'] }}</span>
                            @endif
                            <x-ui.badge :state="$channel['state']['tone'] === 'muted' ? 'neutral' : $channel['state']['tone']">{{ Str::ucfirst($channel['state']['text']) }}</x-ui.badge>
                            @foreach ($channel['figures'] as $figure)
                                @if ($figure['href'])
                                    <a @class(['store__more', 'dstore__bad' => $figure['tone'] === 'bad']) href="{{ $figure['href'] }}">{{ $figure['text'] }}</a>
                                @else
                                    <span @class(['store__more', 'dstore__bad' => $figure['tone'] === 'bad'])>{{ $figure['text'] }}</span>
                                @endif
                            @endforeach
                        </span>
                        @if ($channel['pending'] !== null)
                            <span class="store__wait"><span @class(['mono', 'dstore__attn' => $channel['pending'] > 0])>{{ number_format($channel['pending']) }}</span>waiting</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="dgrid">
        <div class="dgrid__main">
            <section class="sheet sheet--flush" aria-labelledby="dash-orders-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="dash-orders-title">Latest orders</h2>
                    <div class="sheet__tools">
                        <span class="sheet__meta">{{ number_format($totalOrders) }} in total</span>
                        <a class="link" href="{{ route('orders.index') }}">All orders</a>
                    </div>
                </div>
                @if ($recentOrders->isEmpty())
                    <p class="dnote">No orders yet. They appear here as each channel syncs.</p>
                @else
                    <div class="tscroll">
                        <table class="table table--dash table--phone-columns">
                            <caption class="sr-only">Latest orders</caption>
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th class="hide-phone">Channel</th>
                                    <th>Customer</th>
                                    <th class="hide-phone col-placed">Created</th>
                                    <th class="num">Total</th>
                                    <th class="col-status hide-phone">State</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recentOrders as $order)
                                    @php
                                        $src = $order->channel ?: 'direct';
                                        $opt = $sourceLabelsMap[$src] ?? null;
                                        $customer = trim(($order->firstname ?? '') . ' ' . ($order->lastname ?? ''));
                                    @endphp
                                    <tr>
                                        <td><a class="olink mono" href="{{ route('orders.show', $order->order_id) }}">#{{ $order->order_id }}</a></td>
                                        <td class="hide-phone">{{ $opt['label'] ?? 'Direct' }}</td>
                                        <td>{{ $customer !== '' ? $customer : 'No name recorded' }}</td>
                                        <td class="hide-phone col-placed"><span class="ink-3">{{ \Illuminate\Support\Carbon::parse($order->date_added)->diffForHumans(short: true) }}</span></td>
                                        <td class="num"><span class="mono">{{ Money::base((float) $order->total) }}</span></td>
                                        <td class="col-status hide-phone"><x-ui.badge :state="$statusTone($order->status_name)">{{ $order->status_name ?? 'No status' }}</x-ui.badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="sheet" aria-labelledby="dash-sales-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="dash-sales-title" data-sales-title>{{ $rangeTitle }}</h2>
                </div>
                <nav class="seg dseg" aria-label="Sales period" data-range-picker>
                    @foreach ($ranges as $key => $meta)
                        <a class="seg__opt" href="{{ route('dashboard', ['range' => $key, 'store' => $storeKey !== '' ? $storeKey : null]) }}" data-range="{{ $key }}"
                            @if ($range === $key) aria-current="page" @endif>{{ $meta['label'] }}</a>
                    @endforeach
                </nav>
                <div data-sales-charts>
                    @if ($hasPlot)
                        <x-ui.chart type="bar" :caption="'Revenue, '.$rangeHeading" :labels="$chartLabels" :series="[['label' => 'Revenue', 'values' => $plotRevenue]]" :prefix="$symbol" :decimals="2" :height="200" data-sales-chart="revenue" />
                        <x-ui.chart type="bar" :caption="'Orders, '.$rangeHeading" :labels="$chartLabels" :series="[['label' => 'Orders', 'values' => $plotOrders]]" :height="120" data-sales-chart="orders" />
                    @else
                        <p class="dnote dnote--bare">Nothing recorded in this period yet.</p>
                    @endif
                </div>
            </section>

            @if (! empty($channelSlices))
                <section class="sheet" aria-labelledby="dash-stores-title" data-slices>
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="dash-stores-title">Orders by store</h2>
                        <button type="button" class="help" data-tip="Orders, not revenue. A store with one large order can hold a small share of the orders and the largest figure in the revenue column. A deleted store still ranks under the name it sold under."
                            aria-label="About Orders by store: orders, not revenue. A deleted store still ranks under the name it sold under.">?</button>
                        <div class="sheet__tools"><span class="sheet__meta" data-slices-heading>{{ Str::ucfirst($rangeHeading) }}</span></div>
                    </div>
                    <x-ui.chart type="bar" :caption="'Orders by store, '.$rangeHeading"
                        :labels="collect($channelSlices)->pluck('name')->all()"
                        :series="[['label' => 'Orders', 'values' => collect($channelSlices)->pluck('orders')->all()]]" :height="160" data-slices-chart />
                    <div class="tscroll">
                        <table class="table table--cmp">
                            <caption class="sr-only">Orders by store</caption>
                            <thead>
                                <tr>
                                    <th>Store</th>
                                    <th class="num">Orders</th>
                                    <th class="num">Revenue</th>
                                    <th class="num">Share</th>
                                </tr>
                            </thead>
                            <tbody data-slices-rows>
                                @foreach ($channelSlices as $slice)
                                    @php $href = \App\Http\Controllers\DashboardController::sliceLink($slice['label'], $channelLinks); @endphp
                                    <tr>
                                        <td>@if ($href)<a class="link" href="{{ $href }}">{{ $slice['name'] }}</a>@else{{ $slice['name'] }}@endif</td>
                                        <td class="num"><span class="mono">{{ number_format($slice['orders']) }}</span></td>
                                        <td class="num"><span class="mono">{{ Money::base((float) $slice['revenue']) }}</span></td>
                                        <td class="num"><span class="mono">{{ number_format($slice['orders'] / $sliceTotal * 100, 1) }}%</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <div class="dgrid__side">
            @if (($payoutCards ?? []) !== [])
                @include('dashboard.partials.payouts', ['cards' => $payoutCards])
            @endif

            <section class="sheet card" aria-labelledby="dash-stock-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="dash-stock-title">Stock</h2>
                    <div class="sheet__tools"><span class="sheet__meta">{{ number_format($stockProducts) }} enabled {{ Str::plural('product', $stockProducts) }}</span></div>
                </div>
                <div class="kvs">
                    <div class="kv"><span>At cost</span><span class="mono">{{ Money::base($stockAtCost) }}</span></div>
                    <div class="kv"><span>At sale price</span><span class="mono">{{ Money::base($stockAtSale) }}</span></div>
                    <div class="kv"><span>Margin on stock</span><span @class(['mono', 'dgood' => $stockMargin > 0])>{{ number_format($stockMargin, 1) }}%</span></div>
                    <div class="kv"><span>Revenue, all time</span><span class="mono">{{ Money::base($totalRevenue) }}</span></div>
                </div>
            </section>

            @if ($canSeePurchasing)
                <section class="sheet card" aria-labelledby="dash-po-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="dash-po-title">Purchasing</h2>
                        <div class="sheet__tools"><a class="link" href="{{ route('ext.purchasing.purchase_orders.index') }}">All purchase orders</a></div>
                    </div>
                    <div class="kvs">
                        <div class="kv"><span>Open purchase orders<small>{{ number_format($pendingDelivery ?? 0) }} awaiting delivery</small></span><span class="mono">{{ number_format($openPos ?? 0) }}</span></div>
                        <div class="kv"><span>Overdue deliveries</span><span @class(['mono', 'dstore__attn' => ($overduePos ?? 0) > 0])>{{ number_format($overduePos ?? 0) }}</span></div>
                        <div class="kv"><span>Purchasing this month</span><span class="mono">{{ Money::base((float) ($monthlyPoSpend ?? 0)) }}</span></div>
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-blotter.page>
