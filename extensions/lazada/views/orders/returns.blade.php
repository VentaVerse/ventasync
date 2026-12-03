@php
    $rtTabs = $tabs ?? [];
    $rtTab = strtoupper((string) ($active_tab ?? 'ALL'));
    $rtLine = number_format($orders->total()) . ' ' . ($orders->total() === 1 ? 'return' : 'returns')
        . (($rtTab !== 'ALL' && isset($rtTabs[$rtTab])) ? ' in ' . $rtTabs[$rtTab] : '') . '.';
@endphp
<x-channel.page title="Returns and refunds" :line="$rtLine">
    <div id="lazada-returns-page">
        @include('ext-lazada::orders._returns_panel', ['panelInHub' => true])
    </div>
    <x-slot:actions>@stack('fq-actions')</x-slot:actions>
</x-channel.page>
