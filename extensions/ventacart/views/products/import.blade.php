@php
    $canManage = auth()->user()?->hasPermission('manage_ventacart/listing') ?? false;
    $rows = $fetched['rows'] ?? [];
    $storeLabel = $setting->store_name ?: 'VentaCart';
    $line = $fetched !== null
        ? 'Read ' . number_format($fetched['found']) . ' ' . ($fetched['found'] === 1 ? 'item' : 'items') . ' on the store just now; '
            . (count($rows) === 0 ? 'all of them match your Master Catalog.' : number_format(count($rows)) . ' ' . (count($rows) === 1 ? 'is' : 'are') . ' not in your Master Catalog.')
        : null;
@endphp
<x-channel.page :title="'Import from ' . $storeLabel" :line="$line">
    @if($canManage && ($fetched !== null || $fetchError))
        <x-slot:actions>
            <form method="GET" action="{{ route('ext.ventacart.products.import', $store) }}" data-slow-action>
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
                <form method="GET" action="{{ route('ext.ventacart.products.import', $store) }}" data-slow-action>
                    <input type="hidden" name="fetch" value="1">
                    <x-ui.button type="submit" variant="primary">Fetch from {{ $storeLabel }}</x-ui.button>
                </form>
            </x-ui.empty>
        </section>
    @elseif(count($rows) === 0)
        <section class="sheet" aria-label="Import from {{ $storeLabel }}">
            <x-ui.empty icon="check-circle" title="Everything matches" line="Every item on the store already maps to an SKU in your Master Catalog. Nothing to import." />
        </section>
    @else
        <p class="note chp-import__lead">These items exist on the store but not in your Master Catalog. <x-channel.help label="How importing works">Import one, or tick several and import them together, to create the real product in your Master Catalog, details, variations and images included. Or link it to a Master Catalog product it already is.</x-channel.help></p>

        <x-ui.table caption="Store items not in your Master Catalog" :rows="false" class="chp-import__table">
            <x-slot:bulk>
                <div class="bulk" data-import-bar hidden role="region" aria-label="Selected items">
                    <span class="bulk__count" aria-live="polite"><span data-import-count>0</span> selected</span>
                    <form id="cc-import-selected" method="POST" action="{{ route('ext.ventacart.products.import_selected', $store) }}" data-slow-action
                          data-confirm="Import the selected items into your Master Catalog?"
                          data-confirm-one="Import the selected item into your Master Catalog? A real product is created there, with name, price, stock, variations and images, and linked. Nothing changes on the store."
                          data-confirm-many="Import the :n selected items into your Master Catalog? A real product is created there for each one, with name, price, stock, variations and images, and linked. Nothing changes on the store."
                          data-confirm-label="Import">
                        @csrf
                        <x-ui.button type="submit" size="row" variant="primary" data-import-selected-button>Import selected</x-ui.button>
                    </form>
                </div>
            </x-slot:bulk>
            <x-slot:head>
                <tr>
                    <th class="col-check"><label class="checkcell"><input type="checkbox" class="check" data-import-check-all aria-label="Select all for import"></label></th>
                    <th>Store item</th>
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
                    <td data-label="Store item">
                        <div class="pname">
                            @if($row['image_url'])
                                <img class="thumb" src="{{ $row['image_url'] }}" alt="" loading="lazy" decoding="async" width="36" height="36" data-thumb>
                            @else
                                <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                            @endif
                            <span class="pname__text">
                                <span class="pname__name">{{ $row['name'] ?: 'Unnamed item' }}</span>
                                @if(($row['variants'] ?? 0) > 0)
                                    <span class="pname__sub">{{ $row['variants'] }} {{ $row['variants'] === 1 ? 'variation' : 'variations' }}</span>
                                @endif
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
                        <form method="POST" action="{{ route('ext.ventacart.products.link_item', $store) }}"
                              class="chp-link"
                              data-unmatched-link
                              data-item-name="{{ $row['name'] ?? '' }}"
                              data-item-skus="{{ implode('|', $row['skus'] ?? array_filter([$row['sku'] ?? ''])) }}"
                              data-search-url="{{ route('ext.ventacart.products.search_catalog', $store) }}">
                            @csrf
                            <input type="hidden" name="ref" value="{{ $row['ref'] }}">
                            <input type="hidden" name="channel_id" value="{{ $row['channel_id'] ?? '' }}">
                            <div class="chp-ta">
                                <input type="text" class="input input--row" data-unmatched-search
                                       placeholder="Search name or SKU" autocomplete="off"
                                       aria-label="Search the Master Catalog for the product this store item is">
                                <div class="chp-ta__list" data-unmatched-results role="listbox" aria-label="Master Catalog matches"></div>
                            </div>
                            <input type="hidden" name="product_id" value="" data-unmatched-id>
                            <x-ui.button type="submit" size="row" disabled data-unmatched-submit>Link</x-ui.button>
                        </form>
                    </td>
                    <td class="chp-import__act">
                        <form method="POST" action="{{ route('ext.ventacart.products.import_one', $store) }}" data-slow-action
                              data-confirm="Import this store item into your Master Catalog? A real product is created there, with name, price, stock, variations and images, and linked to the store item. Nothing changes on the store." data-confirm-label="Import">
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
        <x-ui.empty icon="lock" title="Importing needs the VentaCart manage permission." />
    </section>
@endif
</div>

<x-channel.import-progress :name="$setting->store_name ?: 'VentaCart'" />
</x-channel.page>
