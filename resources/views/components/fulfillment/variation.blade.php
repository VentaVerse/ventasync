@props(['sku' => null, 'fallback' => null, 'order' => null, 'name' => null])
@php $pairs = \App\Support\OrderSnapshot::savedPairs($order ? (int) $order : null, $sku, $name) ?? \App\Support\CatalogVariations::pairsFor($sku, $fallback); @endphp
@foreach($pairs as $pair)
    <span {{ $attributes->merge(['class' => 'fq-var']) }}>
        @if($pair['name'] !== '')<span class="fq-var__name">{{ $pair['name'] }}</span>@endif<span class="fq-var__value">{{ $pair['value'] }}</span>
    </span>
@endforeach
