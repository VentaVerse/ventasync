{{-- The kit's specimen page: every part in every state, live in the page's theme and in a light
     and a dark pane side by side, in this app's accent. Nothing on it saves. The route passes
     $shell (the layout's app props: nav, home, brand, user, accountUrl, passwordUrl, logoutUrl,
     theme, themeKey) and $currency (the default currency's symbol). --}}
@php
    $shell = $shell ?? [];
    $currency = (string) ($currency ?? '');
    $here = url()->current();
    $nav = $shell['nav'] ?? [];
    $counts = [12, 140];
    foreach ($nav as $i => $entry) {
        if ($counts === []) {
            break;
        }
        if (($entry['children'] ?? []) !== []) {
            $nav[$i]['children'][0]['badge'] = array_shift($counts);
        } else {
            $nav[$i]['badge'] = array_shift($counts);
        }
    }
@endphp
<x-layouts::admin
    title="UI kit"
    line="Every part in both themes. Nothing on this page saves."
    :trail="[['Dashboard', $shell['home'] ?? url('/')]]"
    :nav="$nav"
    :home="$shell['home'] ?? null"
    :brand="$shell['brand'] ?? null"
    :user="$shell['user'] ?? null"
    :account-url="$shell['accountUrl'] ?? null"
    :password-url="$shell['passwordUrl'] ?? null"
    :logout-url="$shell['logoutUrl'] ?? null"
    :theme="$shell['theme'] ?? 'light'"
    :theme-key="$shell['themeKey'] ?? 'admin-theme'"
    :search="['label' => 'Search everything', 'hint' => 'Ctrl K']"
>
    <x-slot:foot>
        <p>Version 1.0.0 <a href="#content">Release notes</a></p>
    </x-slot:foot>
    <x-slot:actions>
        <x-ui.row-menu label="More actions" id="specimen-more">
            <x-ui.menu-item icon="copy">Duplicate</x-ui.menu-item>
            <x-ui.menu-item icon="eye">Preview</x-ui.menu-item>
            <hr class="menu__sep">
            <x-ui.menu-item icon="trash" danger data-confirm="Delete this page?" data-confirm-label="Delete" data-confirm-text="Nothing is deleted here.">Delete</x-ui.menu-item>
        </x-ui.row-menu>
        <x-ui.button variant="primary" type="submit" form="demo-page-form">Save</x-ui.button>
    </x-slot:actions>

    <x-slot:banners>
        <x-ui.banner state="info" dismissible>This page is for checking the look. Nothing on it saves.</x-ui.banner>
    </x-slot:banners>

    <x-slot:savebar>
        <x-ui.savebar form="demo-page-form" />
    </x-slot:savebar>

    <div class="stats">
        <x-ui.stat-tile label="Sales today" :value="$currency.'48,210.50'" delta="+12.4%" direction="up" tone="good" note="vs yesterday" size="wide" href="#live-title" />
        <x-ui.stat-tile label="Orders to ship" value="37" delta="+9" direction="up" tone="bad" note="since 8 AM" />
        <x-ui.stat-tile label="Returns" value="4" delta="0" tone="neutral" note="this week" />
        <x-ui.stat-tile label="Payouts due" loading />
    </div>

    <section class="sheet" aria-labelledby="live-title">
        <div class="sheet__head">
            <h2 class="sheet__title" id="live-title">Live, in the page's theme</h2>
        </div>
        <x-ui.form id="demo-page-form" mode="page" method="GET" :action="$here">
            <div class="grid grid--3">
                <x-ui.input name="demo_name" label="Name" value="Canvas tote" required help="Shown on the product page and in lists." />
                <x-ui.input name="demo_sku" label="SKU" value="TOTE-01" mono />
                <x-ui.input name="demo_price" label="Price" value="24.00" :prefix="$currency" mono num />
            </div>
            <div class="specimen__row">
                <x-ui.switch name="demo_enabled" label="Enabled" checked />
            </div>
        </x-ui.form>
        <hr class="sheet__rule">
        <div class="btns">
            <x-ui.button data-open="demo-modal">Open a modal</x-ui.button>
            <x-ui.button data-open="demo-drawer">Open a drawer</x-ui.button>
            <x-ui.button data-toast-show="good" data-toast-text="3 products were updated.">Show a toast</x-ui.button>
            <x-ui.button data-toast-show="bad" data-toast-text="The price list could not be saved.">Show an error toast</x-ui.button>
            <x-ui.button variant="ghost" href="#" data-confirm="Delete 3 products?" data-confirm-label="Delete 3 products" data-confirm-text="Their stock history is kept.">Ask to confirm</x-ui.button>
        </div>
    </section>

    <section class="sheet" aria-labelledby="chart-title">
        <div class="sheet__head">
            <h2 class="sheet__title" id="chart-title">Sales, the last 14 days</h2>
        </div>
        <x-ui.chart
            caption="Sales per day, this period and the one before"
            :labels="['Nov 18', 'Nov 19', 'Nov 20', 'Nov 21', 'Nov 22', 'Nov 23', 'Nov 24', 'Nov 25', 'Nov 26', 'Nov 27', 'Nov 28', 'Nov 29', 'Nov 30', 'Dec 1']"
            :series="[
                ['label' => 'This period', 'values' => [31200, 28950, 34120, 30010, 41800, 52300, 47950, 36100, 33480, 38900, 40120, 55600, 61240, 48210]],
                ['label' => 'Period before', 'values' => [29800, 27400, 30100, 31650, 36200, 44100, 42800, 30900, 31700, 33200, 35050, 46800, 50110, 41900]],
            ]"
            :prefix="$currency"
            :decimals="2"
            :height="260"
        />
    </section>

    <section class="sheet" aria-labelledby="sort-title">
        <div class="sheet__head">
            <h2 class="sheet__title" id="sort-title">Menu order</h2>
            <span class="sheet__meta">Drag a handle, or focus it and use the arrow keys.</span>
        </div>
        <x-ui.sortable label="Menu items">
            @foreach (['Shoes', 'Bags', 'Accessories', 'Sale', 'New arrivals'] as $i => $item)
                <x-ui.sortable-item :id="$i + 1" :name="$item">{{ $item }}</x-ui.sortable-item>
            @endforeach
        </x-ui.sortable>
    </section>

    <x-ui.modal id="demo-modal" title="Add a variation type">
        <x-ui.input name="demo_type" label="Name" value="Color" />
        <x-slot:foot>
            <x-ui.button data-close>Cancel</x-ui.button>
            <x-ui.button variant="primary" data-close>Add</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>

    <x-ui.drawer id="demo-drawer" title="Order 1042">
        <section>
            <div class="kvs">
                <div class="kv"><span>Placed</span><span class="mono">2026-11-20</span></div>
                <div class="kv"><span>Total</span><span class="mono">{{ $currency }}86.00</span></div>
                <div class="kv"><span>Status</span><x-ui.badge state="info">Processing</x-ui.badge></div>
            </div>
        </section>
        <section><p class="note">Two lines, one shipment.</p></section>
        <x-slot:foot>
            <x-ui.button data-close>Close</x-ui.button>
        </x-slot:foot>
    </x-ui.drawer>

    <div class="specimens">
        @foreach (['light' => 'Light', 'dark' => 'Dark'] as $theme => $themeLabel)
            <section class="specimens__pane" data-theme="{{ $theme }}" aria-labelledby="pane-{{ $theme }}">
                <h2 class="specimens__title" id="pane-{{ $theme }}">{{ $themeLabel }}</h2>
                @include('ui.specimen-pane', ['p' => $theme, 'currency' => $currency, 'here' => $here, 'brand' => (string) ($shell['brand'] ?? config('app.name')), 'home' => $shell['home'] ?? url('/')])
            </section>
        @endforeach
    </div>
</x-layouts::admin>
