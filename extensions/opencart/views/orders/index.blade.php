@extends('layouts.channel')
@section('title', $storeLabel . ' Orders')
@section('breadcrumb', 'Orders')

@section('content')
@php
    $canManageOcOrders = auth()->user()?->hasPermission('manage_sales/order') ?? false;

    $openCartScopeLabel = null;
    if ((int) ($filters['status'] ?? 0) > 0) {
        foreach ($statuses as $openCartS) {
            if ((int) $openCartS->order_status_id === (int) $filters['status']) {
                $openCartScopeLabel = $openCartS->name;
                break;
            }
        }
    }
@endphp

<div id="opencart-orders-page" class="co-page" data-desk-scope>

<div class="x-list-head">
    <div>
        <h1 class="x-page-title">Orders</h1>
        <p class="x-page-sub">
            {{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'order' : 'orders' }}@if($openCartScopeLabel) in {{ $openCartScopeLabel }}@endif
        </p>
    </div>
    @if($canManageOcOrders)
        <x-blotter.button variant="primary" :href="route('orders.create')">New order</x-blotter.button>
    @endif
</div>
@php
    echo "\n\n";
@endphp@include('ext-opencart::orders._panel', [
    'panelBaseUrl' => route('ext.opencart.orders.index', $storeId),
    'panelHiddenParams' => [],
])

</div>
@endsection
