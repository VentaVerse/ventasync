{{-- The customer's latest orders, as the app's CustomerOrders gives them: number, date placed,
     status and total, each number linking to its order when the app has an order page. --}}
@php
    $shown = $orders->count();
    $total = $orders->total();
@endphp
<section class="sheet sheet--flush" aria-labelledby="customer-orders-title" data-orders>
    <div class="sheet__head">
        <h2 class="sheet__title" id="customer-orders-title">Orders</h2>
        <span class="sheet__meta sheet__tools" data-order-count>@if ($total > $shown){{ $shown }} of {{ number_format($total) }}@else{{ $total }} {{ $total === 1 ? 'order' : 'orders' }}@endif</span>
    </div>
    @if ($shown === 0)
        <x-ui.empty icon="receipt" title="No orders" />
    @else
        <div class="tscroll">
            <table class="table corders">
                <caption class="sr-only">Orders</caption>
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Placed</th>
                        <th class="col-status">Status</th>
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($orders as $order)
                    <tr data-order="{{ $order->id }}">
                        <td>
                            @if ($order->url !== null)
                                <a class="rowlink mono" href="{{ $order->url }}">#{{ $order->number }}</a>
                            @else
                                <span class="mono">#{{ $order->number }}</span>
                            @endif
                        </td>
                        <td><span class="mono">{{ $order->placedAt?->format('Y-m-d') }}</span></td>
                        <td class="col-status">
                            @if (filled($order->status))
                                <x-ui.badge :state="$order->tone">{{ $order->status }}</x-ui.badge>
                            @endif
                        </td>
                        <td class="num"><span class="mono">{{ $order->total }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
