{{-- The Links tab: the product's categories as chips, each posted as category_ids[], and a
     search over the categories to add one. --}}
@php
    $known = collect($currentCategories ?? []);
    $chosen = old('category_ids', $creating ? [] : $known->pluck('id')->all());
    $categoryErrors = collect($errors->getMessages())->filter(fn ($m, $key) => in_array(explode('.', (string) $key)[0], ['category_ids', 'category_id', 'category_name'], true))->flatten()->unique()->all();
@endphp
<section class="sheet" aria-labelledby="product-categories-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-categories-title">Categories</h2>
    </div>
    @foreach ($categoryErrors as $message)
        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
    @endforeach
    <ul class="cchips" id="category_tags" aria-label="Chosen categories">
        @foreach ($chosen as $catId)
            @php $catName = $known->firstWhere('id', (int) $catId)['name'] ?? 'Category #'.$catId; @endphp
            <li class="cchip fm-tag" data-id="{{ $catId }}">
                <span class="cchip__path">{{ $catName }}</span>
                <input type="hidden" name="category_ids[]" value="{{ $catId }}">
                <button type="button" class="vchip__x" aria-label="Remove {{ $catName }}" data-cat-remove><x-ui.icon name="x" /></button>
            </li>
        @endforeach
    </ul>
    <p class="note cchips__none">In no category.</p>
    <div class="field csearch">
        <span class="label"><label for="category_search">Add a category</label></span>
        <div class="fm-ta">
            <input class="input" type="search" id="category_search" autocomplete="off" placeholder="Search categories">
            <div class="fm-ta__list" id="category_list"></div>
        </div>
        <p class="note note--under">Pick as many as apply.</p>
    </div>
</section>
