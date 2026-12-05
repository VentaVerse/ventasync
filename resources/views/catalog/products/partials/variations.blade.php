{{-- The Variations tab: up to two Variations, each with its values, and the grid of the rows they
     make (variations_fields, which builds the posted fields on save). --}}
<section class="sheet" aria-labelledby="product-variations-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-variations-title">Variations</h2>
    </div>
    @foreach ($variationErrors as $message)
        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
    @endforeach
    @include('catalog.products.partials.variations_fields')
</section>
