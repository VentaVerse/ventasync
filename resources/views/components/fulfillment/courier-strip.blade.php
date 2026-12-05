@props([
    'tally',
    'selfUrl',
])
@php
    $items = $tally['items'] ?? [];
    $active = (string) ($tally['active'] ?? '');
    $links = $items === [] ? [] : [['label' => 'All couriers', 'count' => (int) ($tally['total'] ?? 0), 'url' => $selfUrl([], ['page', 'courier']), 'current' => $active === '']];
    foreach ($items as $key => $item) {
        $links[] = ['label' => $item['label'], 'count' => $item['count'], 'url' => $selfUrl(['courier' => $key], ['page']), 'current' => $active === (string) $key];
    }
@endphp
<x-fulfillment.pills :links="$links" label="Courier" lead="Courier" size="step" />
