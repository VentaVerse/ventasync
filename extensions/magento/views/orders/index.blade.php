@php
    $wcStatus = (string) ($filters['status'] ?? '');
    $wcScopeLabel = $wcStatus !== '' ? \App\Support\ChannelStatusTone::labelFor('magento.orders', $wcStatus) : null;

    $ordersLine = number_format($orders->total()) . ' ' . ($orders->total() === 1 ? 'order' : 'orders') . (($wcScopeLabel) ? ' in ' . $wcScopeLabel : '') . '.';
@endphp
<x-channel.page title="Orders" :line="$ordersLine">
    <div id="magento-orders-page">
        @include('ext-magento::orders._panel', [
            'panelBaseUrl' => route('ext.magento.orders.index', ['store' => $storeId]),
            'panelHiddenParams' => [],
            'panelInHub' => true,
        ])
    </div>
    <x-slot:actions>@stack('fq-actions')</x-slot:actions>
</x-channel.page>
