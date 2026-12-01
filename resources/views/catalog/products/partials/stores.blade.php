{{-- VentaSync's Stores tab: this product's listing on each store that offers one, from the channels
     (ChannelRegistry::productActions), only those the user may open. --}}
<section class="sheet sheet--flush" aria-labelledby="product-stores-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-stores-title">Stores</h2>
        <span class="sheet__meta mono">{{ count($storeLinks) }}</span>
    </div>
    <ul class="pstores">
        @foreach ($storeLinks as $link)
            <li class="pstores__row">
                <x-ui.icon name="bag" />
                <a class="rowlink" href="{{ $link['url'] }}">{{ $link['label'] }}</a>
                <x-ui.icon name="chevron-right" class="icon pstores__go" />
            </li>
        @endforeach
    </ul>
</section>
