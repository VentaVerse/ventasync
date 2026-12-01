{{-- The Variations tab: up to two Variations, each with its values, and the grid of the rows they
     make (variations_fields, which builds the posted fields on save). --}}
<section class="sheet" aria-labelledby="product-variations-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-variations-title">Variations</h2>
    </div>
    <p class="note pvars__note">
        @if ($creating)
            Add a Variation and this product's quantity becomes the total of its Variation quantities. Every Variation needs its own SKU.
        @else
            With Variations, this product's quantity is the total of its Variation quantities. A Variation can go negative if it is oversold. Every Variation needs its own SKU.
        @endif
    </p>
    @foreach ($variationErrors as $message)
        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
    @endforeach
    @include('catalog.products.partials.variations_fields')
</section>
