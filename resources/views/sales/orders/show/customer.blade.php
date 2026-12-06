{{-- Who bought: the name with its customer group, then how to reach them. --}}
@php
    $group = trim((string) ($order->customer_group ?? ''));
    $tin = trim((string) $order->customer_tin);
@endphp
<section class="sheet" aria-labelledby="order-customer-title" data-panel="customer">
    <div class="sheet__head"><h2 class="sheet__title" id="order-customer-title">Customer</h2></div>
    <div class="owho">
        <p class="owho__name">
            <strong>{{ trim($order->firstname.' '.$order->lastname) ?: 'Guest' }}</strong>
            @if ($group !== '')<x-ui.badge title="Customer group" data-customer-group>{{ $group }}</x-ui.badge>@endif
        </p>
        @if ($order->email)<p class="note"><a class="ocard__link" href="mailto:{{ $order->email }}">{{ $order->email }}</a></p>@endif
        @if ($order->telephone)<p class="note mono">{{ $order->telephone }}</p>@endif
        @if ($tin !== '')<p class="note">TIN <span class="mono">{{ $tin }}</span></p>@endif
    </div>
</section>
