@php
    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'ALL'));
    $spHeadScope = $tabs[$active_tab] ?? $active_tab;
    if ($active_tab === 'PENDING') {
        $spHeadScope = ['to_pack' => 'To Pack', 'to_handover' => 'To Handover'][$pendingSub ?? ''] ?? $spHeadScope;
    }
    $spScope = ($active_tab !== 'ALL' && isset($tabs[$active_tab])) ? $spHeadScope : null;

    $ordersLine = number_format($orders->total()) . ' ' . ($orders->total() === 1 ? 'order' : 'orders') . ($spScope !== null ? ' in ' . $spScope : '') . '.';
@endphp
<x-channel.page title="Orders" :line="$ordersLine">
    <div id="shopee-orders-page">
        @include('ext-shopee::orders._panel', [
            'panelBaseUrl' => route('ext.shopee.orders.index'),
            'panelHiddenParams' => [],
            'panelInHub' => true,
        ])
    </div>
    <x-slot:actions>@stack('fq-actions')</x-slot:actions>
</x-channel.page>
