@php
    $list = route('products.index');
    $bulkForm = 'products-bulk';
    $filtered = $q !== '' || $status !== '';
    $total = $products->total();
    $firstUse = $total === 0 && ! $filtered;

    [, $maxProducts] = \App\Plans\Quota::standing('products');
    $planFull = \App\Plans\Quota::refusal('products') !== null;

    $line = null;
    if (! $filtered && $total > 0) {
        $line = ($total === 1 ? '1 product' : number_format($total).' products')
            .($maxProducts !== null ? ' of '.number_format($maxProducts).' on your plan' : '').'.';
    }

    $pairs = [];
    foreach (request()->query() as $name => $value) {
        if (in_array($name, ['status', 'page'], true)) {
            continue;
        }
        foreach (is_array($value) ? array_values($value) : [$value] as $one) {
            if (is_string($one) && $one !== '') {
                $pairs[] = rawurlencode((string) $name).(is_array($value) ? '[]' : '').'='.rawurlencode($one);
            }
        }
    }
    $statusUrl = function (?string $value) use ($pairs, $list): string {
        $query = implode('&', [...$pairs, ...($value === null ? [] : ['status='.rawurlencode($value)])]);

        return $list.($query === '' ? '' : '?'.$query);
    };

    $sortChoices = [
        'product_id:desc' => 'Newest first',
        'product_id:asc' => 'Oldest first',
        'updated:desc' => 'Recently updated',
        'name:asc' => 'Name, A to Z',
        'name:desc' => 'Name, Z to A',
        'price:asc' => 'Price, low to high',
        'price:desc' => 'Price, high to low',
        'quantity:asc' => 'Stock, low to high',
        'quantity:desc' => 'Stock, high to low',
        'status:desc' => 'Enabled first',
        'status:asc' => 'Disabled first',
    ];
    $sortNow = $sort.':'.$dir;
    $sortUrl = fn (string $col) => route('products.index', array_merge(
        request()->except('sort', 'dir', 'sort_by', 'page'),
        ['sort' => $col, 'dir' => ($sort === $col && $dir === 'asc') ? 'desc' : 'asc']
    ));
    $sortMark = fn (string $col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : null;
    $back = urlencode(request()->fullUrl());
@endphp
<x-blotter.page title="Products" :header="true" :line="$line">
    @unless ($firstUse)
        <x-slot:actions>
            @if ($planFull)
                <x-ui.button variant="primary" icon="plus" disabled title="Your plan allows {{ number_format((int) $maxProducts) }} products.">New product</x-ui.button>
            @else
                <x-ui.button variant="primary" icon="plus" :href="route('products.create')">New product</x-ui.button>
            @endif
        </x-slot:actions>
    @endunless

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Products">
                <label class="lsearch">
                    <span class="sr-only">Search products</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Name or SKU" maxlength="200">
                </label>
                @if ($status !== '')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <label class="lsort">
                    <span class="sr-only">Sort</span>
                    <select class="select" name="sort_by">
                        @unless (array_key_exists($sortNow, $sortChoices))
                            <option value="{{ $sortNow }}" selected>Sorted by column</option>
                        @endunless
                        @foreach ($sortChoices as $value => $label)
                            <option value="{{ $value }}" @selected($value === $sortNow)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            <nav class="seg" aria-label="Status">
                <a class="seg__opt" href="{{ $statusUrl(null) }}" @if ($status === '') aria-current="true" @endif>All</a>
                <a class="seg__opt" href="{{ $statusUrl('1') }}" @if ($status === '1') aria-current="true" @endif>Enabled</a>
                <a class="seg__opt" href="{{ $statusUrl('0') }}" @if ($status === '0') aria-current="true" @endif>Disabled</a>
            </nav>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Products">
            @if ($filtered)
                <x-ui.empty icon="search" title="No products match these filters">
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="box" title="No products yet">
                    @unless ($planFull)
                        <x-ui.button variant="primary" icon="plus" :href="route('products.create')">New product</x-ui.button>
                    @endunless
                </x-ui.empty>
            @endif
        </section>
    @else
        <form id="{{ $bulkForm }}" method="POST" action="{{ route('products.bulk') }}">@csrf</form>
        <x-ui.table caption="Products" class="table-products">
            <x-slot:bulk>
                <x-ui.bulk-bar>
                    <x-ui.button size="row" type="submit" :form="$bulkForm" name="action" value="enable">Enable</x-ui.button>
                    <x-ui.button size="row" type="submit" :form="$bulkForm" name="action" value="disable">Disable</x-ui.button>
                    <x-ui.button size="row" variant="danger" type="submit" :form="$bulkForm" name="action" value="delete"
                        data-confirm="Delete the selected products?"
                        data-confirm-text="This cannot be undone. Anything listed on a store stays there; only VentaSync's record is removed."
                        data-confirm-label="Delete">Delete</x-ui.button>
                </x-ui.bulk-bar>
            </x-slot:bulk>
            <x-slot:head>
                <tr>
                    <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select all" data-all-check /></label></th>
                    <th @if ($sortMark('name')) aria-sort="{{ $sortMark('name') }}" @endif><a class="osort" href="{{ $sortUrl('name') }}">Product @if ($sortMark('name'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                    <th class="num col-stock" @if ($sortMark('quantity')) aria-sort="{{ $sortMark('quantity') }}" @endif><a class="osort" href="{{ $sortUrl('quantity') }}">Stock @if ($sortMark('quantity'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                    <th class="num hide-phone" @if ($sortMark('price')) aria-sort="{{ $sortMark('price') }}" @endif><a class="osort" href="{{ $sortUrl('price') }}">Price @if ($sortMark('price'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                    <th class="col-status" @if ($sortMark('status')) aria-sort="{{ $sortMark('status') }}" @endif><a class="osort" href="{{ $sortUrl('status') }}">Status @if ($sortMark('status'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($products as $p)
                @php
                    $id = (int) $p->product_id;
                    $img = trim((string) ($p->image ?? ''));
                    $thumb = $img !== '' ? \App\Services\Media\ImageCache::url($img) : '';
                    $edit = route('products.edit', $id);
                    $variationCount = count($p->variation_rows ?? []);
                    $qty = (int) $p->quantity;
                    $enabled = (int) $p->status === 1;
                    $note = ($channelNote ?? [])[$id] ?? '';
                @endphp
                <tr data-product="{{ $id }}">
                    <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select '.$p->name" name="ids[]" :value="$id" :form="$bulkForm" data-row-check /></label></td>
                    <td>
                        <div class="pname">
                            @if ($thumb !== '')
                                <img class="thumb" src="{{ $thumb }}" alt="" loading="lazy" decoding="async" width="36" height="36" data-thumb>
                            @else
                                <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                            @endif
                            <span class="pname__text">
                                <a class="pname__name rowlink" href="{{ $edit }}">{{ $p->name ?? 'Untitled product' }}</a>
                                <span class="pname__sub">@if (($p->sku ?? '') !== '')<span class="mono">{{ $p->sku }}</span>@else<span>No SKU</span>@endif
                                    <span class="mono hide-phone">ID {{ $id }}</span>
                                    @if ($variationCount > 0)<span class="pname__vars" data-variation-count>{{ $variationCount === 1 ? '1 variation' : number_format($variationCount).' variations' }}</span>@endif</span>
                            </span>
                        </div>
                    </td>
                    <td @class(['num', 'col-stock', 'is-out' => $qty <= 0])><span class="mono">{{ number_format($qty) }}</span></td>
                    <td class="num hide-phone"><span class="mono">{{ \App\Support\Money::base((float) $p->price) }}</span></td>
                    <td class="col-status"><x-ui.badge :state="$enabled ? 'good' : 'neutral'">{{ $enabled ? 'Enabled' : 'Disabled' }}</x-ui.badge></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$p->name" :id="'product-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <x-ui.menu-item icon="chart" :href="route('products.sales', $id).'?back='.$back">Sales history</x-ui.menu-item>
                            <x-ui.menu-item icon="history" :href="route('products.stock_history', $id).'?back='.$back">Stock history</x-ui.menu-item>
                            <form method="POST" action="{{ route('products.bulk') }}">
                                @csrf
                                <input type="hidden" name="ids[]" value="{{ $id }}">
                                <input type="hidden" name="action" value="{{ $enabled ? 'disable' : 'enable' }}">
                                <x-ui.menu-item :icon="$enabled ? 'x' : 'check-circle'" type="submit">{{ $enabled ? 'Disable' : 'Enable' }}</x-ui.menu-item>
                            </form>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('products.destroy', $id) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$p->name.'?'"
                                    :data-confirm-text="'This cannot be undone.'.($note !== '' ? ' '.$note : '')"
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
                @foreach ($p->variation_rows ?? [] as $or)
                    @php
                        $orImg = trim((string) ($or->option_image ?? ''));
                        $orThumb = $orImg !== '' ? \App\Services\Media\ImageCache::url($orImg) : '';
                        $orQty = (int) ($or->quantity ?? 0);
                        $orOn = (int) ($or->status ?? 1) === 1;
                        $orName = implode(', ', array_map(
                            fn ($pair) => $pair['name'] !== '' ? $pair['name'].': '.$pair['value'] : $pair['value'],
                            $or->variation_pairs ?? []
                        ));
                    @endphp
                    <tr class="is-child" data-variation="{{ (int) $or->id }}">
                        <td class="col-check"></td>
                        <td>
                            <div class="pname pname--child">
                                <span class="pname__tree" aria-hidden="true"></span>
                                @if ($orThumb !== '')
                                    <img class="thumb" src="{{ $orThumb }}" alt="" loading="lazy" decoding="async" width="36" height="36" data-thumb>
                                @endif
                                <span class="pname__text">
                                    <a class="pname__name rowlink" href="{{ $edit }}">{{ $orName !== '' ? $orName : 'Variation' }}</a>
                                    <span class="pname__sub">@if (($or->sku ?? '') !== '')<span class="mono">{{ $or->sku }}</span>@else<span>No SKU</span>@endif</span>
                                </span>
                            </div>
                        </td>
                        <td @class(['num', 'col-stock', 'is-out' => $orOn && $orQty <= 0])><span class="mono">{{ number_format($orQty) }}</span></td>
                        <td class="num hide-phone"><span class="mono">{{ \App\Support\Money::base((float) ($or->absolute_price ?? 0)) }}</span></td>
                        <td class="col-status"><x-ui.badge :state="$orOn ? 'good' : 'neutral'">{{ $orOn ? 'For sale' : 'Not for sale' }}</x-ui.badge></td>
                        <td class="col-menu"></td>
                    </tr>
                @endforeach
            @endforeach
        </x-ui.table>
        <x-ui.pager class="products-pager" :paginator="$products" :default="50" />
    @endif
</x-blotter.page>
