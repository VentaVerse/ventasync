@php
    $canManage = auth()->user()?->hasPermission('manage_magento/listing') ?? false;
    $rows = $fetched['rows'] ?? [];
    $storeLabel = $setting->store_name ?: 'Magento';
    $importUrl = route('ext.magento.products.import', ['store' => $setting->id]);
    $line = $fetched !== null
        ? 'Read ' . number_format($fetched['found']) . ' ' . ($fetched['found'] === 1 ? 'product' : 'products') . ' on the store just now; '
            . (count($rows) === 0 ? 'all of them match your Master Catalog.' : number_format(count($rows)) . ' ' . (count($rows) === 1 ? 'is' : 'are') . ' not in your Master Catalog.')
        : null;
@endphp
<x-channel.page :title="'Import from ' . $storeLabel" :line="$line">
    @if($canManage && ($fetched !== null || $fetchError))
        <x-slot:actions>
            <form method="GET" action="{{ $importUrl }}" data-slow-action>
                <input type="hidden" name="fetch" value="1">
                <x-ui.button type="submit">Fetch again</x-ui.button>
            </form>
        </x-slot:actions>
    @endif
    @if($fetched !== null && !empty($fetched['truncated']))
        <x-slot:banners>
            <x-ui.banner state="info">The store holds more than that; only the first {{ number_format($fetched['found']) }} were read. Import or link some of these, then fetch again for the rest.</x-ui.banner>
        </x-slot:banners>
    @endif

<div class="chp chp-import">
@if($canManage)
    @if($fetchError)
        <x-ui.banner state="bad">{{ $fetchError }}</x-ui.banner>
    @elseif($fetched === null)
        <section class="sheet" aria-label="Import from {{ $storeLabel }}">
            <x-ui.empty icon="upload" title="Nothing fetched yet" line="Read what is listed on the store and bring anything missing into your Master Catalog.">
                <form method="GET" action="{{ $importUrl }}" data-slow-action>
                    <input type="hidden" name="fetch" value="1">
                    <x-ui.button type="submit" variant="primary">Fetch from {{ $storeLabel }}</x-ui.button>
                </form>
            </x-ui.empty>
        </section>
    @elseif(count($rows) === 0)
        <section class="sheet" aria-label="Import from {{ $storeLabel }}">
            <x-ui.empty icon="check-circle" title="Everything matches" line="Every product on the store already maps to an SKU in your Master Catalog. Nothing to import." />
        </section>
    @else
        <p class="note chp-import__lead">These products exist on the store but not in your Master Catalog. <x-channel.help label="How importing works">Import one, or tick several and import them together, to create the real product in your Master Catalog, details, variations and images included. Or link it to a Master Catalog product it already is.</x-channel.help></p>

        <x-ui.table caption="Store products not in your Master Catalog" :rows="false" class="chp-import__table">
            <x-slot:bulk>
                <div class="bulk" data-import-bar hidden role="region" aria-label="Selected products">
                    <span class="bulk__count" aria-live="polite"><span data-import-count>0</span> selected</span>
                    <form id="cc-import-selected" method="POST" action="{{ route('ext.magento.products.import_selected', ['store' => $setting->id]) }}" data-slow-action
                          data-confirm="Import the selected products into your Master Catalog?"
                          data-confirm-one="Import the selected product into your Master Catalog? A real product is created there, with name, price, stock, variations and images, and linked. Nothing changes on the store."
                          data-confirm-many="Import the :n selected products into your Master Catalog? A real product is created there for each one, with name, price, stock, variations and images, and linked. Nothing changes on the store."
                          data-confirm-label="Import">
                        @csrf
                        <x-ui.button type="submit" size="row" variant="primary" data-import-selected-button>Import selected</x-ui.button>
                    </form>
                </div>
            </x-slot:bulk>
            <x-slot:head>
                <tr>
                    <th class="col-check"><label class="checkcell"><input type="checkbox" class="check" data-import-check-all aria-label="Select all for import"></label></th>
                    <th>Store product</th>
                    <th class="chp-import__sku hide-phone">SKU</th>
                    <th class="chp-import__link">Master Catalog product</th>
                    <th class="chp-import__act"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @foreach($rows as $row)
                <tr data-import-row>
                    <td class="col-check">
                        <label class="checkcell"><input type="checkbox" class="check" form="cc-import-selected" name="refs[]" value="{{ $row['ref'] }}" data-import-check aria-label="Select {{ $row['name'] ?: $row['sku'] }} for import"></label>
                    </td>
                    <td data-label="Store product">
                        <div class="pname">
                            @if($row['image_url'])
                                <img class="thumb" src="{{ $row['image_url'] }}" alt="" loading="lazy" decoding="async" width="36" height="36" data-thumb>
                            @else
                                <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                            @endif
                            <span class="pname__text">
                                <span class="pname__name">{{ $row['name'] ?: 'Unnamed product' }}</span>
                                <span class="pname__sub"><span class="mono">Store ID {{ $row['ref'] }}</span>@if(($row['variants'] ?? 0) > 0)<span>{{ $row['variants'] }} {{ $row['variants'] === 1 ? 'variation' : 'variations' }}</span>@endif</span>
                            </span>
                        </div>
                    </td>
                    <td class="chp-import__sku hide-phone" data-label="SKU">
                        @if($row['sku'])
                            <span class="mono">{{ $row['sku'] }}</span>
                        @else
                            <span class="ink-3">None</span>
                        @endif
                    </td>
                    <td class="chp-import__link" data-label="Master Catalog product">
                        <form method="POST" action="{{ route('ext.magento.products.link_item', ['store' => $setting->id]) }}"
                              class="chp-link" data-unmatched-link
                              data-item-name="{{ $row['name'] ?? '' }}"
                              data-item-skus="{{ implode('|', $row['skus'] ?? array_filter([$row['sku'] ?? ''])) }}"
                              data-search-url="{{ route('ext.magento.products.search_catalog', ['store' => $setting->id]) }}">
                            @csrf
                            <input type="hidden" name="ref" value="{{ $row['ref'] }}">
                            <input type="hidden" name="sku" value="{{ $row['sku'] }}">
                            <div class="chp-ta">
                                <input type="text" class="input input--row" data-unmatched-search
                                       placeholder="Search name or SKU" autocomplete="off"
                                       aria-label="Search the Master Catalog for the product this store product is">
                                <div class="chp-ta__list" data-unmatched-results role="listbox" aria-label="Master Catalog matches"></div>
                            </div>
                            <input type="hidden" name="product_id" value="" data-unmatched-id>
                            <x-ui.button type="submit" size="row" disabled data-unmatched-submit>Link</x-ui.button>
                        </form>
                    </td>
                    <td class="chp-import__act">
                        <form method="POST" action="{{ route('ext.magento.products.import_one', ['store' => $setting->id]) }}" data-slow-action
                              data-confirm="Import this store product into your Master Catalog? A real product is created there, with name, price, stock, variations and images, and linked to the store product. Nothing changes on the store." data-confirm-label="Import">
                            @csrf
                            <input type="hidden" name="ref" value="{{ $row['ref'] }}">
                            <x-ui.button type="submit" size="row" variant="primary">Import</x-ui.button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        @include('partials.channel-import-pager')
    @endif
@else
    <section class="sheet" aria-label="Import from {{ $storeLabel }}">
        <x-ui.empty icon="lock" title="Importing needs the Magento manage permission." />
    </section>
@endif
</div>

<x-channel.import-progress :name="$storeLabel" />
</x-channel.page>
