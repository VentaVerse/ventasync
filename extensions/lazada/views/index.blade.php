{{-- Lazada OAuth URLs and field names are registered with Lazada; do not rename them. --}}
{{-- The sandbox authorize link needs ?sandbox=1 or the production app is authorised. --}}
@php
    $canManageLazada = auth()->user()?->hasPermission('manage_lazada/settings') ?? false;

    $currentMode = $setting->mode ?? 'live';
    $isSandbox = $currentMode === 'sandbox';

    $__hasCredentials = ($setting->region ?? '') !== '' && ($setting->app_key ?? '') !== '' && ($setting->app_secret ?? '') !== '';
    $__hasToken = !empty($setting->access_token ?? '');
    $__tokenExpired = $__hasToken && ($setting->expires_at ?? null) && \Carbon\Carbon::parse($setting->expires_at)->lt(now());

    $__hasSandboxCredentials = ($setting->sandbox_app_key ?? '') !== '' && ($setting->sandbox_app_secret ?? '') !== '';
    $__hasSandboxToken = !empty($setting->sandbox_access_token ?? '');
    $__sandboxTokenExpired = $__hasSandboxToken && ($setting->sandbox_expires_at ?? null) && \Carbon\Carbon::parse($setting->sandbox_expires_at)->lt(now());

    $regions = [
        'ph' => 'Philippines', 'sg' => 'Singapore', 'my' => 'Malaysia',
        'id' => 'Indonesia', 'th' => 'Thailand', 'vn' => 'Vietnam',
    ];
    $regionOptions = collect($regions)->mapWithKeys(fn ($name, $code) => [$code => $name . ' (' . strtoupper($code) . ')'])->all();

    $csKnown = ['connection', 'status', 'logs', 'newlistings'];
    if ($canManageLazada) { $csKnown[] = 'explorer'; $csKnown[] = 'automations'; }
    $csSection = in_array(request('tab'), $csKnown, true) ? request('tab') : 'connection';
    $resultTab = in_array(session('settings_tab'), $csKnown, true) ? session('settings_tab') : 'connection';

    $csCategories = \Extensions\Lazada\Models\LazadaCategory::query()->count();
    $csBrands = \Extensions\Lazada\Models\LazadaBrand::query()->where('region', (string) ($setting->region ?? ''))->count();
    $csSetUp = $csCategories > 0 && $csBrands > 0;
    $csSetupState = $csSetUp || $csCategories > 0 || $csBrands > 0
        ? number_format($csCategories) . ' ' . \Illuminate\Support\Str::plural('category', $csCategories) . ' and ' . number_format($csBrands) . ' ' . \Illuminate\Support\Str::plural('brand', $csBrands) . ' on file'
        : 'Nothing fetched yet';

    $csSaveForm = match (true) {
        ! $canManageLazada => null,
        $csSection === 'connection' => $isSandbox ? 'lz-save-sandbox' : 'lz-save-live',
        $csSection === 'newlistings' => 'nl-form-lazada',
        default => null,
    };
    $csSaveLabel = $csSection === 'connection' ? 'Save connection' : 'Save';
    $csLine = (($setting->store_name ?? '') !== '' ? $setting->store_name : 'This store') . ' on Lazada, ' . ($isSandbox ? 'sandbox' : 'production') . '.';
@endphp
<x-channel.settings :section="$csSection" :line="$csLine">
    <x-slot:actions>
        @if($setting->enabled ?? true)
            <x-ui.badge state="good">Active</x-ui.badge>
        @else
            <x-ui.badge state="neutral">Paused</x-ui.badge>
        @endif
        @if($canManageLazada)
            <x-ui.row-menu label="More for this store" id="lz-store-more">
                <x-ui.menu-item icon="trash" danger data-delete-open data-open="channel-delete">Delete this store</x-ui.menu-item>
            </x-ui.row-menu>
        @endif
        @if($csSaveForm)
            <x-ui.save-actions :form="$csSaveForm" :save-label="$csSaveLabel" />
        @endif
    </x-slot:actions>
    @if($csSaveForm)
        <x-slot:savebar><x-ui.savebar :form="$csSaveForm" :save-label="$csSaveLabel" /></x-slot:savebar>
    @endif
    <x-slot:banners>
        @unless($canManageLazada)
            <x-ui.banner state="info"><strong>You can look, not change.</strong> Settings, status mapping and the API record are readable with the Lazada view permission. Editing credentials, running syncs and clearing logs need the manage tier.</x-ui.banner>
        @endunless
        @if($result && $resultTab !== 'explorer')
            @include('partials.channel-last-result', ['result' => $result, 'channel' => 'Lazada', 'mode' => 'note'])
        @endif
    </x-slot:banners>

<div class="ch-set__body" data-channel-settings data-tab-prefix="lz-tab-" data-tab-storage-key="lz-active-tab" data-default-tab="">

@if($canManageLazada)
    @include('partials.channel-setup', [
        'channelLabel' => 'Lazada',
        'storeName' => $setting->store_name ?? '',
        'run' => (bool) session('settings_setup'),
        'steps' => [
            ['label' => 'Categories', 'url' => route('ext.lazada.setup_step', ['step' => 'categories'])],
            ['label' => 'Brands', 'url' => route('ext.lazada.setup_step', ['step' => 'brands'])],
        ],
    ])
    @include('partials.channel-delete-store', [
        'action' => route('ext.lazada.stores.destroy'),
        'storeName' => $setting->store_name ?? '',
        'channelLabel' => 'Lazada',
    ])
@endif

<div id="lz-tab-connection" class="ch-set__panel" @if($csSection !== 'connection') hidden @endif>
    @if($canManageLazada)
        <form method="POST" action="{{ route('ext.lazada.toggle_mode') }}" data-cs-env-form hidden>
            @csrf
            <input type="hidden" name="mode" value="{{ $currentMode }}" data-cs-env-input>
        </form>
    @endif

    @foreach(['live', 'sandbox'] as $env)
        @php
            $sb = $env === 'sandbox';
            $p = $sb ? 'lz-sb-' : 'lz-';
            $hasTok = $sb ? $__hasSandboxToken : $__hasToken;
            $expired = $sb ? $__sandboxTokenExpired : $__tokenExpired;
            $expiresAt = $sb ? ($setting->sandbox_expires_at ?? null) : ($setting->expires_at ?? null);
        @endphp
        <div class="ch-env" data-cs-env-panel="{{ $env }}" @if($isSandbox !== $sb) hidden @endif>
            <x-ui.settings-sheet title="Keys and token" :id="'lz-keys-'.$env">
                <x-slot:tools>
                    @if($canManageLazada)
                        <div class="seg" role="tablist" aria-label="Lazada environment">
                            <button type="button" class="seg__opt" role="tab" aria-selected="{{ $isSandbox ? 'true' : 'false' }}" @if($isSandbox) aria-current="true" @endif
                                    data-cs-env-option="sandbox">Sandbox</button>
                            <button type="button" class="seg__opt" role="tab" aria-selected="{{ $isSandbox ? 'false' : 'true' }}" @unless($isSandbox) aria-current="true" @endunless
                                    data-cs-env-option="live">Production</button>
                        </div>
                    @else
                        <x-ui.badge state="neutral">{{ $isSandbox ? 'Sandbox' : 'Production' }}</x-ui.badge>
                    @endif
                </x-slot:tools>
                <div class="set-sheet__pad">
                    <x-channel.key-source keys="App Key and App Secret" portal="https://open.lazada.com" portal-name="Lazada Open Platform" />
                </div>
                <div class="set-sheet__row ch-tokenrow">
                    <span class="ch-tokenrow__state">
                        @if($hasTok && !$expired)
                            <x-ui.badge state="good">Token active</x-ui.badge>
                            @if($expiresAt)
                                <span class="ink-3">Expires {{ \Carbon\Carbon::parse($expiresAt)->diffForHumans() }}</span>
                            @endif
                        @elseif($hasTok && $expired)
                            <x-ui.badge state="bad">Token expired</x-ui.badge>
                            @unless($sb)<span class="ink-3">Refresh it under Do it by hand, or authorise again.</span>@endunless
                        @else
                            <x-ui.badge state="warn">No token</x-ui.badge>
                            <span class="ink-3">{{ $sb ? 'Save the sandbox keys, then authorise above.' : 'Authorise above.' }}</span>
                        @endif
                        <span class="ink-3">{{ $csSetupState }}</span>
                    </span>
                    @if($canManageLazada)
                        <span class="ch-tokenrow__acts">
                            <x-ui.button size="row" data-setup-open data-open="channel-setup">Set up store</x-ui.button>
                            <x-ui.button size="row" :href="route('ext.lazada.authorize', $sb ? ['store' => $setting->id ?? null, 'sandbox' => 1] : ['store' => $setting->id ?? null])" target="_blank" rel="noopener">Authorize shop</x-ui.button>
                        </span>
                    @endif
                </div>
            </x-ui.settings-sheet>

            <form method="POST" action="{{ route('ext.lazada.save') }}" id="lz-save-{{ $env }}" novalidate
                  @if($canManageLazada && $isSandbox === $sb) data-save-mode="page" @endif>
                @csrf
                <input type="hidden" name="env" value="{{ $env }}">
                <x-ui.settings-sheet title="This store" :id="'lz-store-'.$env">
                    <x-ui.input name="store_name" :id="$p.'store-name'" label="Store name" :required="true" autocomplete="off" :disabled="!$canManageLazada"
                        :value="$setting->store_name ?? ''"
                        help="How this store is named across VentaSync: the sidebar, the fulfillment tabs, the channels board." />
                    <x-channel.switch-field name="enabled" :id="$p.'enabled'" label="Active" :checked="(bool) ($setting->enabled ?? true)" :disabled="!$canManageLazada"
                        help="An active store syncs on the crons and shows its tabs. Switch off to pause the store without losing anything." />
                    <x-ui.select name="region" :id="$p.'region'" label="Region" :required="! $sb" placeholder="Choose a region" :options="$regionOptions"
                        :value="strtolower((string) ($setting->region ?? ''))" :disabled="!$canManageLazada"
                        :help="$sb ? 'Shared with production. Choosing here also changes the live form.' : 'Which Lazada country site this shop trades on. Production and sandbox share this one setting.'" />
                </x-ui.settings-sheet>

                <x-ui.settings-sheet :title="$sb ? 'Sandbox keys' : 'Keys'" :id="'lz-creds-'.$env">
                    @if($sb)
                        <x-ui.input name="sandbox_app_key" id="lz-sb-app-key" label="Sandbox App Key" autocomplete="off" mono :disabled="!$canManageLazada"
                            :value="$setting->sandbox_app_key ?? ''" />
                        <x-blotter.credential name="sandbox_app_secret" id="lz-sb-app-secret" label="Sandbox App Secret" channel="lazada"
                            hint="Stored encrypted."
                            :length="\App\Support\Credentials::length($setting->sandbox_app_secret ?? null)" :can-reveal="$canManageLazada" :disabled="!$canManageLazada" />
                    @else
                        <x-ui.input name="app_key" id="lz-app-key" label="App Key" autocomplete="off" mono :disabled="!$canManageLazada"
                            :value="$setting->app_key ?? ''" help="The app identifier from your Lazada Open Platform app. Not a secret, so it is shown in full." />
                        <x-blotter.credential name="app_secret" id="lz-app-secret" label="App Secret" channel="lazada"
                            hint="Stored encrypted. Read-only until you choose to edit it."
                            :length="\App\Support\Credentials::length($setting->app_secret ?? null)" :can-reveal="$canManageLazada" :disabled="!$canManageLazada" />
                    @endif
                    <x-channel.readout :id="$p.'redirect'" label="Redirect URI" :value="$defaultRedirect" data-select-on-click
                        :help="'Register this exact URL in your Lazada Open Platform '.($sb ? 'sandbox' : 'production').' app. It is always https. To change it, edit APP_URL in the environment file.'" />
                </x-ui.settings-sheet>
            </form>

            <details class="ch-hand">
                <summary>Do it by hand</summary>
                @if($canManageLazada)
                    <x-ui.settings-sheet title="Exchange an auth code by hand" :id="'lz-exchange-'.$env"
                        :line="$sb ? null : 'Only needed when the automatic exchange did not run, for example if you copied the redirect URL out of the address bar.'">
                        <form method="POST" action="{{ route('ext.lazada.token_create') }}" class="set-sheet__row ch-inline-form" novalidate>
                            @csrf
                            @if($sb)<input type="hidden" name="sandbox" value="1">@endif
                            <x-ui.input name="code" :id="$p.'code'" label="Auth code"
                                :value="$sb ? ($setting->sandbox_auth_code ?? '') : ($setting->auth_code ?? session('lazada_last_auth_code') ?? '')"
                                :placeholder="$sb ? 'Paste the sandbox code here' : 'Fills in after the callback, or paste it here'" />
                            <x-ui.button type="submit" size="row">Exchange</x-ui.button>
                        </form>
                    </x-ui.settings-sheet>
                    <x-ui.settings-sheet title="Refresh an expired token" :id="'lz-refresh-'.$env"
                        :line="$sb ? null : 'Lazada access tokens last about two days. The scheduled job renews them every six hours, so this is here for when that job has not run.'">
                        <form method="POST" action="{{ route('ext.lazada.token_refresh') }}" class="set-sheet__row">
                            @csrf
                            @if($sb)<input type="hidden" name="sandbox" value="1">@endif
                            <x-ui.button type="submit" size="row">{{ $sb ? 'Refresh sandbox token' : 'Refresh access token' }}</x-ui.button>
                        </form>
                    </x-ui.settings-sheet>
                @else
                    <p class="note">Authorising and refreshing tokens need the Lazada manage permission.</p>
                @endif
            </details>

            @if($sb && $canManageLazada)
                <form method="POST" action="{{ route('ext.lazada.sandbox_token_save') }}" novalidate data-save-mode="beside">
                    @csrf
                    <x-ui.settings-sheet title="Paste a token instead" id="lz-paste-token"
                        line="If you cannot sign in as the sandbox test seller, Lazada Open Platform's own API Explorer has a Get Token button that hands you a sandbox access token directly. Paste it here and the OAuth steps above can be skipped entirely. Saving switches the shop to sandbox.">
                        <x-blotter.credential name="sandbox_access_token" id="lz-sb-paste-token" label="Sandbox access token" channel="lazada"
                            :length="\App\Support\Credentials::length($setting->sandbox_access_token ?? null)" :can-reveal="$canManageLazada"
                            placeholder="Paste the token from the Get Token button" required />
                        <x-ui.input name="expires_in_days" id="lz-sb-expires" label="Good for" type="number" value="7" min="1" max="365" mono num suffix="days"
                            help="Anything from 1 to 365 days. Lazada does not say how long a pasted token lasts, so this is what VentaSync will assume." />
                    </x-ui.settings-sheet>
                    <div class="form-acts">
                        <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                        <x-ui.button type="submit" variant="primary">Save sandbox token</x-ui.button>
                    </div>
                </form>
            @endif
        </div>
    @endforeach
</div>

<div id="lz-tab-newlistings" class="ch-set__panel" @if($csSection !== 'newlistings') hidden @endif>
    @include('channels.settings.new-listings', ['channel' => 'lazada'])
</div>

<div id="lz-tab-status" class="ch-set__panel" @if($csSection !== 'status') hidden @endif>
    @foreach([
        ['order', 'Order status mapping', 'When a Lazada order is synced, its Lazada status becomes the sales order status chosen here.', route('ext.lazada.order_status_map'), 'Lazada status', collect($lazadaStatuses)->mapWithKeys(fn ($k) => [$k => $k])->all(), $orderStatusMap, 'Save order mapping'],
        ['return', 'Return status mapping', 'When a Lazada return is synced, its status becomes the sales order status chosen here. Leave a row unmapped to make it change nothing.', route('ext.lazada.reverse_status_map'), 'Lazada return status', $reverseStatuses, $reverseStatusMap, 'Save return mapping'],
    ] as [$mapKind, $mapTitle, $mapLine, $mapAction, $mapHead, $mapRows, $mapCurrent, $mapSave])
        <form method="POST" action="{{ $mapAction }}" novalidate @if($canManageLazada) data-save-mode="beside" @endif>
            @csrf
            <x-ui.settings-sheet :title="$mapTitle" :line="$mapLine" :id="'lz-map-'.$mapKind">
                <div class="tscroll">
                    <table class="table table--phone-cards">
                        <caption class="sr-only">{{ $mapTitle }}</caption>
                        <thead><tr><th>{{ $mapHead }}</th><th>Sales order status</th></tr></thead>
                        <tbody>
                            @foreach($mapRows as $key => $label)
                                <tr>
                                    <td data-label="{{ $mapHead }}"><span class="mono ch-code">{{ $key }}</span></td>
                                    <td data-label="Sales order status">
                                        <select name="map[{{ $key }}]" class="select select--row ch-map-select" aria-label="Sales order status for {{ $key }}" @disabled(!$canManageLazada)>
                                            <option value="" @selected(! isset($mapCurrent[$key]))>Not mapped</option>
                                            @foreach($salesOrderStatuses as $os)
                                                <option value="{{ $os->order_status_id }}" @selected((int) ($mapCurrent[$key] ?? 0) === (int) $os->order_status_id)>{{ $os->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.settings-sheet>
            @if($canManageLazada)
                <div class="form-acts">
                    <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                    <x-ui.button type="submit" variant="primary">{{ $mapSave }}</x-ui.button>
                </div>
            @endif
        </form>
    @endforeach
</div>

@if($canManageLazada)
<div id="lz-tab-explorer" class="ch-set__panel" @if($csSection !== 'explorer') hidden @endif>
    <x-ui.settings-sheet title="API explorer" id="lz-explorer"
        line="Calls the Lazada API directly with this shop's credentials. Signing and timestamps are generated for you. Anything you run here is recorded in the API log.">
        <div class="set-sheet__pad">
        <div class="api-explorer" data-lz-explorer>
            <div class="api-panel">
                <label class="lsearch api-search">
                    <span class="sr-only">Search endpoints</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" id="api-endpoint-search" data-lz-ex-search placeholder="Search endpoints">
                </label>

                <div class="api-list" id="api-endpoint-list">
                    <div class="api-cat">Seller</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Seller","method":"GET","auth":true,"path":"/seller/get","desc":"Fetch seller/account info.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/seller/get</span><div class="api-hint">Seller and account info</div></button>

                    <div class="api-cat">Catalog</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Category Tree","method":"GET","auth":false,"path":"/category/tree/get","desc":"Fetch category tree.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/category/tree/get</span><div class="api-hint">Public, no token needed</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Category Attributes","method":"GET","auth":false,"path":"/category/attributes/get","desc":"Get attributes for a primary category.","params":[{"k":"primary_category_id","req":true,"ph":"9257"}]}'><span class="api-badge get">GET</span><span class="api-code">/category/attributes/get</span><div class="api-hint">primary_category_id</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Brands Query","method":"GET","auth":false,"path":"/category/brands/query","desc":"Brands list (uses startRow/pageSize internally).","params":[{"k":"page_no","req":false,"ph":"1"},{"k":"page_size","req":false,"ph":"50"},{"k":"brand_name","req":false,"ph":"Morley"}]}'><span class="api-badge get">GET</span><span class="api-code">/category/brands/query</span><div class="api-hint">Paging, optional brand_name</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Products (List)","method":"GET","auth":true,"path":"/products/get","desc":"List products.","params":[{"k":"filter","req":false,"ph":"all"},{"k":"limit","req":false,"ph":"10"},{"k":"offset","req":false,"ph":"0"}]}'><span class="api-badge get">GET</span><span class="api-code">/products/get</span><div class="api-hint">Token required</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"QC Status","method":"GET","auth":true,"path":"/product/qc/status/get","desc":"QC status by seller_sku.","params":[{"k":"seller_sku","req":true,"ph":"MY-SKU"}]}'><span class="api-badge get">GET</span><span class="api-code">/product/qc/status/get</span><div class="api-hint">seller_sku</div></button>

                    <div class="api-cat">Products</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Create Product","method":"POST","auth":true,"path":"/product/create","desc":"Create product. Lazada expects payload as a JSON or XML string.","params":[{"k":"payload","req":true,"type":"payload"}]}'><span class="api-badge post">POST</span><span class="api-code">/product/create</span><div class="api-hint">payload required</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Update Product","method":"POST","auth":true,"path":"/product/update","desc":"Update product. payload required.","params":[{"k":"payload","req":true,"type":"payload"}]}'><span class="api-badge post">POST</span><span class="api-code">/product/update</span><div class="api-hint">payload required</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Remove Product","method":"POST","auth":true,"path":"/product/remove","desc":"Remove product or SKUs. Lazada expects seller_sku_list and/or sku_id_list as JSON-array strings (max 50).","params":[{"k":"seller_sku_list","req":false,"ph":"[\\\"test00111\\\",\\\"test00222\\\"]"},{"k":"sku_id_list","req":false,"ph":"[\\\"SkuId_123_456\\\",\\\"SkuId_123_789\\\"]"}]}'><span class="api-badge post">POST</span><span class="api-code">/product/remove</span><div class="api-hint">seller_sku_list, sku_id_list</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Update Price/Qty","method":"POST","auth":true,"path":"/product/price_quantity/update","desc":"Update price + quantity.","params":[{"k":"seller_sku","req":true,"ph":"MY-SKU"},{"k":"price","req":true,"ph":"999"},{"k":"quantity","req":true,"ph":"10"}]}'><span class="api-badge post">POST</span><span class="api-code">/product/price_quantity/update</span><div class="api-hint">seller_sku, price, quantity</div></button>

                    <div class="api-cat">Orders</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Orders (Range)","method":"GET","auth":true,"path":"/orders/get","desc":"Orders list.","params":[{"k":"update_after","req":false,"ph":""},{"k":"sort_direction","req":false,"ph":"DESC"},{"k":"limit","req":false,"ph":"10"},{"k":"offset","req":false,"ph":"0"}]}'><span class="api-badge get">GET</span><span class="api-code">/orders/get</span><div class="api-hint">update_after, limit, offset</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Order (Single)","method":"GET","auth":true,"path":"/order/get","desc":"Fetch one order.","params":[{"k":"order_id","req":true,"ph":"123"}]}'><span class="api-badge get">GET</span><span class="api-code">/order/get</span><div class="api-hint">order_id</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Order Items","method":"GET","auth":true,"path":"/order/items/get","desc":"Items for an order.","params":[{"k":"order_id","req":true,"ph":"123"}]}'><span class="api-badge get">GET</span><span class="api-code">/order/items/get</span><div class="api-hint">order_id</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Pack Order","method":"POST","auth":true,"path":"/order/pack","desc":"Pack order items.","params":[{"k":"delivery_type","req":true,"ph":"dropship"},{"k":"shipping_provider","req":true,"ph":""},{"k":"order_item_ids","req":true,"ph":"comma separated"}]}'><span class="api-badge post">POST</span><span class="api-code">/order/pack</span><div class="api-hint">delivery_type, shipping_provider, order_item_ids</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Ready To Ship (RTS)","method":"POST","auth":true,"path":"/order/rts","desc":"Mark packed items as ready to ship.","params":[{"k":"delivery_type","req":true,"ph":"dropship"},{"k":"shipping_provider","req":true,"ph":""},{"k":"tracking_number","req":false,"ph":""},{"k":"order_item_ids","req":true,"ph":"comma separated"}]}'><span class="api-badge post">POST</span><span class="api-code">/order/rts</span><div class="api-hint">delivery_type, shipping_provider, order_item_ids</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Shipping Label (AWB)","method":"GET","auth":true,"path":"/order/package/document/get","desc":"Fetch shipping label or document for an order.","params":[{"k":"order_id","req":true,"ph":"123"},{"k":"doc_type","req":false,"ph":"shippingLabel"}]}'><span class="api-badge get">GET</span><span class="api-code">/order/package/document/get</span><div class="api-hint">order_id, doc_type</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Cancel Order Item","method":"POST","auth":true,"path":"/order/cancel","desc":"Cancel an order item.","params":[{"k":"reason_id","req":true,"ph":""},{"k":"order_item_id","req":true,"ph":""},{"k":"reason_detail","req":false,"ph":""}]}'><span class="api-badge post">POST</span><span class="api-code">/order/cancel</span><div class="api-hint">reason_id, order_item_id</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Validate Cancel","method":"GET","auth":true,"path":"/order/reverse/cancel/validate","desc":"Validate whether an order can be canceled.","params":[{"k":"order_id","req":true,"ph":"123"}]}'><span class="api-badge get">GET</span><span class="api-code">/order/reverse/cancel/validate</span><div class="api-hint">order_id</div></button>

                    <div class="api-cat">Images</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Image Upload (Base64)","method":"POST","auth":true,"path":"/image/upload","desc":"Upload base64 image (returns a Lazada-hosted link).","params":[{"k":"image","req":true,"ph":"base64 data"}]}'><span class="api-badge post">POST</span><span class="api-code">/image/upload</span><div class="api-hint">image, base64</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Images Migrate","method":"POST","auth":true,"path":"/images/migrate","desc":"Migrate public URLs to Lazada-hosted images. payload required.","params":[{"k":"payload","req":true,"type":"payload"}]}'><span class="api-badge post">POST</span><span class="api-code">/images/migrate</span><div class="api-hint">payload required</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Image Response Get","method":"GET","auth":true,"path":"/image/response/get","desc":"Fetch migrate results by batch_id.","params":[{"k":"batch_id","req":true,"ph":"batch id"}]}'><span class="api-badge get">GET</span><span class="api-code">/image/response/get</span><div class="api-hint">batch_id</div></button>

                    <div class="api-cat">Finance</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Transaction Details","method":"GET","auth":true,"path":"/finance/transaction/details/get","desc":"Transaction and fee details.","params":[{"k":"start_time","req":true,"ph":""},{"k":"end_time","req":true,"ph":""},{"k":"limit","req":false,"ph":"10"},{"k":"offset","req":false,"ph":"0"}]}'><span class="api-badge get">GET</span><span class="api-code">/finance/transaction/details/get</span><div class="api-hint">start_time, end_time</div></button>

                    <div class="api-cat">Reviews</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Review History List","method":"GET","auth":true,"path":"/review/seller/history/list","desc":"List review history for the seller within a date range (7-day window at most).","params":[{"k":"start_date","req":true,"ph":"2026-02-23"},{"k":"end_date","req":true,"ph":"2026-03-02"},{"k":"page_no","req":false,"ph":"1"},{"k":"page_size","req":false,"ph":"50"}]}'><span class="api-badge get">GET</span><span class="api-code">/review/seller/history/list</span><div class="api-hint">start_date, end_date, page_no, page_size</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Review Detail (Batch)","method":"GET","auth":true,"path":"/review/seller/list/v2","desc":"Get detailed review info by review ID list (JSON array of integers, max 20).","params":[{"k":"review_id_list","req":true,"ph":"[123456]"}]}'><span class="api-badge get">GET</span><span class="api-code">/review/seller/list/v2</span><div class="api-hint">review_id_list, a JSON array</div></button>

                    <div class="api-cat">Returns</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Reverse Orders List","method":"GET","auth":true,"path":"/reverse/getreverseordersforseller","desc":"List reverse orders (returns and refunds) for the seller, with pagination.","params":[{"k":"pageNo","req":false,"ph":"1"},{"k":"pageSize","req":false,"ph":"50"},{"k":"create_time_start","req":false,"ph":""},{"k":"create_time_end","req":false,"ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/reverse/getreverseordersforseller</span><div class="api-hint">pageNo, pageSize, date filters</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Reverse Order Detail","method":"GET","auth":true,"path":"/order/reverse/return/detail/list","desc":"Get detail for a specific reverse order.","params":[{"k":"reverseOrderId","req":true,"ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/order/reverse/return/detail/list</span><div class="api-hint">reverseOrderId</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Reverse Order History","method":"GET","auth":true,"path":"/order/reverse/return/history/list","desc":"Communication history for a reverse order line.","params":[{"k":"reverseOrderLineId","req":true,"ph":""},{"k":"pageSize","req":false,"ph":"10"},{"k":"pageNumber","req":false,"ph":"1"}]}'><span class="api-badge get">GET</span><span class="api-code">/order/reverse/return/history/list</span><div class="api-hint">reverseOrderLineId</div></button>
                </div>
            </div>

            <div class="api-panel">
                <div class="api-split">
                    <div>
                        <span class="ch-ex__label">Selected endpoint</span>
                        <div class="api-mini" data-lz-ex-name>None selected</div>
                        <div class="api-hint" data-lz-ex-desc></div>
                    </div>
                    <div>
                        <span class="ch-ex__label">If a call comes back wrong</span>
                        <div class="api-hint">
                            <p class="note">A payload has to be one string. Paste a JSON object and it is encoded for you, but Lazada still expects its own structure inside.</p>
                            <p class="note">E005, Invalid Request Format, usually means the endpoint wanted the payload in a shape it did not get.</p>
                            <p class="note">Repeated timestamps in the log mean you are reading an old row. The newest is at the top.</p>
                        </div>
                    </div>
                </div>

                @if($result && $resultTab === 'explorer')
                    @include('partials.channel-last-result', ['result' => $result, 'channel' => 'Lazada'])
                @endif
                <form method="POST" action="{{ route('ext.lazada.explorer_run') }}" data-lz-ex-form class="ch-ex__form" novalidate>
                    @csrf
                    <div class="grid grid--2">
                        <x-ui.field for="api-explorer-method" label="Method">
                            <select id="api-explorer-method" name="method" class="select" data-lz-ex-method>
                                <option value="GET" @selected(old('method', 'GET') === 'GET')>GET</option>
                                <option value="POST" @selected(old('method') === 'POST')>POST</option>
                            </select>
                        </x-ui.field>
                        <div class="field">
                            <span class="label">Send with the request <button type="button" class="help" data-tip="Needed for seller, product, order and finance endpoints. The category and brand endpoints are public." aria-label="About the access token: Needed for seller, product, order and finance endpoints. The category and brand endpoints are public.">?</button></span>
                            <x-ui.checkbox name="auth_required" label="Access token" :checked="(bool) old('auth_required')" data-lz-ex-auth />
                        </div>
                    </div>
                    <x-ui.input name="api_path" id="api-explorer-path" label="API path" mono data-lz-ex-path :value="old('api_path', '/seller/get')" placeholder="/seller/get" help="A leading slash is added for you." />
                    <div class="field">
                        <span class="label">Parameters</span>
                        <p class="note ch-ex__note">Fill the table and the JSON below is written for you. A value that parses as JSON is sent as JSON.</p>
                        <div class="tscroll">
                            <table class="table api-kv">
                                <caption class="sr-only">Parameters</caption>
                                <thead>
                                    <tr>
                                        <th class="ch-kv-name">Name</th>
                                        <th>Value</th>
                                        <th class="col-menu"><span class="sr-only">Remove</span></th>
                                    </tr>
                                </thead>
                                <tbody data-lz-ex-kv></tbody>
                            </table>
                        </div>
                        <div class="api-row-actions">
                            <x-ui.button size="row" icon="plus" data-lz-ex-add>Add parameter</x-ui.button>
                            <x-ui.button size="row" data-lz-ex-sync>Read from JSON</x-ui.button>
                            <x-ui.button size="row" data-lz-ex-sample hidden>Insert sample payload</x-ui.button>
                        </div>
                    </div>
                    <x-ui.field for="api-explorer-params" label="Parameters as JSON" help="Edit here or in the table above, whichever is easier. A payload is shown expanded here and flattened to the single string Lazada wants when the request is sent.">
                        <textarea id="api-explorer-params" name="params_json_pretty" rows="10" class="input textarea mono" data-lz-ex-pretty placeholder='{"limit":10,"offset":0}'>{{ old('params_json_pretty', "{\n  \"payload\": {\n    \"Request\": {}\n  }\n}") }}</textarea>
                    </x-ui.field>
                    <input type="hidden" name="params_json" data-lz-ex-hidden value="{{ old('params_json', '{"payload":"<xml_or_json_payload_here>"}') }}">
                    <div class="form-acts ch-ex__acts">
                        <span class="note">The response lands on the API log tab.</span>
                        <x-ui.button type="submit" variant="primary">Run request</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
        </div>
    </x-ui.settings-sheet>
</div>
@endif

<div id="lz-tab-logs" class="ch-set__panel" @if($csSection !== 'logs') hidden @endif>
    @include('partials.channel-api-log', [
        'logChannel' => 'Lazada',
        'canManage' => $canManageLazada,
        'logMode' => $setting->api_log_mode ?? 'all',
        'modeUrl' => route('ext.lazada.api_log_mode'),
        'logs' => $logs,
        'clearUrl' => route('ext.lazada.clear_api_logs'),
        'map' => [
            'path' => 'api_path', 'status' => 'response_status',
            'okFn' => fn ($r) => (bool) $r->ok,
            'ms' => null, 'pack' => 'pack', 'signed' => 'auth_required',
            'request' => 'request_params', 'response' => 'response_body',
            'requestLabel' => 'Request parameters',
        ],
    ])

    @if($canManageLazada)
        <x-ui.settings-sheet title="Free up space" id="lz-purge"
            line="Every synced Lazada order, order line and return keeps the full API response it came from. Clearing those payloads on older rows frees database space and changes nothing about the orders themselves.">
            <form method="POST" action="{{ route('ext.lazada.purge_raw') }}" class="set-sheet__row ch-inline-form" novalidate>
                @csrf
                <x-ui.input name="days" id="lz-purge-days" label="Clear payloads older than" type="number" value="30" min="1" max="3650" required mono num suffix="days" help="Anything from 1 to 3650 days." />
                <x-ui.button type="submit" variant="danger" size="row"
                    data-confirm="Clear the stored API payloads on Lazada rows older than the number of days given?"
                    data-confirm-text="The orders and returns stay, only the raw payloads go, and this cannot be undone."
                    data-confirm-label="Clear stored payloads">Clear stored payloads</x-ui.button>
            </form>
        </x-ui.settings-sheet>
    @endif
</div>

@if($canManageLazada)
<div id="lz-tab-automations" class="ch-set__panel" @if($csSection !== 'automations') hidden @endif>
    @include('partials._automations_tab', ['extension' => 'lazada', 'storeId' => null])
</div>
@endif

</div>
</x-channel.settings>
