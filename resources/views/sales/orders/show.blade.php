{{-- One order, the business record, in the kit's order shape. Main: Lines with the sale totals
     under them, then Profit with the normalized fees, History, and VentaSync's Payments. Side:
     Status, Customer, Billing, Shipping, Payment method, then VentaSync's Store card and the
     customer's note. The store's own itemised breakdown lives on the channel's order page, which
     the store order number opens. --}}
@php
    $id = (int) $order->order_id;
    $canManageOrders = auth()->user()?->hasPermission('manage_sales/order') ?? false;
    $canManagePayments = auth()->user()?->hasPermission('manage_sales/order_payment') ?? false;

    $registry = app(\App\Channels\ChannelRegistry::class);

    $src = trim((string) $order->channel);
    $isChannel = $src !== '';
    $chanLabel = $isChannel ? ($registry->resolveChannelLabel($src) ?: ucfirst((string) strtok($src, ':'))) : 'Manual';
    $storeLabel = $isChannel ? \App\Support\StoreLabel::of($chanLabel, (string) $order->store_name) : 'Manual';

    $orderRef = $order->channel_order_id
        ? $registry->resolveOrderRef((string) $order->channel, (string) $order->channel_order_id)
        : null;
    $refUrl = $orderRef['url'] ?? null;
    $refText = $orderRef['display'] ?? (string) $order->channel_order_id;

    $defaultSymbol = \App\Support\Money::defaultSymbol();
    $isForeign = (string) $order->currency_code !== ''
        && strcasecmp((string) $order->currency_code, $defaultCurrency->code ?? \App\Support\Money::defaultCode()) !== 0;
    $orderRate = (float) ($order->currency_value ?: 1);
    $normalized = ! $isForeign || $order->foreign_total !== null;
    $dual = $isForeign && $normalized;

    $payments = $payments ?? collect();
    $totalPaid = (float) ($totalPaid ?? 0);
    $orderTotal = (float) $order->total;
    $balance = $orderTotal - $totalPaid;

    $marginTone = fn (float $pct) => $pct >= 20 ? '' : ($pct >= 10 ? 'is-warn' : 'is-neg');
    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $statusName = $order->status->name ?? null;
    $statusState = $states[\App\Support\OrderStatusTone::for($statusName)] ?? 'neutral';

    $stamp = new \Illuminate\Support\HtmlString(
        '<span>Placed <span class="mono">'.e(\Illuminate\Support\Carbon::parse($order->date_added)->format('Y-m-d H:i')).'</span></span>'
        .($invoice ? '<span aria-hidden="true">&middot;</span><span>Invoice <span class="mono">'.e($invoice->label()).'</span> &middot; '.e($invoice->issued_at->format('j M Y')).'</span>' : '')
    );
@endphp
<x-blotter.page :title="'Order #'.$id" :header="true" :trail="[['Orders', route('orders.index')]]" :stamp="$stamp" :legacy-confirm="false" :band="false">
    <x-slot:actions>
        <x-ui.button icon="receipt" :href="route('orders.pdf', $id)" target="_blank" rel="noopener">View PDF</x-ui.button>
        @if ($canManageOrders && ! $invoice)
            <form method="POST" action="{{ route('orders.invoice', $id) }}">
                @csrf
                <x-ui.button type="submit"
                    data-confirm="Give order #{{ $id }} invoice number {{ $nextInvoice }}? Once given, it stays on this order."
                    data-confirm-label="Generate">Generate invoice number</x-ui.button>
            </form>
        @endif
        @if ($canManageOrders)
            <x-ui.button icon="pencil" :href="route('orders.edit', $id)">Edit</x-ui.button>
            <x-ui.row-menu :label="'More actions for order #'.$id" id="order-more">
                <form method="POST" action="{{ route('orders.destroy', $id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete order #'.$id.'?'"
                        data-confirm-text="Its history goes with it, and stock the order took is put back. This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endif
    </x-slot:actions>
    @if ($errors->any() || $isForeign)
        <x-slot:banners>
            @if ($errors->any())
                <x-ui.banner state="bad">
                    @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
                </x-ui.banner>
            @endif
            @if ($isForeign)
                <x-ui.banner state="info" data-currency-note>
                    @if ($normalized)
                        <strong>{{ $order->currency_code }}</strong> order. 1 {{ $order->currency_code }} = <span class="mono">{{ $defaultSymbol }}{{ rtrim(rtrim(number_format($orderRate, 8, '.', ''), '0'), '.') }}</span>.
                        Based on <span class="mono">{{ \Illuminate\Support\Carbon::parse($order->date_added)->format('Y-m-d') }}</span> currency rate.
                    @else
                        <strong>{{ $order->currency_code }}</strong> order. Exchange rate not yet recorded, so the amounts below are shown exactly as they were stored.
                    @endif
                </x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <div class="pform pform--record pform--main-first pform--order oview"
         data-order-detail
         data-order-id="{{ $id }}"
         data-base-url="{{ url('/sales/orders') }}">
        <div class="pform__main">
            @include('sales.orders.show.lines')
            @include('sales.orders.show.profit')
            @include('sales.orders.show.history')
            @include('sales.orders.show.payments')
        </div>
        <aside class="pform__side" aria-label="Order details">
            @include('sales.orders.show.status')
            @include('sales.orders.show.customer')
            @include('sales.orders.show.store')
        </aside>
    </div>
</x-blotter.page>
