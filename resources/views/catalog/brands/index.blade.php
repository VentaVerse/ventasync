@php
    $list = route('brands.index');
    $mayEdit = auth()->user()?->hasPermission('manage_catalog/brand') ?? false;
    $filtered = $q !== '';
    $total = $brands->total();
    $firstUse = $total === 0 && ! $filtered;
    $bulkForm = 'brands-bulk';
    $line = ! $filtered && $total > 0 ? ($total === 1 ? '1 brand' : number_format($total).' brands').'.' : null;
@endphp
<x-blotter.page title="Brands" :header="true" :line="$line" :legacy-confirm="false" :band="false">
    @if ($mayEdit && ! $firstUse)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('brands.create')">New brand</x-ui.button>
        </x-slot:actions>
    @endif

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Brands">
                <label class="lsearch">
                    <span class="sr-only">Search brands</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Brand name" maxlength="200">
                </label>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Brands">
            @if ($filtered)
                <x-ui.empty icon="search" title="No brands match this search" line="Try another name.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="box" title="No brands yet" line="A brand groups the products made by one maker.">
                    @if ($mayEdit)
                        <x-ui.button variant="primary" icon="plus" :href="route('brands.create')">New brand</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        @if ($mayEdit)
            <form id="{{ $bulkForm }}" method="POST" action="{{ route('brands.bulk_delete') }}">@csrf</form>
        @endif
        <x-ui.table caption="Brands" class="table-brands">
            @if ($mayEdit)
                <x-slot:bulk>
                    <x-ui.bulk-bar>
                        <x-ui.button size="row" variant="danger" type="submit" :form="$bulkForm"
                            data-confirm="Delete the selected brands?"
                            data-confirm-text="This cannot be undone."
                            data-confirm-label="Delete">Delete</x-ui.button>
                    </x-ui.bulk-bar>
                </x-slot:bulk>
            @endif
            <x-slot:head>
                <tr>
                    @if ($mayEdit)
                        <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every brand on this page" data-all-check /></label></th>
                    @endif
                    <th>Brand</th>
                    <th class="num col-count">Products</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($brands as $brand)
                @php
                    $id = (int) $brand->brand_id;
                    $name = $brand->name !== '' ? $brand->name : 'Untitled brand';
                    $img = trim((string) ($brand->image ?? ''));
                    $thumb = $img !== '' ? \App\Services\Media\ImageCache::url($img) : '';
                    $edit = route('brands.edit', $id);
                @endphp
                <tr data-brand="{{ $id }}">
                    @if ($mayEdit)
                        <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select '.$name" name="ids[]" :value="$id" :form="$bulkForm" data-row-check /></label></td>
                    @endif
                    <td>
                        <div class="pname">
                            @if ($thumb !== '')
                                <img class="thumb" src="{{ $thumb }}" alt="" loading="lazy" decoding="async" width="36" height="36" data-thumb>
                            @else
                                <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                            @endif
                            <span class="pname__text">
                                @if ($mayEdit)
                                    <a class="pname__name rowlink" href="{{ $edit }}">{{ $name }}</a>
                                @else
                                    <span class="pname__name">{{ $name }}</span>
                                @endif
                            </span>
                        </div>
                    </td>
                    <td class="num"><span class="mono" data-products>{{ number_format((int) $brand->products_count) }}</span></td>
                    <td class="col-menu">
                        @if ($mayEdit)
                            <x-ui.row-menu :label="'Actions for '.$name" :id="'brand-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('brands.destroy', $id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$name.'?'"
                                        data-confirm-text="This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager class="fixed-pager" :paginator="$brands" :default="50" />
    @endif
</x-blotter.page>
