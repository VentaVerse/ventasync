{{-- Customer, Shipping, Billing and Payment method, each a side card shown when it has something. --}}
@php
    $addressLines = function (string $prefix) use ($order): array {
        $get = fn (string $k) => trim((string) ($order->{$prefix.'_'.$k} ?? ''));
        return array_values(array_filter([
            trim($get('firstname').' '.$get('lastname')),
            $get('company'),
            $get('address_1'),
            $get('address_2'),
            trim($get('city').' '.$get('postcode')),
            $get('zone'),
            $get('country'),
        ], fn ($line) => $line !== ''));
    };
    $billing = $addressLines('payment');
    $shipping = $addressLines('shipping');
    $group = trim((string) ($order->customer_group ?? ''));
    $tin = trim((string) $order->customer_tin);
@endphp
<section class="sheet card" aria-labelledby="order-customer-title" data-panel="customer">
    <div class="sheet__head"><h2 class="sheet__title" id="order-customer-title">Customer</h2></div>
    <p class="note note--ink">{{ trim($order->firstname.' '.$order->lastname) ?: 'Guest' }}</p>
    @if ($group !== '')<p class="note" data-customer-group>Customer group <span class="ocard__v">{{ $group }}</span></p>@endif
    @if ($order->email)<p class="note"><a class="ocard__link" href="mailto:{{ $order->email }}">{{ $order->email }}</a></p>@endif
    @if ($order->telephone)<p class="note mono">{{ $order->telephone }}</p>@endif
    @if ($tin !== '')<p class="note">TIN <span class="mono">{{ $tin }}</span></p>@endif
</section>
@if (count($shipping) || $order->shipping_method || $order->tracking_number)
    <section class="sheet card" aria-labelledby="order-shipping-title" data-panel="shipping">
        <div class="sheet__head"><h2 class="sheet__title" id="order-shipping-title">Shipping</h2></div>
        @foreach ($shipping as $line)<p class="note">{{ $line }}</p>@endforeach
        @if ($order->shipping_method || $order->tracking_number)
            <div class="kvs kvs--after">
                @if ($order->shipping_method)
                    <div class="kv"><span>Method</span><span>{{ $order->shipping_method }}</span></div>
                @endif
                @if ($order->tracking_number)
                    <div class="kv"><span>Tracking</span><span class="mono">@if ($trackingHref = $order->trackingHref())<a class="ocard__link" href="{{ $trackingHref }}" target="_blank" rel="noopener">{{ $order->tracking_number }}</a>@else{{ $order->tracking_number }}@endif</span></div>
                @endif
            </div>
        @endif
    </section>
@endif
@if (count($billing))
    <section class="sheet card" aria-labelledby="order-billing-title" data-panel="billing">
        <div class="sheet__head"><h2 class="sheet__title" id="order-billing-title">Billing</h2></div>
        @foreach ($billing as $line)<p class="note">{{ $line }}</p>@endforeach
    </section>
@endif
@if ($order->payment_method)
    <section class="sheet card" aria-labelledby="order-payment-title" data-panel="payment">
        <div class="sheet__head"><h2 class="sheet__title" id="order-payment-title">Payment method</h2></div>
        <p class="note">{{ $order->payment_method }}</p>
    </section>
@endif
