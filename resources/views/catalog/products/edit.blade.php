{{-- The product page, one view for a new product ($product null, from create.blade.php) and for one
     product. A record editor in the kit's shape: Save in the header and in the save bar, the tabs
     General, Images, Links and Variations, then VentaSync's own Stores tab, beside the side
     panel's Status, Stock and Shipping cards. All of it sits in the one form. A form that came back
     with errors opens the tab of the first error and marks each tab that has one. --}}
@php
    $product ??= null;
    $creating = $product === null;
    $formId = 'product-form';
    $list = route('products.index');
    $backUrl = $creating ? $list : \App\Support\BackTo::safe(old('_return', $returnUrl ?? null), $list);
    $title = $creating ? 'New product' : ($product->name ?: 'Untitled product');

    $trim = function ($v) {
        $s = (string) ($v ?? '0');
        if (! str_contains($s, '.')) return $s === '' ? '0' : $s;
        $s = rtrim(rtrim($s, '0'), '.');
        return ($s === '' || $s === '-') ? '0' : $s;
    };

    $stamp = null;
    $menuLinks = [];
    $storeLinks = [];
    $stockBreakdown = null;
    if (! $creating) {
        $stamp = new \Illuminate\Support\HtmlString(
            '<span class="mono">'.e($product->sku ?: 'No SKU').'</span>'
            .'<span aria-hidden="true">&middot;</span><span>ID <span class="mono">'.e($product->product_id).'</span></span>'
            .($product->date_added ? '<span aria-hidden="true">&middot;</span><span>Added <span class="mono">'.e(\Carbon\Carbon::parse($product->date_added)->format('Y-m-d')).'</span></span>' : '')
        );
        $menuLinks = [
            ['label' => 'Sales history', 'url' => route('products.sales', $product->product_id), 'icon' => 'receipt'],
            ['label' => 'Stock history', 'url' => route('products.stock_history', $product->product_id), 'icon' => 'history'],
        ];
        $user = auth()->user();
        $storeLinks = array_values(array_filter(
            app(\App\Channels\ChannelRegistry::class)->productActions((int) $product->product_id),
            fn ($a) => empty($a['permission']) || ($user && $user->hasPermission($a['permission']))
        ));
        foreach (app(\App\Channels\ChannelRegistry::class)->productStockDetailContributors() as $contributor) {
            $line = $contributor->stockBreakdownFor((int) $product->product_id);
            if ($line !== null) { $stockBreakdown = $line; break; }
        }
    }

    $tabs = ['general' => 'General', 'images' => 'Images', 'links' => 'Links', 'variations' => 'Variations'];
    if ($storeLinks !== []) {
        $tabs['stores'] = 'Stores';
    }

    $tabOf = function (string $key): ?string {
        $root = explode('.', $key)[0];
        return match (true) {
            in_array($root, ['name', 'sku', 'brand_id', 'brand_name', 'description', 'status', 'quantity', 'reorder_level', 'weight', 'length', 'width', 'height', 'price', 'cost', 'cost_amount', 'cost_percentage', 'cost_additional'], true) => 'general',
            in_array($root, ['images_json', 'video_path', 'video_name', 'video_ai'], true) => 'images',
            in_array($root, ['category_ids', 'category_id', 'category_name'], true) => 'links',
            in_array($root, ['variation_types', 'variation_type_name', 'values', 'type1_name', 'type2_name', 'type1_values', 'type2_values', 'combinations', '_variations_format'], true) => 'variations',
            default => null,
        };
    };
    $failed = $errors->any();
    $errorTabs = [];
    $loose = [];
    if ($failed) {
        foreach ($errors->getMessages() as $key => $messages) {
            $tab = $tabOf((string) $key);
            if ($tab === null) {
                array_push($loose, ...$messages);
            } elseif (! in_array($tab, $errorTabs, true)) {
                $errorTabs[] = $tab;
            }
        }
        $errorTabs = array_values(array_filter(array_keys($tabs), fn ($k) => in_array($k, $errorTabs, true)));
    }
    $open = $errorTabs[0] ?? 'general';
    $saveLabel = $creating ? 'Create product' : 'Save';
    $oldImages = json_decode((string) old('images_json', ''), true);
    $oldRows = old('combinations') ?? old('values');
    $counts = [
        'images' => is_array($oldImages) && $oldImages !== [] ? count(array_filter($oldImages)) : count($productImages ?? []),
        'variations' => $failed && is_array($oldRows) ? count($oldRows) : count($existingCombinations ?? []),
    ];
    $variationErrors = collect($errors->getMessages())->filter(fn ($m, $key) => $tabOf((string) $key) === 'variations')->flatten()->unique()->values()->all();
@endphp
<x-blotter.page :title="$title" :header="true" :trail="[['Products', $backUrl]]" :stamp="$stamp" :legacy-confirm="false" :band="false">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="product-more">
                @foreach ($menuLinks as $link)
                    <x-ui.menu-item :href="$link['url']" :icon="$link['icon']">{{ $link['label'] }}</x-ui.menu-item>
                @endforeach
                <hr class="menu__sep">
                <form method="POST" action="{{ route('products.destroy', $product->product_id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$product->name.'?'"
                        :data-confirm-text="trim('This cannot be undone. '.($channelNote ?? ''))"
                        data-confirm-label="Delete">Delete product</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed>
                <strong>Nothing was saved. Check the fields marked below.</strong>
                @foreach (array_unique($loose) as $message)
                    <p>{{ $message }}</p>
                @endforeach
            </x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="tabs" role="tablist" aria-label="Product sections" data-tabs="tab">
        @foreach ($tabs as $key => $label)
            <button type="button" class="tab" role="tab" id="product-tab-{{ $key }}" aria-controls="product-panel-{{ $key }}" data-tab="{{ $key }}"
                aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}"
                @if ($failed && $key === $open) data-tab-start @endif>
                {{ $label }}
                @isset($counts[$key])
                    <span class="tab__count" @if ($counts[$key] === 0) hidden @endif data-tab-count="{{ $key }}">{{ $counts[$key] }}</span>
                @endisset
                @if (in_array($key, $errorTabs, true))
                    <span class="tab__error" aria-hidden="true"></span><span class="sr-only">(has errors)</span>
                @endif
            </button>
        @endforeach
    </div>

    <form id="{{ $formId }}" method="POST" novalidate
          action="{{ $creating ? route('products.store') : route('products.update', $product->product_id) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif
          data-product-form
          data-brand-store-url="{{ route('api.catalog.brands.store') }}">
        @csrf
        @unless ($creating)
            @method('PUT')
            <input type="hidden" name="_return" value="{{ $backUrl }}">
        @endunless

        <div class="pform" data-tab-host data-active-tab="{{ $open }}">
            @include('catalog.products.partials.side')
            <div class="pform__main">
                <div class="pform__panel" role="tabpanel" id="product-panel-general" aria-labelledby="product-tab-general" @if ($open !== 'general') hidden @endif>
                    @include('catalog.products.partials.general')
                </div>
                <div class="pform__panel" role="tabpanel" id="product-panel-images" aria-labelledby="product-tab-images" @if ($open !== 'images') hidden @endif>
                    @include('catalog.products.partials.images')
                </div>
                <div class="pform__panel" role="tabpanel" id="product-panel-links" aria-labelledby="product-tab-links" @if ($open !== 'links') hidden @endif>
                    @include('catalog.products.partials.links')
                </div>
                <div class="pform__panel" role="tabpanel" id="product-panel-variations" aria-labelledby="product-tab-variations" @if ($open !== 'variations') hidden @endif>
                    @include('catalog.products.partials.variations')
                </div>
                @if ($storeLinks !== [])
                    <div class="pform__panel" role="tabpanel" id="product-panel-stores" aria-labelledby="product-tab-stores" hidden>
                        @include('catalog.products.partials.stores')
                    </div>
                @endif
            </div>
        </div>
    </form>

    @include('catalog.products.partials.wysiwyg')
    @push('admin-head')
        @stack('styles')
    @endpush
    @push('admin-scripts')
        @stack('scripts')
    @endpush
</x-blotter.page>
