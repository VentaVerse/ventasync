@php
    $canManageTiktok = auth()->user()?->hasPermission('manage_tiktok/settings') ?? false;

    $currentMode = $setting->mode ?? 'live';
    $isSandbox = $currentMode === 'sandbox';

    $hasCredentials = ($setting->app_key ?? '') !== '' && ($setting->app_secret ?? '') !== '';
    $hasToken = !empty($setting->access_token ?? '');
    $tokenExpired = $hasToken && ($setting->expires_at ?? null) && \Carbon\Carbon::parse($setting->expires_at)->lt(now());
    $hasShop = !empty($setting->shop_cipher ?? '');

    $hasSandboxCredentials = ($setting->sandbox_app_key ?? '') !== '' && ($setting->sandbox_app_secret ?? '') !== '';
    $hasSandboxToken = !empty($setting->sandbox_access_token ?? '');
    $sandboxTokenExpired = $hasSandboxToken && ($setting->sandbox_expires_at ?? null) && \Carbon\Carbon::parse($setting->sandbox_expires_at)->lt(now());

    $packs = [
        'shops' => 'Shops', 'products' => 'Products', 'orders' => 'Orders',
        'logistics' => 'Logistics', 'finance' => 'Finance', 'full' => 'Everything',
    ];

    $csKnown = ['connection', 'status', 'logs', 'newlistings'];
    if ($canManageTiktok) { $csKnown[] = 'explorer'; $csKnown[] = 'automations'; }
    $csSection = in_array(request('tab'), $csKnown, true) ? request('tab') : 'connection';
    $resultTab = in_array(session('settings_tab'), $csKnown, true) ? session('settings_tab') : 'connection';

    $csCategories = \Extensions\TikTok\Models\TikTokCategory::query()->count();
    $csHasShop = $isSandbox ? !empty($setting->sandbox_shop_cipher ?? '') : $hasShop;
    $csShopName = $isSandbox
        ? (string) (($setting->sandbox_shop_name ?? '') ?: ($setting->sandbox_shop_id ?? ''))
        : (string) ($setting->shop_name ?: ($setting->shop_id ?? ''));
    $csSetUp = $csHasShop && $csCategories > 0;
    $csSetupState = ($csHasShop ? 'Shop ' . ($csShopName !== '' ? $csShopName : 'fetched') : 'No shop yet')
        . ', ' . ($csCategories > 0 ? number_format($csCategories) . ' ' . \Illuminate\Support\Str::plural('category', $csCategories) . ' on file' : 'no categories yet');

    $csSaveForm = match (true) {
        ! $canManageTiktok => null,
        $csSection === 'connection' => $isSandbox ? 'tt-save-sandbox' : 'tt-save-live',
        $csSection === 'newlistings' => 'nl-form-tiktok',
        default => null,
    };
    $csSaveLabel = $csSection === 'connection' ? 'Save connection' : 'Save';
    $csLine = (($setting->store_name ?? '') !== '' ? $setting->store_name : 'This store') . ' on TikTok Shop, ' . ($isSandbox ? 'sandbox' : 'production') . '.';
@endphp
<x-channel.settings :section="$csSection" :line="$csLine">
    <x-slot:actions>
        @if($setting->enabled ?? true)
            <x-ui.badge state="good">Active</x-ui.badge>
        @else
            <x-ui.badge state="neutral">Paused</x-ui.badge>
        @endif
        @if($canManageTiktok)
            <x-ui.row-menu label="More for this store" id="tt-store-more">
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
        @unless($canManageTiktok)
            <x-ui.banner state="info"><strong>You can look, not change.</strong> Settings, status mapping and the API record are readable with the TikTok view permission. Editing credentials, authorising the shop and clearing logs need the manage tier.</x-ui.banner>
        @endunless
        @if($result && $resultTab !== 'explorer')
            @include('partials.channel-last-result', ['result' => $result, 'channel' => 'TikTok Shop', 'mode' => 'note'])
        @endif
    </x-slot:banners>

<div class="ch-set__body" data-channel-settings data-tab-prefix="tt-tab-" data-tab-storage-key="tt-active-tab" data-default-tab="">

@if($canManageTiktok)
    @include('partials.channel-setup', [
        'channelLabel' => 'TikTok Shop',
        'storeName' => $setting->store_name ?? '',
        'run' => (bool) session('settings_setup'),
        'steps' => [
            ['label' => 'Shop', 'url' => route('ext.tiktok.setup_step', ['step' => 'shop'])],
            ['label' => 'Categories', 'url' => route('ext.tiktok.setup_step', ['step' => 'categories'])],
        ],
    ])
    @include('partials.channel-delete-store', [
        'action' => route('ext.tiktok.stores.destroy'),
        'storeName' => $setting->store_name ?? '',
        'channelLabel' => 'TikTok',
    ])
@endif

<div id="tt-tab-connection" class="ch-set__panel" @if($csSection !== 'connection') hidden @endif>
    @if($canManageTiktok)
        <form method="POST" action="{{ route('ext.tiktok.toggle_mode') }}" data-cs-env-form hidden>
            @csrf
            <input type="hidden" name="mode" value="{{ $currentMode }}" data-cs-env-input>
        </form>
    @endif

    @foreach(['live', 'sandbox'] as $env)
        @php
            $sb = $env === 'sandbox';
            $p = $sb ? 'tt-sb-' : 'tt-';
            $hasTok = $sb ? $hasSandboxToken : $hasToken;
            $expired = $sb ? $sandboxTokenExpired : $tokenExpired;
            $expiresAt = $sb ? ($setting->sandbox_expires_at ?? null) : ($setting->expires_at ?? null);
        @endphp
        <div class="ch-env" data-cs-env-panel="{{ $env }}" @if($isSandbox !== $sb) hidden @endif>
            <x-ui.settings-sheet title="Keys and token" :id="'tt-keys-'.$env">
                <x-slot:tools>
                    @if($canManageTiktok)
                        <div class="seg" role="tablist" aria-label="TikTok Shop environment">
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
                    <x-channel.key-source keys="App Key and App Secret" portal="https://partner.tiktokshop.com" portal-name="TikTok Shop Partner Center" />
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
                    @if($canManageTiktok)
                        <span class="ch-tokenrow__acts">
                            <x-ui.button size="row" data-setup-open data-open="channel-setup">Set up store</x-ui.button>
                            <x-ui.button size="row" :href="route('ext.tiktok.authorize', ['store' => $setting->id ?? null])" target="_blank" rel="noopener">Authorize shop</x-ui.button>
                        </span>
                    @endif
                </div>
            </x-ui.settings-sheet>

            <form method="POST" action="{{ route('ext.tiktok.save') }}" id="tt-save-{{ $env }}" novalidate
                  @if($canManageTiktok && $isSandbox === $sb) data-save-mode="page" @endif>
                @csrf
                <input type="hidden" name="env" value="{{ $env }}">
                <x-ui.settings-sheet title="This store" :id="'tt-store-'.$env">
                    <x-ui.input name="store_name" :id="$p.'store-name'" label="Store name" :required="true" autocomplete="off" :disabled="!$canManageTiktok"
                        :value="$setting->store_name ?? ''"
                        help="How this store is named across VentaSync: the sidebar, the fulfillment tabs, the channels board." />
                    <x-channel.switch-field name="enabled" :id="$p.'enabled'" label="Active" :checked="(bool) ($setting->enabled ?? true)" :disabled="!$canManageTiktok"
                        help="An active store syncs on the crons and shows its tabs. Switch off to pause the store without losing anything." />
                </x-ui.settings-sheet>

                <x-ui.settings-sheet :title="$sb ? 'Sandbox keys' : 'Keys'" :id="'tt-creds-'.$env">
                    @if($sb)
                        <x-ui.input name="sandbox_app_key" id="tt-sb-app-key" label="Sandbox App Key" autocomplete="off" mono :disabled="!$canManageTiktok"
                            :value="$setting->sandbox_app_key ?? ''" />
                        <x-blotter.credential name="sandbox_app_secret" id="tt-sb-app-secret" label="Sandbox App Secret" channel="tiktok"
                            hint="Stored encrypted. Read-only until you choose to edit it."
                            :length="\App\Support\Credentials::length($setting->sandbox_app_secret ?? null)" :can-reveal="$canManageTiktok" :disabled="!$canManageTiktok" />
                    @else
                        <x-ui.input name="app_key" id="tt-app-key" label="App Key" autocomplete="off" mono :disabled="!$canManageTiktok"
                            :value="$setting->app_key ?? ''" help="The app identifier from TikTok Shop Partner Center. Not a secret, so it is shown in full." />
                        <x-blotter.credential name="app_secret" id="tt-app-secret" label="App Secret" channel="tiktok"
                            hint="Stored encrypted. Read-only until you choose to edit it."
                            :length="\App\Support\Credentials::length($setting->app_secret ?? null)" :can-reveal="$canManageTiktok" :disabled="!$canManageTiktok" />
                    @endif
                    <x-channel.readout :id="$p.'redirect'" label="Redirect URI" :value="$defaultRedirect" data-select-on-click
                        :help="'Register this exact URL in your TikTok Shop '.($sb ? 'sandbox app' : 'app').'. It is always https. To change it, edit APP_URL in the environment file.'" />
                </x-ui.settings-sheet>
            </form>

            <details class="ch-hand">
                <summary>Do it by hand</summary>
                @if($canManageTiktok)
                    <x-ui.settings-sheet title="Exchange an auth code by hand" :id="'tt-exchange-'.$env"
                        :line="$sb ? null : 'Only needed when the automatic exchange did not run, for example if you copied the redirect URL out of the address bar.'">
                        <form method="POST" action="{{ route('ext.tiktok.token_get') }}" class="set-sheet__row ch-inline-form" novalidate>
                            @csrf
                            <x-ui.input name="code" :id="$p.'code'" label="Auth code"
                                :placeholder="$sb ? 'Paste the sandbox code here' : 'Fills in after the callback, or paste it here'" />
                            <x-ui.button type="submit" size="row">Exchange</x-ui.button>
                        </form>
                    </x-ui.settings-sheet>
                    @if(! $sb && $hasShop)
                        <x-ui.settings-sheet title="Authorised shop" id="tt-shop-facts">
                            <div class="set-sheet__pad">
                                <div class="kvs">
                                    <div class="kv"><span class="ink-3">Shop</span><span>{{ $setting->shop_name ?? 'Not named' }}</span></div>
                                    <div class="kv"><span class="ink-3">Shop ID</span><span class="mono">{{ $setting->shop_id ?? 'Not set' }}</span></div>
                                    <div class="kv"><span class="ink-3">Shop code</span><span class="mono">{{ $setting->shop_code ?? 'Not set' }}</span></div>
                                    <div class="kv"><span class="ink-3">Shop cipher</span><span class="mono">{{ $setting->shop_cipher ?? 'Not set' }}</span></div>
                                    <div class="kv"><span class="ink-3">Region</span><span class="mono">{{ ($setting->region ?? '') !== '' ? strtoupper($setting->region) : 'Not set' }}</span></div>
                                    <div class="kv"><span class="ink-3">Warehouse</span><span class="mono">{{ $setting->warehouse_id ?? 'Not set' }}</span></div>
                                </div>
                            </div>
                        </x-ui.settings-sheet>
                    @endif
                    <x-ui.settings-sheet title="Refresh an expired token" :id="'tt-refresh-'.$env"
                        :line="$sb ? null : 'TikTok access tokens last about seven days. The scheduled job renews them, so this is here for when that job has not run.'">
                        <form method="POST" action="{{ route('ext.tiktok.token_refresh') }}" class="set-sheet__row">
                            @csrf
                            <x-ui.button type="submit" size="row">{{ $sb ? 'Refresh sandbox token' : 'Refresh access token' }}</x-ui.button>
                        </form>
                    </x-ui.settings-sheet>
                @else
                    <p class="note">Authorising, fetching the shop and refreshing tokens need the TikTok manage permission.</p>
                @endif
            </details>
        </div>
    @endforeach

    <details class="ch-hand">
        <summary>First time here?</summary>
        <section class="sheet" aria-label="First time here?">
            <ol class="note">
                <li>Register a developer account at <span class="mono">partner.tiktokshop.com</span>. This is the seller side. <span class="mono">developers.tiktok.com</span> is a different platform and will not sync shops, orders or products.</li>
                <li>Create an app in the Partner Center. It gives you an App Key and an App Secret.</li>
                <li>Paste the Redirect URI shown above into that app's settings, exactly as it appears.</li>
                <li>Put the App Key and App Secret in the fields above and save.</li>
                <li>Authorise the shop, then fetch the shop so the shop cipher is stored.</li>
            </ol>
        </section>
    </details>
</div>

<div id="tt-tab-newlistings" class="ch-set__panel" @if($csSection !== 'newlistings') hidden @endif>
    @include('channels.settings.new-listings', ['channel' => 'tiktok'])
</div>

<div id="tt-tab-status" class="ch-set__panel" @if($csSection !== 'status') hidden @endif>
    @foreach([
        ['order', 'Order status mapping', 'When a TikTok order is synced, its TikTok status becomes the sales order status chosen here.', route('ext.tiktok.order_status_map'), 'TikTok status', collect($tikTokStatuses)->mapWithKeys(fn ($k) => [$k => $k])->all(), $orderStatusMap, 'Save order mapping'],
        ['return', 'Return status mapping', 'When a TikTok Shop return is synced, its status becomes the sales order status chosen here. Leave a row unmapped to make it change nothing.', route('ext.tiktok.return_status_map'), 'TikTok return status', $tikTokReturnStatuses ?? [], $returnStatusMap ?? [], 'Save return mapping'],
    ] as [$mapKind, $mapTitle, $mapLine, $mapAction, $mapHead, $mapRows, $mapCurrent, $mapSave])
        <form method="POST" action="{{ $mapAction }}" novalidate @if($canManageTiktok) data-save-mode="beside" @endif>
            @csrf
            <x-ui.settings-sheet :title="$mapTitle" :line="$mapLine" :id="'tt-map-'.$mapKind">
                <div class="tscroll">
                    <table class="table table--phone-cards">
                        <caption class="sr-only">{{ $mapTitle }}</caption>
                        <thead><tr><th>{{ $mapHead }}</th><th>Sales order status</th></tr></thead>
                        <tbody>
                            @foreach($mapRows as $key => $label)
                                <tr>
                                    <td data-label="{{ $mapHead }}"><span class="mono ch-code">{{ $key }}</span></td>
                                    <td data-label="Sales order status">
                                        <select name="map[{{ $key }}]" class="select select--row ch-map-select" aria-label="Sales order status for {{ $key }}" @disabled(!$canManageTiktok)>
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
            @if($canManageTiktok)
                <div class="form-acts">
                    <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                    <x-ui.button type="submit" variant="primary">{{ $mapSave }}</x-ui.button>
                </div>
            @endif
        </form>
    @endforeach
</div>

@if($canManageTiktok)
<div id="tt-tab-explorer" class="ch-set__panel" @if($csSection !== 'explorer') hidden @endif>
    <x-ui.settings-sheet title="API explorer" id="tt-explorer"
        line="Calls the TikTok Shop API directly with this shop's credentials. The signing fields (app key, timestamp, signature and shop cipher) are generated for you. Anything you run here is recorded in the API log.">
        <div class="set-sheet__pad">
        <div class="api-explorer" data-cs-explorer>
            <div class="api-panel">
                <label class="lsearch api-search">
                    <span class="sr-only">Search endpoints</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" id="api-endpoint-search" data-cs-ex-search placeholder="Search endpoints">
                </label>

                <div class="api-list" id="api-endpoint-list">
                    <div class="api-cat">Authorisation</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Authorized Shops","method":"GET","auth":true,"path":"/authorization/202309/shops","desc":"Fetch shops authorized for your app.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/authorization/202309/shops</span><div class="api-hint">Returns shop id, cipher and name</div></button>

                    <div class="api-cat">Products</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Search Products","method":"POST","auth":true,"path":"/product/202309/products/search","desc":"Search products in your shop.","params":[{"k":"page_size","ph":"10"}]}'><span class="api-badge post">POST</span><span class="api-code">/product/202309/products/search</span><div class="api-hint">page_size, in the body</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Product Detail","method":"GET","auth":true,"path":"/product/202309/products","desc":"Get details of a specific product.","params":[{"k":"ids","ph":"product_id"}]}'><span class="api-badge get">GET</span><span class="api-code">/product/202309/products</span><div class="api-hint">ids, a query parameter</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Product Categories","method":"GET","auth":true,"path":"/product/202309/categories","desc":"Get product category tree.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/product/202309/categories</span><div class="api-hint">The whole category tree</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Product Attributes","method":"GET","auth":true,"path":"/product/202309/categories/rules","desc":"Get required/optional attributes for a category.","params":[{"k":"category_id","ph":"600001"}]}'><span class="api-badge get">GET</span><span class="api-code">/product/202309/categories/rules</span><div class="api-hint">category_id</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Brands","method":"GET","auth":true,"path":"/product/202309/brands","desc":"Get available brands.","params":[{"k":"page_size","ph":"20"},{"k":"category_id","ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/product/202309/brands</span><div class="api-hint">page_size, category_id</div></button>

                    <div class="api-cat">Orders</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Search Orders","method":"POST","auth":true,"path":"/order/202309/orders/search","desc":"Search orders by date range.","params":[{"k":"page_size","ph":"10"},{"k":"create_time_ge","ph":""},{"k":"create_time_lt","ph":""}]}'><span class="api-badge post">POST</span><span class="api-code">/order/202309/orders/search</span><div class="api-hint">page_size, create_time_ge and create_time_lt as unix seconds</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Order Detail","method":"GET","auth":true,"path":"/order/202507/orders","desc":"Get details of specific orders.","params":[{"k":"ids","ph":"order_id,order_id"}]}'><span class="api-badge get">GET</span><span class="api-code">/order/202507/orders</span><div class="api-hint">ids, comma separated, up to 50</div></button>

                    <div class="api-cat">Logistics</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Delivery Options","method":"GET","auth":true,"path":"/logistics/202309/delivery_options","desc":"Get available delivery/shipping options.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/logistics/202309/delivery_options</span><div class="api-hint">Shipping options</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Warehouses","method":"GET","auth":true,"path":"/logistics/202309/warehouses","desc":"Get warehouse list.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/logistics/202309/warehouses</span><div class="api-hint">Warehouse info</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Shipping Providers","method":"GET","auth":true,"path":"/logistics/202309/shipping_providers","desc":"Get available shipping providers.","params":[{"k":"delivery_option_id","ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/logistics/202309/shipping_providers</span><div class="api-hint">delivery_option_id</div></button>

                    <div class="api-cat">Finance</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Search Settlements","method":"POST","auth":true,"path":"/finance/202309/settlements/search","desc":"Search financial settlement records.","params":[{"k":"page_size","ph":"10"}]}'><span class="api-badge post">POST</span><span class="api-code">/finance/202309/settlements/search</span><div class="api-hint">page_size</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Payments","method":"POST","auth":true,"path":"/finance/202309/payments/search","desc":"Search payment records.","params":[{"k":"page_size","ph":"10"}]}'><span class="api-badge post">POST</span><span class="api-code">/finance/202309/payments/search</span><div class="api-hint">page_size</div></button>

                    <div class="api-cat">Fulfillment</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Search Packages","method":"POST","auth":true,"path":"/fulfillment/202309/packages/search","desc":"Search fulfillment packages.","params":[{"k":"page_size","ph":"10"}]}'><span class="api-badge post">POST</span><span class="api-code">/fulfillment/202309/packages/search</span><div class="api-hint">page_size</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Package Detail","method":"GET","auth":true,"path":"/fulfillment/202309/packages","desc":"Get package details.","params":[{"k":"package_id","ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/fulfillment/202309/packages</span><div class="api-hint">package_id</div></button>
                </div>
            </div>

            <div class="api-panel">
                <div class="api-split">
                    <div>
                        <span class="ch-ex__label">Selected endpoint</span>
                        <div class="api-mini" data-cs-ex-name>None selected</div>
                        <div class="api-hint" data-cs-ex-desc></div>
                    </div>
                    <div>
                        <span class="ch-ex__label">If a call comes back wrong</span>
                        <div class="api-hint">
                            <p class="note">TikTok versions its paths, so /product/202309/... is the whole path, not a prefix.</p>
                            <p class="note">Most endpoints need the shop cipher. It is added for you once Set up store on the Connection tab has run.</p>
                            <p class="note">A POST sends the parameters as a JSON body. A GET sends them as query parameters.</p>
                        </div>
                    </div>
                </div>

                @if($result && $resultTab === 'explorer')
                    @include('partials.channel-last-result', ['result' => $result, 'channel' => 'TikTok Shop'])
                @endif
                <form method="POST" action="{{ route('ext.tiktok.explorer_run') }}" data-cs-ex-form class="ch-ex__form" novalidate>
                    @csrf
                    <div class="grid grid--2">
                        <x-ui.field for="api-explorer-method" label="Method">
                            <select id="api-explorer-method" name="method" class="select" data-cs-ex-method>
                                <option value="GET" @selected(old('method', 'GET') === 'GET')>GET</option>
                                <option value="POST" @selected(old('method') === 'POST')>POST</option>
                            </select>
                        </x-ui.field>
                        <div class="field">
                            <span class="label">Send with the request <button type="button" class="help" data-tip="Needed for every shop-level endpoint: products, orders, logistics, finance and fulfillment." aria-label="About the access token: Needed for every shop-level endpoint: products, orders, logistics, finance and fulfillment.">?</button></span>
                            <x-ui.checkbox name="auth_required" label="Access token" :checked="(bool) old('auth_required')" data-cs-ex-auth />
                        </div>
                    </div>
                    <x-ui.input name="api_path" id="api-explorer-path" label="API path" mono data-cs-ex-path :value="old('api_path', '/authorization/202309/shops')" placeholder="/authorization/202309/shops" help="A leading slash is added for you." />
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
                                <tbody data-cs-ex-kv></tbody>
                            </table>
                        </div>
                        <div class="api-row-actions">
                            <x-ui.button size="row" icon="plus" data-cs-ex-add>Add parameter</x-ui.button>
                            <x-ui.button size="row" data-cs-ex-sync>Read from JSON</x-ui.button>
                        </div>
                    </div>
                    <x-ui.field for="api-explorer-params" label="Parameters as JSON" help="Edit here or in the table above, whichever is easier.">
                        <textarea id="api-explorer-params" name="params_json_pretty" rows="8" class="input textarea mono" data-cs-ex-params placeholder='{"page_size": 10}'>{{ old('params_json_pretty', '{}') }}</textarea>
                    </x-ui.field>
                    <input type="hidden" name="params_json" data-cs-ex-hidden value="{{ old('params_json', '{}') }}">
                    <div class="form-acts ch-ex__acts">
                        <span class="note">The response lands on the API log tab.</span>
                        <x-ui.button type="submit" variant="primary">Run request</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
        </div>
    </x-ui.settings-sheet>

    <x-ui.settings-sheet title="Preset runs" id="tt-packs"
        line="Each one runs a small set of related endpoints in order and records every call in the API log. Useful for checking a new connection end to end.">
        <div class="set-sheet__row api-row-actions">
            @foreach($packs as $pack => $label)
                <form method="POST" action="{{ route('ext.tiktok.packs_run') }}">
                    @csrf
                    <input type="hidden" name="pack" value="{{ $pack }}">
                    <x-ui.button type="submit" size="row">{{ $label }}</x-ui.button>
                </form>
            @endforeach
        </div>
    </x-ui.settings-sheet>
</div>
@endif

<div id="tt-tab-logs" class="ch-set__panel" @if($csSection !== 'logs') hidden @endif>
    @include('partials.channel-api-log', [
        'logChannel' => 'TikTok',
        'canManage' => $canManageTiktok,
        'logMode' => $setting->api_log_mode ?? 'all',
        'modeUrl' => route('ext.tiktok.api_log_mode'),
        'logs' => $logs,
        'clearUrl' => route('ext.tiktok.clear_api_logs'),
        'map' => [
            'path' => 'api_path', 'status' => 'response_status',
            'okFn' => fn ($r) => (bool) $r->ok,
            'ms' => null, 'pack' => 'pack', 'signed' => 'auth_required',
            'request' => 'request_params', 'response' => 'response_body',
            'requestLabel' => 'Request parameters',
        ],
    ])

    @if($canManageTiktok)
        <x-ui.settings-sheet title="Free up space" id="tt-purge"
            line="Every synced TikTok order and order line keeps the full API response it came from. Clearing those payloads on older rows frees database space and changes nothing about the orders themselves.">
            <form method="POST" action="{{ route('ext.tiktok.purge_raw') }}" class="set-sheet__row ch-inline-form" novalidate>
                @csrf
                <x-ui.input name="days" id="tt-purge-days" label="Clear payloads older than" type="number" value="30" min="1" max="3650" required mono num suffix="days" help="Anything from 1 to 3650 days." />
                <x-ui.button type="submit" variant="danger" size="row"
                    data-confirm="Clear the stored API payloads on TikTok rows older than the number of days given?"
                    data-confirm-text="The orders stay, only the raw payloads go, and this cannot be undone."
                    data-confirm-label="Clear stored payloads">Clear stored payloads</x-ui.button>
            </form>
        </x-ui.settings-sheet>
    @endif
</div>

@if($canManageTiktok)
<div id="tt-tab-automations" class="ch-set__panel" @if($csSection !== 'automations') hidden @endif>
    @include('partials._automations_tab', ['extension' => 'tiktok', 'storeId' => null])
</div>
@endif

</div>
</x-channel.settings>
