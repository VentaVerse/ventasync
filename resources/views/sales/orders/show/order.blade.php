{{-- The order at a glance: what it came to, how it was paid and how it ships. --}}
<section class="sheet" aria-labelledby="order-facts-title" data-panel="order">
    <div class="sheet__head"><h2 class="sheet__title" id="order-facts-title">Order</h2></div>
    <dl class="ofacts">
        <div class="ofacts__total">
            <dt>Total</dt>
            <dd class="mono"><x-money :php="$order->total" :foreign="$dual ? $order->foreign_total : null" :foreign-code="$order->currency_code" /></dd>
        </div>
        <div>
            <dt>Payment method</dt>
            <dd>{{ $order->payment_method ?: '-' }}</dd>
        </div>
        <div>
            <dt>Shipping</dt>
            <dd>{{ $order->shipping_method ?: '-' }}</dd>
        </div>
    </dl>
</section>
