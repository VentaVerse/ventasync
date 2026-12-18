@php
    $canOpenOcOrders = (bool) (auth()->user()?->hasPermission('view_sales/order')
        || auth()->user()?->hasPermission('manage_sales/order'));

    $openCartScopeLabel = null;
    if ((int) ($filters['status'] ?? 0) > 0) {
        foreach ($statuses as $openCartS) {
            if ((int) $openCartS->order_status_id === (int) $filters['status']) {
                $openCartScopeLabel = $openCartS->name;
                break;
            }
        }
    }

    $ordersLine = number_format($orders->total()) . ' ' . ($orders->total() === 1 ? 'order' : 'orders') . (($openCartScopeLabel) ? ' in ' . $openCartScopeLabel : '') . '.';
@endphp
<x-channel.page title="Orders" :line="$ordersLine">
    <div id="opencart-orders-page">
        @include('ext-opencart::orders._panel', [
            'panelBaseUrl' => route('ext.opencart.orders.index', $storeId),
            'panelHiddenParams' => [],
            'panelInHub' => true,
        ])
    </div>
    <x-slot:actions>
        @if($canOpenOcOrders)
            <x-ui.button variant="primary" icon="plus" :href="route('orders.create')">New order</x-ui.button>
        @endif
    </x-slot:actions>
</x-channel.page>
