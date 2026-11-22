@extends('layouts.channel')
@section('title', $storeLabel . ' Orders')
@section('breadcrumb', 'Orders')

@section('content')
@php
    $wcStatus = (string) ($filters['status'] ?? '');
    $wcScopeLabel = $wcStatus !== '' ? \App\Support\ChannelStatusTone::labelFor('magento.orders', $wcStatus) : null;
@endphp

<div id="magento-orders-page" class="co-page" data-desk-scope>

<div class="x-list-head">
    <div>
        <h1 class="x-page-title">Orders</h1>
        <p class="x-page-sub">
            {{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'order' : 'orders' }}@if($wcScopeLabel) in {{ $wcScopeLabel }}@endif
        </p>
    </div>
</div>

@include('ext-magento::orders._panel', [
    'panelBaseUrl' => route('ext.magento.orders.index', ['store' => $storeId]),
    'panelHiddenParams' => [],
])

</div>
@endsection
