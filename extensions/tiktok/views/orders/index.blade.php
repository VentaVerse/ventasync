@php
    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'ALL'));
    $pendingSub = $pending_sub ?? request()->query('pending_sub', 'to_pack');

    $pendingNav = [
        'to_pack' => 'To Pack',
        'to_handover' => 'To Handover',
    ];

    $scopeLabel = null;
    if ($active_tab === 'TO_SHIP') {
        $scopeLabel = $pendingNav[$pendingSub] ?? ($tabs['TO_SHIP'] ?? null);
    } elseif ($active_tab !== 'ALL') {
        $scopeLabel = $tabs[$active_tab] ?? null;
    }

    $ordersLine = number_format($orders->total()) . ' ' . ($orders->total() === 1 ? 'order' : 'orders') . (($scopeLabel) ? ' in ' . $scopeLabel : '') . '.';
@endphp
<x-channel.page title="Orders" :line="$ordersLine">
    <div id="tiktok-orders-page" data-awb-url="{{ $last_result['awb_url'] ?? '' }}">
        @include('ext-tiktok::orders._panel', [
            'panelBaseUrl' => route('ext.tiktok.orders.index'),
            'panelHiddenParams' => [],
            'panelInHub' => true,
        ])
    </div>
    <x-slot:actions>@stack('fq-actions')</x-slot:actions>
</x-channel.page>
