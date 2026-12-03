@php
    $vtStatus = (string) ($filters['status'] ?? '');
    $vtTab = strtoupper((string) ($active_tab ?? 'TO_SHIP'));
    $vtScopeLabel = $vtStatus !== ''
        ? \App\Support\ChannelStatusTone::labelFor('ventacart.orders', $vtStatus)
        : ($vtTab === 'TO_SHIP'
            ? (['to_pack' => 'To Pack', 'to_handover' => 'To Handover'][$pending_subtab ?? 'to_pack'] ?? 'To Ship')
            : ($vtTab === 'ALL' ? null : ($tabs[$vtTab] ?? null)));

    $ordersLine = number_format($orders->total()) . ' ' . ($orders->total() === 1 ? 'order' : 'orders') . (($vtScopeLabel) ? ' in ' . $vtScopeLabel : '') . '.';
@endphp
<x-channel.page title="Orders" :line="$ordersLine">
    <div id="ventacart-orders-page">
        @include('ext-ventacart::orders._panel', [
            'panelBaseUrl' => route('ext.ventacart.orders.index', $storeId),
            'panelHiddenParams' => [],
            'panelInHub' => true,
        ])
    </div>
    <x-slot:actions>@stack('fq-actions')</x-slot:actions>
</x-channel.page>
