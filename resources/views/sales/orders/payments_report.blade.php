{{-- Accounts receivable in the kit's report shape: the settlement filter and search, the totals
     as figure tiles, invoiced and received by month as a bar chart, then the orders as a kit
     table with the total under them. --}}
@php
    use App\Support\Money;

    $list = route('orders.payments_report');
    $defaultCode = Money::defaultCode();
    $symbol = Money::defaultSymbol();

    $count = $rows->count();
    $totalDue = (float) $rows->sum(fn ($r) => (float) $r->order->total);
    $totalPaid = (float) $rows->sum('total_paid');
    $totalBalance = (float) $rows->sum('balance');
    $outstanding = $rows->where('is_paid', false)->count();

    $filters = [
        'all' => 'All',
        'unpaid' => 'With balance',
        'paid' => 'Paid in full',
    ];
    $hasSearch = $search !== '';

    $months = $rows
        ->groupBy(fn ($r) => \Carbon\Carbon::parse($r->order->date_added)->format('Y-m'))
        ->sortKeys()
        ->take(-12);
    $chartLabels = $months->keys()->map(fn ($m) => \Carbon\Carbon::createFromFormat('Y-m', $m)->format('M Y'))->all();
    $chartSeries = [
        ['label' => 'Invoiced', 'values' => $months->map(fn ($g) => round((float) $g->sum(fn ($r) => (float) $r->order->total), 2))->values()->all()],
        ['label' => 'Received', 'values' => $months->map(fn ($g) => round((float) $g->sum('total_paid'), 2))->values()->all()],
    ];
@endphp
<x-blotter.page title="Accounts receivable" :header="true"
    :line="'Orders added to receivables, and what is still owed on each. Every figure is in '.$defaultCode.'; an order taken in another currency is converted at the rate recorded on that order.'"
    :legacy-confirm="false" :band="false">

    <div class="ltools">
        <nav class="seg" aria-label="Filter by settlement">
            @foreach ($filters as $key => $label)
                <a class="seg__opt" href="{{ route('orders.payments_report', array_filter(['filter' => $key, 'search' => $search])) }}"
                   @if ($filter === $key) aria-current="page" @endif>{{ $label }} <span class="mono">{{ number_format($counts[$key] ?? 0) }}</span></a>
            @endforeach
        </nav>
        <form class="ltools__search" method="GET" action="{{ $list }}" role="search" aria-label="Receivables">
            <input type="hidden" name="filter" value="{{ $filter }}">
            <label class="lsearch">
                <span class="sr-only">Search by customer or order number</span>
                <x-ui.icon name="search" />
                <input class="input" type="search" id="op-search" name="search" value="{{ $search }}" placeholder="Customer or order number" maxlength="200">
            </label>
            <x-ui.button type="submit">Search</x-ui.button>
        </form>
        @if ($hasSearch)
            <x-ui.button variant="ghost" class="ltools__clear" :href="route('orders.payments_report', ['filter' => $filter])">Clear search</x-ui.button>
        @endif
    </div>

    @if ($count === 0)
        <section class="sheet" aria-label="Receivables">
            @if ($hasSearch)
                <x-ui.empty icon="search" title="Nothing matches that search" line="Try part of a customer name, or the order number on its own.">
                    <x-ui.button :href="route('orders.payments_report', ['filter' => $filter])">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="wallet" title="No orders here" line="An order appears once payment tracking is switched on for it, from the order record." />
            @endif
        </section>
    @else
        <section class="figs-row ar-figs" aria-label="Totals">
            <div class="fig fig--1">
                <span class="fig__top"><span class="fig__label">Still owed</span><span class="fig__icon"><x-ui.icon name="wallet" /></span></span>
                <span class="fig__value mono" data-ar-owed>{{ Money::base($totalBalance) }}</span>
                <span class="fig__line">{{ number_format($outstanding) }} of {{ number_format($count) }} {{ Str::plural('order', $count) }}</span>
            </div>
            <div class="fig fig--2">
                <span class="fig__top"><span class="fig__label">Invoiced</span><span class="fig__icon"><x-ui.icon name="receipt" /></span></span>
                <span class="fig__value mono">{{ Money::base($totalDue) }}</span>
                <span class="fig__line">Order totals</span>
            </div>
            <div class="fig fig--3">
                <span class="fig__top"><span class="fig__label">Received</span><span class="fig__icon"><x-ui.icon name="check" /></span></span>
                <span class="fig__value mono">{{ Money::base($totalPaid) }}</span>
                <span class="fig__line">Payments recorded</span>
            </div>
        </section>

        <section class="sheet" aria-labelledby="ar-chart-title">
            <div class="sheet__head">
                <h2 class="sheet__title" id="ar-chart-title">Invoiced and received by month</h2>
                <span class="sheet__meta">By the month each order was created</span>
            </div>
            <x-ui.chart caption="Invoiced and received by month" :labels="$chartLabels" :series="$chartSeries" :prefix="$symbol" :decimals="2" :height="240" />
        </section>

        <x-ui.table caption="Receivables" phone="cards" class="table-ar">
            <x-slot:head>
                <tr>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Created</th>
                    <th class="num">Invoiced</th>
                    <th class="num">Received</th>
                    <th class="num">Balance</th>
                    <th class="num">Payments</th>
                    <th class="col-status">State</th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                @php
                    $order = $row->order;
                    $state = $row->is_paid
                        ? ['label' => 'Settled', 'tone' => 'good']
                        : ($row->total_paid > 0 ? ['label' => 'Part paid', 'tone' => 'warn'] : ['label' => 'Unpaid', 'tone' => 'neutral']);
                @endphp
                <tr>
                    <td data-label="Order"><a class="rowlink mono" href="{{ route('orders.show', $order->order_id) }}">{{ $order->order_id }}</a></td>
                    <td data-label="Customer">{{ trim($order->firstname.' '.$order->lastname) ?: 'Not recorded' }}</td>
                    <td data-label="Created"><span class="mono">{{ \Carbon\Carbon::parse($order->date_added)->format('Y-m-d') }}</span></td>
                    <td class="num" data-label="Invoiced"><span class="mono"><x-money :php="(float) $order->total"
                        :foreign="$order->foreign_total !== null ? (float) $order->foreign_total : null"
                        :foreign-code="$order->currency_code" /></span></td>
                    <td class="num" data-label="Received"><span class="mono">{{ Money::base((float) $row->total_paid) }}</span></td>
                    <td class="num" data-label="Balance"><span @class(['mono', 'ar-owing' => $row->balance > 0])>{{ Money::base((float) $row->balance) }}</span></td>
                    <td class="num" data-label="Payments"><span class="mono">{{ $row->payment_count }}</span></td>
                    <td class="col-status" data-label="State"><x-ui.badge :state="$state['tone']">{{ $state['label'] }}</x-ui.badge></td>
                </tr>
            @endforeach
            <tr class="ar-total">
                <td colspan="3">Total, {{ number_format($count) }} {{ Str::plural('order', $count) }}</td>
                <td class="num" data-label="Invoiced"><span class="mono">{{ Money::base($totalDue) }}</span></td>
                <td class="num" data-label="Received"><span class="mono">{{ Money::base($totalPaid) }}</span></td>
                <td class="num" data-label="Balance"><span class="mono">{{ Money::base($totalBalance) }}</span></td>
                <td colspan="2"></td>
            </tr>
        </x-ui.table>
    @endif
</x-blotter.page>
