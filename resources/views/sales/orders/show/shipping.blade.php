{{-- How the order ships and its tracking number. --}}
<section class="sheet" aria-labelledby="order-shipping-title" data-panel="shipping">
    <div class="sheet__head"><h2 class="sheet__title" id="order-shipping-title">Shipping and Tracking</h2></div>
    @if ($order->shipping_method || $order->tracking_number)
        <div class="kvs">
            @if ($order->shipping_method)
                <div class="kv"><span>Method</span><span>{{ $order->shipping_method }}</span></div>
            @endif
            @if ($order->tracking_number)
                <div class="kv"><span>Tracking number</span><span class="mono">@if ($trackingHref = $order->trackingHref())<a class="ocard__link" href="{{ $trackingHref }}" target="_blank" rel="noopener">{{ $order->tracking_number }}</a>@else{{ $order->tracking_number }}@endif</span></div>
            @endif
        </div>
    @else
        <p class="note">No tracking yet.</p>
    @endif
</section>
