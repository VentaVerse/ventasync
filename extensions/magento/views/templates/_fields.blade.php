<section class="fm-section">
    <div class="fm-section__head">
        <h2 class="fm-section__title">Category</h2>
    </div>
    <div class="fm-fields">
        @include('partials.category-tree-pick', [
            'refreshUrl' => (! isset($canManage) || $canManage) ? route('ext.magento.listing-templates.refresh_list', ['store' => \App\Channels\Listings\ListingStore::id('magento'), 'list' => 'categories']) : null,
            'name' => 'magento_category_id',
            'id' => 'lt-category',
            'label' => 'Category',
            'value' => (int) old('magento_category_id', $template->magento_category_id ?? 0),
            'valueLabel' => '',
            'channel' => 'magento',
            'storeId' => $storeId,
            'searchUrl' => route('ext.magento.listings.category_search', ['store' => $storeId]),
            'childrenUrl' => route('ext.magento.listings.category_children', ['store' => $storeId]),
            'pathUrl' => route('ext.magento.listings.category_path', ['store' => $storeId]),
            'canManage' => $canManage,
            'required' => false,
        ])
    </div>
</section>
