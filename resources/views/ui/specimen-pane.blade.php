{{-- One pane of the specimen page. $p keeps ids unique between the light and dark panes;
     $currency is the default currency's symbol, $here the page's own address, and $brand and
     $home the layout's brand name and link. --}}
@php
    $rows = [
        ['Canvas tote', 'TOTE-01', '24.00', 18, 'good', 'Enabled'],
        ['Linen apron', 'APRN-02', '32.00', 3, 'warn', 'Low stock'],
        ['Wool throw', 'THRW-03', '88.00', 0, 'bad', 'Out of stock'],
        ['Cotton napkins, set of 4', 'NAPK-04', '16.50', 42, 'neutral', 'Disabled'],
    ];
    $logo = 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 26 26"><rect width="26" height="26" rx="6" fill="#F2F4F3"/><path d="M7 18V8h3l3 5 3-5h3v10h-3v-5l-3 4-3-4v5z" fill="#1B2A24"/></svg>');
@endphp

<section class="sheet" aria-labelledby="btn-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="btn-{{ $p }}">Buttons</h3></div>
    <div class="specimen__stack">
        <div class="btns">
            <x-ui.button>Discard</x-ui.button>
            <x-ui.button variant="primary">Save</x-ui.button>
        </div>
        <div class="btns">
            <x-ui.button variant="ghost" icon="copy">Duplicate</x-ui.button>
            <x-ui.button variant="ghost" icon="eye">Preview</x-ui.button>
            <x-ui.button variant="danger" icon="trash">Delete</x-ui.button>
            <x-ui.button variant="ghost" icon="more" label="More actions" />
        </div>
        <div class="btns">
            <x-ui.button size="row" icon="plus">Add value</x-ui.button>
            <x-ui.button size="row" variant="danger">Remove</x-ui.button>
            <x-ui.button size="row" variant="ghost" icon="more" label="Row actions" />
        </div>
        <div class="btns">
            <x-ui.button variant="primary" busy>Saving</x-ui.button>
            <x-ui.button disabled>Export</x-ui.button>
            <x-ui.button variant="danger-confirm">Delete 3 products</x-ui.button>
        </div>
    </div>
</section>

<section class="sheet" aria-labelledby="fld-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="fld-{{ $p }}">Fields</h3></div>
    <div class="grid grid--2">
        <x-ui.input :id="'name-'.$p" name="name" label="Name" value="Canvas tote" required help="Shown wherever the product is listed." />
        <x-ui.input :id="'sku-'.$p" name="sku" label="SKU" value="TOTE-01" mono />
        <x-ui.input :id="'price-'.$p" name="price" label="Price" value="24.00" :prefix="$currency" mono num />
        <x-ui.input :id="'weight-'.$p" name="weight" label="Weight" value="0.45" suffix="kg" mono num />
        <x-ui.input :id="'cost-'.$p" name="unit_cost" label="Unit cost" value="9.20" :prefix="$currency" mono num readonly />
        <x-ui.input :id="'code-'.$p" name="code" label="Code" value="Set by the system" disabled />
        <x-ui.input :id="'qty-'.$p" name="qty" label="Quantity" value="-2" mono num error="The quantity must be 0 or more." />
        <x-ui.input :id="'date-'.$p" name="available" type="date" label="Available from" value="2026-12-01" mono />
        <x-ui.select :id="'brand-'.$p" name="brand" label="Brand" :options="['1' => 'Field and Loom', '2' => 'North Mill']" value="1" />
        <x-ui.select :id="'unit-'.$p" name="unit" label="Unit" placeholder="Choose a unit" :options="['kg' => 'Kilogram', 'g' => 'Gram']" />
    </div>
    <hr class="sheet__rule">
    <div class="specimen__row">
        <x-ui.switch :id="'on-'.$p" name="enabled" label="Enabled" checked />
        <x-ui.switch :id="'off-'.$p" name="featured" label="Featured" />
        <x-ui.switch :id="'dis-'.$p" name="locked" label="Locked" disabled />
    </div>
    <div class="specimen__row">
        <x-ui.checkbox name="keys[]" value="products.view" label="View products" checked />
        <x-ui.checkbox name="keys[]" value="products.edit" label="Edit products" />
        <x-ui.checkbox name="keys[]" value="products.cost.view" label="See cost" disabled />
    </div>
</section>

<x-ui.permission-matrix :id="'pm-'.$p" :name="'perm_'.$p" :sections="[
    ['id' => 'catalog-'.$p, 'label' => 'Catalog', 'solo' => false, 'rows' => [
        ['key' => 'catalog/product', 'label' => 'Products', 'group' => null, 'level' => 'rw', 'writable' => true, 'allow' => ['view', 'manage']],
        ['key' => 'catalog/category', 'label' => 'Categories', 'group' => 'Taxonomy', 'level' => 'read', 'writable' => true, 'allow' => ['view', 'manage']],
        ['key' => 'catalog/brand', 'label' => 'Brands', 'group' => 'Taxonomy', 'level' => 'none', 'writable' => true, 'allow' => ['view', 'manage']],
    ]],
    ['id' => 'reports-'.$p, 'label' => 'Reports', 'solo' => false, 'rows' => [
        ['key' => 'report/sales', 'label' => 'Sales', 'group' => null, 'level' => 'read', 'writable' => false, 'allow' => ['view']],
        ['key' => 'report/stock', 'label' => 'Stock', 'group' => null, 'level' => 'none', 'writable' => true, 'allow' => ['view', 'manage']],
    ]],
]" />

<section class="sheet" aria-labelledby="sta-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="sta-{{ $p }}">Status, tabs and filters</h3></div>
    <div class="specimen__stack">
        <div class="specimen__row">
            <x-ui.badge state="good">Complete</x-ui.badge>
            <x-ui.badge state="warn">To ship</x-ui.badge>
            <x-ui.badge state="bad">Payment failed</x-ui.badge>
            <x-ui.badge state="info">Processing</x-ui.badge>
            <x-ui.badge>Draft</x-ui.badge>
        </div>
        <div>
            <div class="tabs" role="tablist" aria-label="Product sections" data-tabs="tab-{{ $p }}">
                <button type="button" class="tab" role="tab" id="t-gen-{{ $p }}" aria-selected="true" aria-controls="tp-gen-{{ $p }}" data-tab="general">General</button>
                <button type="button" class="tab" role="tab" id="t-var-{{ $p }}" aria-selected="false" aria-controls="tp-var-{{ $p }}" data-tab="variations" tabindex="-1">Variations <span class="tab__count">4</span></button>
                <button type="button" class="tab" role="tab" id="t-pri-{{ $p }}" aria-selected="false" aria-controls="tp-pri-{{ $p }}" data-tab="pricing" tabindex="-1">Specials &amp; Discounts <span class="tab__error" aria-hidden="true"></span><span class="sr-only">(has errors)</span></button>
            </div>
            <div role="tabpanel" id="tp-gen-{{ $p }}" aria-labelledby="t-gen-{{ $p }}"><p class="note">General fields.</p></div>
            <div role="tabpanel" id="tp-var-{{ $p }}" aria-labelledby="t-var-{{ $p }}" hidden><p class="note">Four variations.</p></div>
            <div role="tabpanel" id="tp-pri-{{ $p }}" aria-labelledby="t-pri-{{ $p }}" hidden><p class="note">Specials &amp; Discounts fields.</p></div>
        </div>
        <nav class="tabs" aria-label="Order status">
            <a class="tab" href="{{ $here }}" aria-current="page">To ship <span class="tab__count">12</span></a>
            <a class="tab" href="{{ $here }}">Unpaid <span class="tab__count tab__count--warn">3</span></a>
            <a class="tab" href="{{ $here }}">Failed <span class="tab__count tab__count--bad">2</span></a>
            <a class="tab" href="{{ $here }}">Returns <span class="tab__count is-zero">0</span></a>
        </nav>
        <div class="seg" role="radiogroup" aria-label="Show">
            <button type="button" class="seg__opt" role="radio" aria-checked="true">All <span class="seg__count">128</span></button>
            <button type="button" class="seg__opt" role="radio" aria-checked="false">Low stock <span class="seg__count seg__count--warn">5</span></button>
            <button type="button" class="seg__opt" role="radio" aria-checked="false">Out of stock <span class="seg__count seg__count--bad">2</span></button>
            <button type="button" class="seg__opt" role="radio" aria-checked="false">Disabled <span class="seg__count is-zero">0</span></button>
        </div>
    </div>
</section>

<section class="sheet" aria-labelledby="msg-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="msg-{{ $p }}">Banners and toasts</h3></div>
    <div class="specimen__stack">
        <x-ui.banner state="bad"><strong>Nothing was saved.</strong> Check the fields marked below.</x-ui.banner>
        <x-ui.banner state="warn"><strong>The price import is behind.</strong> 120 rows are waiting.
            <x-slot:action><x-ui.button size="row">View the import</x-ui.button></x-slot:action>
        </x-ui.banner>
        <x-ui.banner state="good"><strong>The stock count is complete.</strong></x-ui.banner>
        <x-ui.banner state="info" dismissible><strong>Prices now include tax.</strong></x-ui.banner>
        <div class="specimen__toasts">
            <x-ui.toast state="good">3 products were updated.</x-ui.toast>
            <x-ui.toast state="bad">The price list could not be saved.</x-ui.toast>
            <x-ui.toast state="bad">You don't have permission to change this.</x-ui.toast>
        </div>
    </div>
</section>

<x-ui.table :caption="'Products, '.$p" class="specimen__table">
    <x-slot:bulk>
        <x-ui.bulk-bar>
            <x-ui.button size="row">Enable</x-ui.button>
            <x-ui.button size="row">Disable</x-ui.button>
            <x-ui.button size="row" variant="danger" data-confirm="Delete the selected products?" data-confirm-label="Delete">Delete</x-ui.button>
        </x-ui.bulk-bar>
    </x-slot:bulk>
    <x-slot:head>
        <tr>
            <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every row" data-all-check /></label></th>
            <th>Product</th>
            <th class="num hide-phone">Price</th>
            <th class="num">Stock</th>
            <th>Status</th>
            <th class="col-menu"><span class="sr-only">Actions</span></th>
        </tr>
    </x-slot:head>
    @foreach ($rows as $i => [$name, $sku, $price, $stock, $state, $status])
        <tr>
            <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select '.$name" name="ids[]" :value="$i" data-row-check /></label></td>
            <td><a class="rowlink" href="#">{{ $name }}</a><span class="rowsub mono">{{ $sku }}</span></td>
            <td class="num hide-phone"><span class="mono">{{ $currency }}{{ $price }}</span></td>
            <td class="num"><span class="mono">{{ $stock }}</span></td>
            <td><x-ui.badge :state="$state">{{ $status }}</x-ui.badge></td>
            <td class="col-menu">
                <x-ui.row-menu :label="'Actions for '.$name" :id="'rm-'.$p.'-'.$i">
                    <x-ui.menu-item href="#" icon="pencil">Edit</x-ui.menu-item>
                    <x-ui.menu-item icon="copy">Duplicate</x-ui.menu-item>
                    <hr class="menu__sep">
                    <x-ui.menu-item icon="trash" danger :data-confirm="'Delete '.$name.'?'" data-confirm-label="Delete">Delete</x-ui.menu-item>
                </x-ui.row-menu>
            </td>
        </tr>
    @endforeach
</x-ui.table>
@php
    $page = new \Illuminate\Pagination\LengthAwarePaginator(array_slice($rows, 0, 4), 186, 20, 1, ['path' => $here, 'pageName' => 'demo_page_'.$p]);
@endphp
<x-ui.pager :paginator="$page" :default="20" />

<x-ui.table phone="cards" :rows="false" :caption="'Specials, '.$p" class="specimen__table">
    <x-slot:head>
        <tr><th>Customer group</th><th class="num">Price</th><th>Starts</th><th class="col-menu"><span class="sr-only">Remove</span></th></tr>
    </x-slot:head>
    @foreach ([['Wholesale', '19.00', '2026-12-01'], ['Members', '21.50', '2026-12-05']] as $j => [$group, $special, $starts])
        <tr>
            <td data-label="Customer group"><x-ui.select size="row" :id="'grp-'.$p.'-'.$j" :name="'specials['.$j.'][group]'" :options="['w' => 'Wholesale', 'm' => 'Members']" :value="$j === 0 ? 'w' : 'm'" aria-label="Customer group" /></td>
            <td data-label="Price" class="num"><x-ui.input size="row" :id="'sp-'.$p.'-'.$j" :name="'specials['.$j.'][price]'" :value="$special" mono num aria-label="Price" /></td>
            <td data-label="Starts"><x-ui.input size="row" type="date" :id="'st-'.$p.'-'.$j" :name="'specials['.$j.'][starts]'" :value="$starts" mono aria-label="Starts" /></td>
            <td class="col-menu" data-label=""><x-ui.button size="row" variant="danger">Remove</x-ui.button></td>
        </tr>
    @endforeach
</x-ui.table>
@php
    $groups = [
        ['SO-1042', 'Ana Reyes', '2026-12-03 09:12', 'warn', 'To pack', [['Canvas tote', 'TOTE-01', 2, '24.00'], ['Linen apron', 'APRN-02', 1, '32.00']]],
        ['SO-1043', 'Ben Cruz', '2026-12-03 10:40', 'good', 'Packed', [['Wool throw', 'THRW-03', 1, '88.00']]],
    ];
@endphp
@foreach ([true, false] as $picks)
<x-ui.table grouped phone="cards" :caption="'Orders by group'.($picks ? ', with picks, ' : ', ').$p" class="specimen__table">
    @if ($picks)
        <x-slot:bulk>
            <x-ui.bulk-bar>
                <x-ui.button size="row">Print</x-ui.button>
            </x-ui.bulk-bar>
        </x-slot:bulk>
    @endif
    <x-slot:head>
        <tr>
            <th>@if ($picks)<span class="th-check"><label class="checkcell"><x-ui.checkbox bare label="Select every order" data-all-check /></label><span>Products</span></span>@else Products @endif</th>
            <th class="num">Qty</th>
            <th class="num">Price</th>
            <th class="num">Total</th>
            <th>Status</th>
            <th class="col-menu"><span class="sr-only">Actions</span></th>
        </tr>
    </x-slot:head>
    @foreach ($groups as $g => [$number, $who, $placed, $state, $status, $lines])
        <tbody class="tgroup">
            <tr class="tgroup__head">
                <td colspan="6">
                    <div class="tgroup__bar">
                        <div class="tgroup__lead">
                            @if ($picks)<label class="checkcell"><x-ui.checkbox bare :label="'Select order '.$number" name="ids[]" :value="$g" data-row-check /></label>@endif
                            <span class="tgroup__key">Order</span>
                            <a class="tgroup__title" href="#">{{ $number }}</a>
                            <span class="tgroup__break" aria-hidden="true"></span>
                            <span class="tgroup__key">Customer</span>
                            <span class="tgroup__val">{{ $who }}</span>
                            <span class="tgroup__note">{{ count($lines) }} {{ count($lines) === 1 ? 'item' : 'items' }}</span>
                        </div>
                        <div class="tgroup__end"><span class="tgroup__key">Placed</span><span class="tgroup__date">{{ $placed }}</span></div>
                    </div>
                </td>
            </tr>
            @foreach ($lines as $l => [$name, $sku, $qty, $price])
                <tr>
                    <td>{{ $name }}<span class="rowsub mono">{{ $sku }}</span></td>
                    <td class="num"><span class="mono">&times;{{ $qty }}</span></td>
                    <td class="num"><span class="mono">{{ $currency }}{{ $price }}</span></td>
                    @if ($l === 0)
                        <td class="num tgroup__span" rowspan="{{ count($lines) }}" data-label="Total"><span class="mono">{{ $currency }}{{ number_format(collect($lines)->sum(fn ($x) => $x[2] * (float) $x[3]), 2) }}</span></td>
                        <td class="tgroup__span" rowspan="{{ count($lines) }}" data-label="Status"><x-ui.badge :state="$state">{{ $status }}</x-ui.badge></td>
                        <td class="col-menu tgroup__span" rowspan="{{ count($lines) }}" data-label="">
                            <x-ui.row-menu :label="'Actions for order '.$number" :id="'gm-'.$p.'-'.($picks ? 'a' : 'b').'-'.$g">
                                <x-ui.menu-item href="#" icon="eye">View</x-ui.menu-item>
                            </x-ui.row-menu>
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    @endforeach
</x-ui.table>
@endforeach

<section class="sheet" aria-labelledby="zoom-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="zoom-{{ $p }}">Picture zoom</h3></div>
    <div class="specimen__row">
        <button type="button" class="thumb-zoom" aria-label="Show a larger picture of Sample product" data-zoom-name="Sample product"><img class="thumb" src="data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 240 240'%3E%3Crect width='240' height='240' fill='%23E9EEF5'/%3E%3Ccircle cx='120' cy='104' r='54' fill='%23F2A33A'/%3E%3Crect x='44' y='170' width='152' height='22' rx='11' fill='%2375839C'/%3E%3C/svg%3E" alt="" width="36" height="36"></button>
        <span class="rowsub">Hover, focus or tap the picture</span>
    </div>
</section>

<section class="sheet" aria-labelledby="brand-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="brand-{{ $p }}">Brand and nav counts</h3></div>
    <div class="specimen__navs">
        <div class="specimen__nav">
            <div class="nav__brand"><x-layouts::admin.brand :home="$home" :brand="$brand" /></div>
            <ul class="nav__list">
                <li class="nav__item"><a class="nav__link" href="#brand-{{ $p }}"><x-ui.icon name="receipt" /><span class="nav__label">Orders</span><x-ui.badge state="count" class="nav__count"><span aria-hidden="true">12</span><span class="sr-only">12 waiting</span></x-ui.badge></a></li>
                <li class="nav__item"><a class="nav__link" href="#brand-{{ $p }}"><x-ui.icon name="box" /><span class="nav__label">Products</span></a></li>
            </ul>
        </div>
        <div class="specimen__nav">
            <div class="nav__brand"><x-layouts::admin.brand :home="$home" :brand="$brand" :logo="$logo" /></div>
            <ul class="nav__list">
                <li class="nav__item"><a class="nav__link is-active" href="#brand-{{ $p }}"><x-ui.icon name="receipt" /><span class="nav__label">Returns</span><x-ui.badge state="count" class="nav__count"><span aria-hidden="true">99+</span><span class="sr-only">140 waiting</span></x-ui.badge></a></li>
                <li class="nav__item"><a class="nav__link" href="#brand-{{ $p }}"><x-ui.icon name="box" /><span class="nav__label">Products</span></a></li>
            </ul>
        </div>
    </div>
</section>

<section class="sheet" aria-labelledby="authbrand-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="authbrand-{{ $p }}">Sign-in brand</h3></div>
    <div class="specimen__row">
        <div class="auth__brand">
            @if (filled($logo ?? null))<img class="auth__logo" src="{{ $logo }}" alt="">@endif
            <span class="auth__name">{{ $brand }}</span>
        </div>
    </div>
</section>

<section class="sheet" aria-labelledby="emp-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="emp-{{ $p }}">Empty states</h3></div>
    <div class="grid grid--2">
        <x-ui.empty icon="box" title="No products yet" line="Products you add are listed here.">
            <x-ui.button variant="primary" icon="plus">New product</x-ui.button>
        </x-ui.empty>
        <x-ui.empty icon="search" title="No orders match these filters" line="Try a wider date range.">
            <x-ui.button>Clear filters</x-ui.button>
        </x-ui.empty>
    </div>
</section>

<section class="sheet" aria-labelledby="sav-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="sav-{{ $p }}">Save beside the fields, and save only when dirty</h3></div>
    <div class="grid grid--2">
        <x-ui.form :id="'beside-'.$p" mode="beside" method="GET" :action="$here">
            <x-ui.input :id="'bs-'.$p" name="store_name" label="Store name" value="Main street" />
        </x-ui.form>
        <x-ui.form :id="'dirty-'.$p" mode="dirty" method="GET" :action="$here">
            <x-ui.input :id="'dt-'.$p" name="reorder" label="Reorder level" value="5" mono num />
        </x-ui.form>
    </div>
</section>

<section class="sheet" aria-labelledby="chip-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="chip-{{ $p }}">Chips and search menu</h3></div>
    <div class="specimen__row">
        <x-ui.chip label="Bea Santos" remove="Remove Bea Santos" strong />
        <x-ui.chip label="Joy Mercado" remove="Remove Joy Mercado" />
        <x-ui.chip label="Read only" />
        <div class="menu-wrap">
            <button type="button" class="btn btn--ghost btn--row btn--icon" aria-label="Add a person" aria-haspopup="true" aria-expanded="false"
                aria-controls="sp-people-{{ $p }}" data-menu><x-ui.icon name="plus" /></button>
            <x-ui.search-menu :id="'sp-people-'.$p" search="Find a person">
                @foreach ([['Bea Santos', 'Packer'], ['Jun Reyes', 'Bookkeeper'], ['Mark Villanueva', 'Warehouse lead'], ['Nina Ocampo', 'Packer']] as [$person, $group])
                    <button type="button" class="menu__item menu__item--two" data-search-text="{{ $person }}"><span class="menu__item-main">{{ $person }}</span><span class="menu__item-sub">{{ $group }}</span></button>
                @endforeach
            </x-ui.search-menu>
        </div>
    </div>
</section>

<section class="sheet" aria-labelledby="ovl-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="ovl-{{ $p }}">Menu, modal and drawer</h3></div>
    <div class="specimen__overlays">
        <div class="menu specimen__menu">
            <x-ui.menu-item icon="pencil">Edit</x-ui.menu-item>
            <x-ui.menu-item icon="copy">Duplicate</x-ui.menu-item>
            <hr class="menu__sep">
            <x-ui.menu-item icon="trash" danger>Delete</x-ui.menu-item>
        </div>
        <div class="modal specimen__modal" role="group" aria-labelledby="sm-{{ $p }}">
            <div class="modal__head">
                <h4 class="modal__title" id="sm-{{ $p }}">Delete 3 products?</h4>
                <x-ui.button variant="ghost" icon="x" label="Close" />
            </div>
            <div class="modal__body"><p>Their stock history is kept.</p></div>
            <div class="modal__foot">
                <x-ui.button>Cancel</x-ui.button>
                <x-ui.button variant="danger-confirm">Delete 3 products</x-ui.button>
            </div>
        </div>
        <div class="drawer specimen__drawer" role="group" aria-labelledby="sd-{{ $p }}">
            <div class="drawer__head">
                <h4 class="drawer__title" id="sd-{{ $p }}">Order 1042</h4>
                <x-ui.button variant="ghost" icon="x" label="Close" />
            </div>
            <div class="drawer__body">
                <section><div class="kvs"><div class="kv"><span>Total</span><span class="mono">{{ $currency }}86.00</span></div><div class="kv"><span>Status</span><x-ui.badge state="info">Processing</x-ui.badge></div></div></section>
            </div>
        </div>
    </div>
</section>

<section class="sheet" aria-labelledby="more-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="more-{{ $p }}">More field states</h3></div>
    <div class="grid grid--2">
        <x-ui.select :id="'size-'.$p" name="size" label="Size" :options="['s' => 'Small', 'm' => 'Medium']" placeholder="Choose a size" error="Choose a size." required />
        <x-ui.select :id="'grp-old-'.$p" name="group" label="Customer group" :options="['1' => 'Retail', '2' => 'Reseller']" value="9" stale="Wholesale (deleted)" />
        <x-ui.input :id="'rowin-'.$p" name="row_input" label="Row size" value="12" size="row" mono num />
        <x-ui.select :id="'rowsel-'.$p" name="row_select" label="Row size select" :options="['a' => 'Ascending', 'd' => 'Descending']" size="row" />
    </div>
    <hr class="sheet__rule">
    <x-ui.field :for="'desc-'.$p" label="Description">
        <textarea class="input" id="desc-{{ $p }}" name="description_{{ $p }}" rows="4" data-rich-text><p>A sturdy <strong>canvas</strong> tote, with an inside pocket.</p></textarea>
    </x-ui.field>
</section>

<section class="sheet" aria-labelledby="tiles-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="tiles-{{ $p }}">Stat tiles</h3></div>
    <div class="stats">
        <x-ui.stat-tile label="Sales" :value="$currency.'12,480.00'" delta="+8.1%" direction="up" tone="good" note="vs last week" :href="'#tiles-'.$p" />
        <x-ui.stat-tile label="Cancellations" value="6" delta="+2" direction="up" tone="bad" note="vs last week" />
        <x-ui.stat-tile label="Margin" value="31.4%" delta="-0.6 pts" direction="down" tone="neutral" />
        <x-ui.stat-tile label="Refunds" />
        <x-ui.stat-tile label="Stock value" loading />
    </div>
</section>

<section class="sheet" aria-labelledby="charts-{{ $p }}">
    <div class="sheet__head"><h3 class="sheet__title" id="charts-{{ $p }}">Charts</h3></div>
    <div class="specimen__stack">
        <x-ui.chart type="bar" title="Orders per shop" :caption="'Orders per shop, '.$p"
            :labels="['Main street', 'Mall', 'Online', 'Pop-up', 'Wholesale']"
            :series="[['label' => 'Orders', 'values' => [412, 288, 197, 96, 41]]]" :height="200" />
        <x-ui.chart type="bar" title="Units in and out" :caption="'Units received and sold, '.$p"
            :labels="['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']"
            :series="[['label' => 'Received', 'values' => [120, 0, 80, 40, 0, 200, 0]], ['label' => 'Sold', 'values' => [64, 71, 58, 90, 112, 140, 98]]]" :height="200" />
        <x-ui.chart type="bar" title="Revenue, cost and profit" :caption="'Revenue, cost and profit by month, '.$p"
            :labels="['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']"
            :series="[['label' => 'Revenue', 'values' => [182400, 196300, 171850, 214900, 248300, 231600]], ['label' => 'Cost', 'values' => [121900, 130400, 118200, 139700, 158100, 149300]], ['label' => 'Profit', 'values' => [60500, 65900, 53650, 75200, 90200, 82300]]]"
            :prefix="$currency" :decimals="2" :height="240" />
        <x-ui.chart type="bar" title="Orders by store" :caption="'Orders by store, '.$p" horizontal
            :labels="['Shopee: Main Street Official', 'Lazada: Mall Outlet', 'TikTok: Pop-up Weekend Store', 'Online: Wholesale Partners']"
            :series="[['label' => 'Orders', 'values' => [412, 288, 197, 41]]]" />
        <x-ui.chart title="Loading" :caption="'Loading chart, '.$p" loading :height="160" />
        <x-ui.chart title="No data" :caption="'Empty chart, '.$p" :height="160" />
    </div>
</section>

<x-ui.table :caption="'No rows, '.$p" class="specimen__table">
    <x-slot:head>
        <tr><th>Order</th><th class="num">Total</th><th>Status</th></tr>
    </x-slot:head>
    <tr><td colspan="3"><x-ui.empty icon="inbox" title="No orders yet" line="Orders from every store are listed here." /></td></tr>
</x-ui.table>
