{{-- Where the order came from, with the store's order number opening the channel's order page. --}}
<section class="sheet card" aria-labelledby="order-store-title" data-panel="store">
    <div class="sheet__head"><h2 class="sheet__title" id="order-store-title">Store</h2></div>
    <div class="kvs">
        <div class="kv"><span>Store</span><span>{{ $storeLabel }}</span></div>
        @if ($order->channel_order_id)
            <div class="kv"><span>Store order</span><span class="mono">@if ($refUrl)<a class="ocard__link" href="{{ $refUrl }}">{{ $refText }}</a>@else{{ $refText }}@endif</span></div>
        @endif
        <div class="kv"><span>Placed</span><span class="mono">{{ \Illuminate\Support\Carbon::parse($order->date_added)->format('Y-m-d H:i') }}</span></div>
        @if ($isForeign)
            <div class="kv"><span>Currency</span><span class="mono">{{ $order->currency_code }}</span></div>
        @endif
    </div>
</section>
