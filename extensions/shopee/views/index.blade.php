@php
    $canManageShopee = auth()->user()?->hasPermission('manage_shopee/settings') ?? false;

    $currentMode = $setting->mode ?? 'sandbox';
    $isSandbox = $currentMode === 'sandbox';

    $__hasToken = !empty($setting->access_token ?? '');
    $__tokenExpired = $__hasToken && ($setting->expires_at ?? null) && \Carbon\Carbon::parse($setting->expires_at)->lt(now());

    $__hasSandboxCredentials = ($setting->sandbox_partner_id ?? '') !== '' && ($setting->sandbox_partner_key ?? '') !== '';
    $__hasSandboxToken = !empty($setting->sandbox_access_token ?? '');
    $__sandboxTokenExpired = $__hasSandboxToken && ($setting->sandbox_expires_at ?? null) && \Carbon\Carbon::parse($setting->sandbox_expires_at)->lt(now());

    $regions = [
        'sg' => 'Singapore', 'my' => 'Malaysia', 'th' => 'Thailand', 'vn' => 'Vietnam',
        'id' => 'Indonesia', 'ph' => 'Philippines', 'tw' => 'Taiwan', 'br' => 'Brazil',
        'mx' => 'Mexico', 'co' => 'Colombia', 'cl' => 'Chile', 'pl' => 'Poland',
    ];
    $regionOptions = collect($regions)->mapWithKeys(fn ($name, $code) => [$code => $name . ' (' . strtoupper($code) . ')'])->all();

    $csKnown = ['connection', 'status', 'logs', 'newlistings'];
    if ($canManageShopee) { $csKnown[] = 'explorer'; $csKnown[] = 'automations'; }
    $csSection = in_array(request('tab'), $csKnown, true) ? request('tab') : 'connection';
    $resultTab = in_array(session('settings_tab'), $csKnown, true) ? session('settings_tab') : 'connection';

    $csCategories = \Extensions\Shopee\Models\ShopeeCategory::query()->count();
    $csCouriers = \Extensions\Shopee\Models\ShopeeLogistic::query()->count();
    $csSetUp = $csCategories > 0 && $csCouriers > 0;
    $csSetupState = $csSetUp || $csCategories > 0 || $csCouriers > 0
        ? number_format($csCategories) . ' ' . \Illuminate\Support\Str::plural('category', $csCategories) . ' and ' . number_format($csCouriers) . ' ' . \Illuminate\Support\Str::plural('courier', $csCouriers) . ' on file'
        : 'Nothing fetched yet';

    $csSaveForm = match (true) {
        ! $canManageShopee => null,
        $csSection === 'connection' => $isSandbox ? 'sp-save-sandbox' : 'sp-save-live',
        $csSection === 'newlistings' => 'nl-form-shopee',
        default => null,
    };
    $csSaveLabel = $csSection === 'connection' ? 'Save connection' : 'Save';
    $csLine = (($setting->store_name ?? '') !== '' ? $setting->store_name : 'This store') . ' on Shopee, ' . ($isSandbox ? 'sandbox' : 'production') . '.';
    $csOffer = $isSandbox ? 'Sandbox' : 'Production';
@endphp
<x-channel.settings :section="$csSection" :line="$csLine">
    <x-slot:actions>
        @if($setting->enabled ?? true)
            <x-ui.badge state="good">Active</x-ui.badge>
        @else
            <x-ui.badge state="neutral">Paused</x-ui.badge>
        @endif
        @if($canManageShopee)
            <x-ui.row-menu label="More for this store" id="sp-store-more">
                <x-ui.menu-item icon="trash" danger data-delete-open data-open="channel-delete">Delete this store</x-ui.menu-item>
            </x-ui.row-menu>
        @endif
        @if($csSaveForm)
            <x-ui.save-actions :form="$csSaveForm" :save-label="$csSaveLabel" />
        @endif
    </x-slot:actions>
    <x-slot:banners>
        @unless($canManageShopee)
            <x-ui.banner state="info"><strong>You can look, not change.</strong> Settings, status mapping and the API record are readable with the Shopee view permission. Editing credentials, running syncs and clearing logs need the manage tier.</x-ui.banner>
        @endunless
        @if($result && $resultTab !== 'explorer')
            @include('partials.channel-last-result', ['result' => $result, 'channel' => 'Shopee', 'mode' => 'note'])
        @endif
    </x-slot:banners>

<div class="ch-set__body" data-channel-settings data-tab-prefix="sp-tab-" data-tab-storage-key="sp-active-tab" data-default-tab="">

@if($canManageShopee)
    @include('partials.channel-setup', [
        'channelLabel' => 'Shopee',
        'storeName' => $setting->store_name ?? '',
        'run' => (bool) session('settings_setup'),
        'steps' => [
            ['label' => 'Categories', 'url' => route('ext.shopee.setup_step', ['step' => 'categories'])],
            ['label' => 'Couriers', 'url' => route('ext.shopee.setup_step', ['step' => 'couriers'])],
        ],
    ])
    @include('partials.channel-delete-store', [
        'action' => route('ext.shopee.stores.destroy'),
        'storeName' => $setting->store_name ?? '',
        'channelLabel' => 'Shopee',
    ])
@endif

<div id="sp-tab-connection" class="ch-set__panel" @if($csSection !== 'connection') hidden @endif>
    @if($canManageShopee)
        <form method="POST" action="{{ route('ext.shopee.toggle_mode') }}" data-ch-env-form hidden>
            @csrf
            <input type="hidden" name="mode" value="{{ $currentMode }}" data-ch-env-input>
        </form>
    @endif

    @foreach(['live', 'sandbox'] as $env)
        @php
            $sb = $env === 'sandbox';
            $p = $sb ? 'sp-sb-' : 'sp-';
            $hasTok = $sb ? $__hasSandboxToken : $__hasToken;
            $expired = $sb ? $__sandboxTokenExpired : $__tokenExpired;
            $expiresAt = $sb ? ($setting->sandbox_expires_at ?? null) : ($setting->expires_at ?? null);
        @endphp
        <div class="ch-env" data-ch-env-panel="{{ $env }}" @if($isSandbox !== $sb) hidden @endif>
            <x-ui.settings-sheet title="Keys and token" :id="'sp-keys-'.$env">
                <x-slot:tools>
                    @if($canManageShopee)
                        <div class="seg" role="tablist" aria-label="Shopee environment">
                            <button type="button" class="seg__opt" role="tab" aria-selected="{{ $isSandbox ? 'true' : 'false' }}" @if($isSandbox) aria-current="true" @endif
                                    data-ch-env-option="sandbox">Sandbox</button>
                            <button type="button" class="seg__opt" role="tab" aria-selected="{{ $isSandbox ? 'false' : 'true' }}" @unless($isSandbox) aria-current="true" @endunless
                                    data-ch-env-option="live">Production</button>
                        </div>
                    @else
                        <x-ui.badge state="neutral">{{ $csOffer }}</x-ui.badge>
                    @endif
                </x-slot:tools>
                <div class="set-sheet__pad">
                    <x-channel.key-source keys="Partner ID and Partner Key" portal="https://open.shopee.com" portal-name="Shopee Open Platform" />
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
                            @unless($sb)<span class="ink-3">Refresh it under Do it by hand to renew it without authorising again.</span>@endunless
                        @else
                            <x-ui.badge state="warn">No token</x-ui.badge>
                            <span class="ink-3">Save the keys, then authorise.</span>
                        @endif
                        <span class="ink-3">{{ $csSetupState }}</span>
                    </span>
                    @if($canManageShopee)
                        <span class="ch-tokenrow__acts">
                            <x-ui.button size="row" data-setup-open data-open="channel-setup">Set up store</x-ui.button>
                            <x-ui.button size="row" :href="route('ext.shopee.authorize', ['store' => $setting->id ?? null])" target="_blank" rel="noopener">Authorize shop</x-ui.button>
                        </span>
                    @endif
                </div>
            </x-ui.settings-sheet>

            <form method="POST" action="{{ route('ext.shopee.save') }}" id="sp-save-{{ $env }}" novalidate
                  @if($canManageShopee && $isSandbox === $sb) data-save-mode="page" @endif>
                @csrf
                <input type="hidden" name="env" value="{{ $env }}">
                <x-ui.settings-sheet title="This store" :id="'sp-store-'.$env">
                    <x-ui.input name="store_name" :id="$p.'store-name'" label="Store name" :required="true" autocomplete="off" :disabled="!$canManageShopee"
                        :value="$setting->store_name ?? ''"
                        help="How this store is named across VentaSync: the sidebar, the fulfillment tabs, the channels board." />
                    <x-ui.field :for="$p.'enabled'" label="Active" help="An active store syncs on the crons and shows its tabs. Switch off to pause the store without losing anything." class="ch-switch-field">
                        <x-ui.switch name="enabled" :id="$p.'enabled'" label="Active" hide-label :checked="(bool) ($setting->enabled ?? true)" :disabled="!$canManageShopee" />
                    </x-ui.field>
                    <x-ui.select :name="$sb ? 'sandbox_region' : 'region'" :id="$p.'region'" label="Region" placeholder="Not set" :options="$regionOptions"
                        :value="strtolower((string) ($sb ? ($setting->sandbox_region ?? '') : ($setting->region ?? '')))" :disabled="!$canManageShopee"
                        :help="$sb ? 'Which Shopee country site this sandbox shop trades on.' : 'Which Shopee country site this shop trades on.'" />
                    <x-ui.field :for="$p.'apply-pushes'" label="Apply order pushes" help="One switch for this store in either mode. On: a new order, a status change, a tracking number or a return reaches VentaSync the moment Shopee sends its push, by the same path as the order sync, stock included. Off: pushes are only recorded and the order sync brings every change in." class="ch-switch-field">
                        <x-ui.switch name="apply_order_pushes" :id="$p.'apply-pushes'" label="Apply order pushes" hide-label :checked="(bool) ($setting->apply_order_pushes ?? false)" :disabled="!$canManageShopee" />
                    </x-ui.field>
                </x-ui.settings-sheet>

                <x-ui.settings-sheet :title="$sb ? 'Sandbox keys' : 'Keys'" :id="'sp-creds-'.$env">
                    @if($sb)
                        <x-ui.input name="sandbox_partner_id" id="sp-sb-partner-id" label="Sandbox Partner ID" autocomplete="off" mono :disabled="!$canManageShopee"
                            :value="$setting->sandbox_partner_id ?? ''" />
                        <x-channel.credential name="sandbox_partner_key" id="sp-sb-partner-key" label="Sandbox Partner Key" channel="shopee"
                            hint="Stored encrypted. Read-only until you choose to edit it."
                            :length="\App\Support\Credentials::length($setting->sandbox_partner_key ?? null)" :can-reveal="$canManageShopee" :disabled="!$canManageShopee" />
                        <x-ui.input name="sandbox_shop_id" id="sp-sb-shop-id" label="Sandbox Shop ID" autocomplete="off" mono :disabled="!$canManageShopee"
                            :value="$setting->sandbox_shop_id ?? ''" help="The sandbox shop this connects to. Not a secret, so it is shown in full." />
                        <x-channel.credential name="sandbox_access_token" id="sp-sb-access-token" label="Sandbox Access Token" channel="shopee"
                            hint="Stored encrypted."
                            :length="\App\Support\Credentials::length($setting->sandbox_access_token ?? null)" :can-reveal="$canManageShopee" :disabled="!$canManageShopee" />
                        <x-channel.credential name="sandbox_push_partner_key" id="sp-sb-push-partner-key" label="Sandbox Push Partner Key" channel="shopee"
                            :length="\App\Support\Credentials::length($setting->sandbox_push_partner_key ?? null)" :can-reveal="$canManageShopee" :disabled="!$canManageShopee" />
                    @else
                        <x-ui.input name="partner_id" id="sp-partner-id" label="Partner ID" autocomplete="off" mono :disabled="!$canManageShopee"
                            :value="$setting->partner_id ?? ''" help="The numeric app identifier from your Shopee Open Platform app. Not a secret, so it is shown in full." />
                        <x-channel.credential name="partner_key" id="sp-partner-key" label="Partner Key" channel="shopee"
                            hint="Stored encrypted. Read-only until you choose to edit it."
                            :length="\App\Support\Credentials::length($setting->partner_key ?? null)" :can-reveal="$canManageShopee" :disabled="!$canManageShopee" />
                        <x-ui.input name="shop_id" id="sp-shop-id" label="Shop ID" autocomplete="off" mono :disabled="!$canManageShopee"
                            :value="$setting->shop_id ?? ''" />
                        <x-channel.credential name="access_token" id="sp-access-token" label="Access Token" channel="shopee"
                            hint="Stored encrypted. Normally filled in for you by the authorisation steps beside this."
                            :length="\App\Support\Credentials::length($setting->access_token ?? null)" :can-reveal="$canManageShopee" :disabled="!$canManageShopee" />
                        <x-channel.credential name="push_partner_key" id="sp-push-partner-key" label="Push Partner Key" channel="shopee"
                            :length="\App\Support\Credentials::length($setting->push_partner_key ?? null)" :can-reveal="$canManageShopee" :disabled="!$canManageShopee" />
                    @endif
                    <x-channel.readout :id="$p.'redirect'" label="Redirect URL Domain" :value="$redirectDomain" data-select-on-click
                        :help="'Enter this as the app\'s '.($sb ? 'Test' : 'Live').' Redirect URL Domain on Shopee Open Platform. It comes from APP_URL in the environment file.'" />
                    <x-channel.readout :id="$p.'webhook'" label="Webhook URL" :value="$webhookUrl" data-select-on-click />
                </x-ui.settings-sheet>
            </form>

            <details class="ch-hand">
                <summary>Do it by hand</summary>
                @if($canManageShopee)
                    <x-ui.settings-sheet title="Exchange an auth code by hand" :id="'sp-exchange-'.$env"
                        :line="$sb ? null : 'Only needed when the automatic exchange did not run, for example if you copied the redirect URL out of the address bar.'">
                        <form method="POST" action="{{ route('ext.shopee.token_get') }}" class="set-sheet__row ch-inline-form" novalidate>
                            @csrf
                            <x-ui.input name="code" :id="$p.'code'" label="Auth code" :placeholder="$sb ? 'Paste the sandbox code here' : 'Paste the code= value here'" />
                            <x-ui.button type="submit" size="row">Exchange</x-ui.button>
                        </form>
                    </x-ui.settings-sheet>
                    <x-ui.settings-sheet title="Refresh an expired token" :id="'sp-refresh-'.$env"
                        :line="$sb ? null : 'Shopee access tokens last about four hours. The scheduled job renews them every two hours, so this is here for when that job has not run.'">
                        <form method="POST" action="{{ route('ext.shopee.token_refresh') }}" class="set-sheet__row">
                            @csrf
                            <x-ui.button type="submit" size="row">{{ $sb ? 'Refresh sandbox token' : 'Refresh access token' }}</x-ui.button>
                        </form>
                    </x-ui.settings-sheet>
                @else
                    <p class="note">Authorising and refreshing tokens need the Shopee manage permission.</p>
                @endif
            </details>
        </div>
    @endforeach
</div>

<div id="sp-tab-newlistings" class="ch-set__panel" @if($csSection !== 'newlistings') hidden @endif>
    @include('channels.settings.new-listings', ['channel' => 'shopee'])
</div>

<div id="sp-tab-status" class="ch-set__panel" @if($csSection !== 'status') hidden @endif>
    @foreach([
        ['order', 'Order status mapping', 'When a Shopee order is synced, its Shopee status becomes the sales order status chosen here.', route('ext.shopee.order_status_map'), 'Shopee status', collect($shopeeStatuses)->mapWithKeys(fn ($k) => [$k => $k])->all(), $orderStatusMap, 'Save order mapping'],
        ['return', 'Return status mapping', 'When a Shopee return is synced, its status becomes the sales order status chosen here. Leave a row unmapped to make it change nothing.', route('ext.shopee.return_status_map'), 'Shopee return status', $shopeeReturnStatuses, $returnStatusMap, 'Save return mapping'],
    ] as [$mapKind, $mapTitle, $mapLine, $mapAction, $mapHead, $mapRows, $mapCurrent, $mapSave])
        <form method="POST" action="{{ $mapAction }}" novalidate @if($canManageShopee) data-save-mode="beside" @endif>
            @csrf
            <x-ui.settings-sheet :title="$mapTitle" :line="$mapLine" :id="'sp-map-'.$mapKind">
                <div class="tscroll">
                    <table class="table table--phone-cards">
                        <caption class="sr-only">{{ $mapTitle }}</caption>
                        <thead><tr><th>{{ $mapHead }}</th><th>Sales order status</th></tr></thead>
                        <tbody>
                            @foreach($mapRows as $key => $label)
                                <tr>
                                    <td data-label="{{ $mapHead }}"><span class="mono ch-code">{{ $key }}</span></td>
                                    <td data-label="Sales order status">
                                        <select name="map[{{ $key }}]" class="select select--row ch-map-select" aria-label="Sales order status for {{ $key }}" @disabled(!$canManageShopee)>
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
            @if($canManageShopee)
                <div class="form-acts">
                    <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                    <x-ui.button type="submit" variant="primary">{{ $mapSave }}</x-ui.button>
                </div>
            @endif
        </form>
    @endforeach
</div>

@if($canManageShopee)
<div id="sp-tab-explorer" class="ch-set__panel" @if($csSection !== 'explorer') hidden @endif>
    @if($result && $resultTab === 'explorer')
        @include('partials.channel-last-result', ['result' => $result, 'channel' => 'Shopee'])
    @endif
    <x-ui.settings-sheet title="API explorer" id="sp-explorer"
        line="Calls the Shopee API directly with this shop's credentials. Signing and timestamps are generated for you. Anything you run here is recorded in the API log.">
        <div class="set-sheet__pad">
        <div class="api-explorer" data-ch-explorer>
            <div class="api-panel">
                <label class="lsearch api-search">
                    <span class="sr-only">Search endpoints</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" id="api-endpoint-search" data-ch-ex-search placeholder="Search endpoints">
                </label>

                <div class="api-list" id="api-endpoint-list">
                    <div class="api-cat">Shop</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Shop Info","method":"GET","auth":true,"shop":true,"path":"/api/v2/shop/get_shop_info","desc":"Fetch shop info.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/shop/get_shop_info</span><div class="api-hint">Shop info</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Profile","method":"GET","auth":true,"shop":true,"path":"/api/v2/shop/get_profile","desc":"Fetch shop profile.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/shop/get_profile</span><div class="api-hint">Shop profile</div></button>

                    <div class="api-cat">Product</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Item List","method":"GET","auth":true,"shop":true,"path":"/api/v2/product/get_item_list","desc":"List products. Requires update_time_from and update_time_to (Unix timestamps).","params":[{"k":"offset","req":false,"ph":"0"},{"k":"page_size","req":false,"ph":"50"},{"k":"update_time_from","req":true,"ph":""},{"k":"update_time_to","req":true,"ph":""},{"k":"item_status","req":false,"ph":"NORMAL"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/product/get_item_list</span><div class="api-hint">offset, page_size, update_time_from/to, item_status</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Item Base Info","method":"GET","auth":true,"shop":true,"path":"/api/v2/product/get_item_base_info","desc":"Get base info for item(s).","params":[{"k":"item_id_list","req":true,"ph":"123,456"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/product/get_item_base_info</span><div class="api-hint">item_id_list (comma-separated)</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Model List","method":"GET","auth":true,"shop":true,"path":"/api/v2/product/get_model_list","desc":"Get model/variant list for an item.","params":[{"k":"item_id","req":true,"ph":"123"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/product/get_model_list</span><div class="api-hint">item_id</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Category","method":"GET","auth":true,"shop":true,"path":"/api/v2/product/get_category","desc":"Fetch category tree.","params":[{"k":"language","req":false,"ph":"en"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/product/get_category</span><div class="api-hint">language</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Attributes","method":"GET","auth":true,"shop":true,"path":"/api/v2/product/get_attribute_tree","desc":"Get attributes for a category.","params":[{"k":"category_id","req":true,"ph":"100001"},{"k":"language","req":false,"ph":"en"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/product/get_attribute_tree</span><div class="api-hint">category_id</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Brand List","method":"GET","auth":true,"shop":true,"path":"/api/v2/product/get_brand_list","desc":"Get brands for a category.","params":[{"k":"category_id","req":true,"ph":"100001"},{"k":"offset","req":false,"ph":"0"},{"k":"page_size","req":false,"ph":"100"},{"k":"status","req":false,"ph":"1"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/product/get_brand_list</span><div class="api-hint">category_id, offset, page_size</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Update Stock","method":"POST","auth":true,"shop":true,"path":"/api/v2/product/update_stock","desc":"Update stock for an item.","params":[{"k":"item_id","req":true,"ph":"123"},{"k":"stock_list","req":true,"ph":"[{\"model_id\":0,\"normal_stock\":10}]"}]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/product/update_stock</span><div class="api-hint">item_id, stock_list</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Update Price","method":"POST","auth":true,"shop":true,"path":"/api/v2/product/update_price","desc":"Update price for an item.","params":[{"k":"item_id","req":true,"ph":"123"},{"k":"price_list","req":true,"ph":"[{\"model_id\":0,\"original_price\":100}]"}]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/product/update_price</span><div class="api-hint">item_id, price_list</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Category Recommend","method":"GET","auth":true,"shop":true,"path":"/api/v2/product/category_recommend","desc":"Get recommended categories for an item name.","params":[{"k":"item_name","req":true,"ph":"Guitar Pedal"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/product/category_recommend</span><div class="api-hint">item_name</div></button>

                    <div class="api-cat">Order</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Order List","method":"GET","auth":true,"shop":true,"path":"/api/v2/order/get_order_list","desc":"List orders.","params":[{"k":"order_status","req":false,"ph":"READY_TO_SHIP"},{"k":"time_range_field","req":true,"ph":"create_time"},{"k":"time_from","req":true,"ph":""},{"k":"time_to","req":true,"ph":""},{"k":"page_size","req":false,"ph":"20"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/order/get_order_list</span><div class="api-hint">order_status, time range</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Order Detail","method":"GET","auth":true,"shop":true,"path":"/api/v2/order/get_order_detail","desc":"Get order details.","params":[{"k":"order_sn_list","req":true,"ph":"2502011234ABCD"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/order/get_order_detail</span><div class="api-hint">order_sn_list</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Cancel Order","method":"POST","auth":true,"shop":true,"path":"/api/v2/order/cancel_order","desc":"Cancel an order.","params":[{"k":"order_sn","req":true,"ph":""},{"k":"cancel_reason","req":true,"ph":"OUT_OF_STOCK"},{"k":"item_list","req":false,"ph":""}]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/order/cancel_order</span><div class="api-hint">order_sn, cancel_reason</div></button>

                    <div class="api-cat">Logistics</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Channel List","method":"GET","auth":true,"shop":true,"path":"/api/v2/logistics/get_channel_list","desc":"Fetch available logistics channels.","params":[]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/logistics/get_channel_list</span><div class="api-hint">Logistics channels</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Shipping Parameter","method":"GET","auth":true,"shop":true,"path":"/api/v2/logistics/get_shipping_parameter","desc":"Get shipping parameter for an order.","params":[{"k":"order_sn","req":true,"ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/logistics/get_shipping_parameter</span><div class="api-hint">order_sn</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Ship Order","method":"POST","auth":true,"shop":true,"path":"/api/v2/logistics/ship_order","desc":"Ship an order. Use pickup with address_id from get_shipping_parameter, or dropoff with empty object.","params":[{"k":"order_sn","req":true,"ph":""},{"k":"pickup","req":false,"ph":"{\"address_id\":0}"}]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/logistics/ship_order</span><div class="api-hint">order_sn, pickup/dropoff</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Tracking Number","method":"GET","auth":true,"shop":true,"path":"/api/v2/logistics/get_tracking_number","desc":"Get tracking number.","params":[{"k":"order_sn","req":true,"ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/logistics/get_tracking_number</span><div class="api-hint">order_sn</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Tracking Info","method":"GET","auth":true,"shop":true,"path":"/api/v2/logistics/get_tracking_info","desc":"Get tracking info for an order.","params":[{"k":"order_sn","req":true,"ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/logistics/get_tracking_info</span><div class="api-hint">order_sn</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Shipping Doc Parameter","method":"POST","auth":true,"shop":true,"path":"/api/v2/logistics/get_shipping_document_parameter","desc":"Get shipping document parameter (doc type, package number).","params":[{"k":"order_list","req":true,"ph":"[{\"order_sn\":\"\"}]"}]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/logistics/get_shipping_document_parameter</span><div class="api-hint">order_list</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Create Shipping Document","method":"POST","auth":true,"shop":true,"path":"/api/v2/logistics/create_shipping_document","desc":"Create shipping document.","params":[{"k":"order_list","req":true,"ph":"[{\"order_sn\":\"\",\"shipping_document_type\":\"THERMAL_AIR_WAYBILL\",\"tracking_number\":\"\"}]"}]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/logistics/create_shipping_document</span><div class="api-hint">order_list</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Shipping Doc Result","method":"POST","auth":true,"shop":true,"path":"/api/v2/logistics/get_shipping_document_result","desc":"Poll document creation status. Status: READY, FAILED, or PROCESSING.","params":[{"k":"order_list","req":true,"ph":"[{\"order_sn\":\"\"}]"}]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/logistics/get_shipping_document_result</span><div class="api-hint">order_list, check READY or FAILED</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Download Shipping Document","method":"POST","auth":true,"shop":true,"path":"/api/v2/logistics/download_shipping_document","desc":"Download shipping document as PDF. Response is binary and shows as raw data in the explorer.","params":[{"k":"order_list","req":true,"ph":"[{\"order_sn\":\"\"}]"},{"k":"shipping_document_type","req":false,"ph":"THERMAL_AIR_WAYBILL"}]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/logistics/download_shipping_document</span><div class="api-hint">order_list, returns a binary PDF</div></button>

                    <div class="api-cat">Media</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Upload Image","method":"POST","auth":true,"shop":true,"path":"/api/v2/media_space/upload_image","desc":"Upload an image.","params":[]}'><span class="api-badge post">POST</span><span class="api-code">/api/v2/media_space/upload_image</span><div class="api-hint">Multipart upload</div></button>

                    <div class="api-cat">Reviews</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Item Comments","method":"GET","auth":true,"shop":true,"path":"/api/v2/product/get_comment","desc":"Get reviews/comments for a specific item. Uses cursor-based pagination via comment_id.","params":[{"k":"item_id","req":true,"ph":"10076385934"},{"k":"comment_id","req":false,"ph":"0"},{"k":"page_size","req":false,"ph":"50"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/product/get_comment</span><div class="api-hint">item_id, comment_id, page_size</div></button>

                    <div class="api-cat">Returns</div>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Return List","method":"GET","auth":true,"shop":true,"path":"/api/v2/returns/get_return_list","desc":"List returns.","params":[{"k":"page_no","req":false,"ph":"1"},{"k":"page_size","req":false,"ph":"20"}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/returns/get_return_list</span><div class="api-hint">page_no, page_size</div></button>
                    <button type="button" class="api-endpoint" data-ep='{"name":"Get Return Detail","method":"GET","auth":true,"shop":true,"path":"/api/v2/returns/get_return_detail","desc":"Get return details.","params":[{"k":"return_sn","req":true,"ph":""}]}'><span class="api-badge get">GET</span><span class="api-code">/api/v2/returns/get_return_detail</span><div class="api-hint">return_sn</div></button>
                </div>
            </div>

            <div class="api-panel">
                <div class="api-split">
                    <div>
                        <span class="ch-ex__label">Selected endpoint</span>
                        <div class="api-mini" data-ch-ex-name>None selected</div>
                        <div class="api-hint" data-ch-ex-desc></div>
                    </div>
                    <div>
                        <span class="ch-ex__label">Run a preset</span>
                        <div class="api-row-actions">
                            @foreach(['shop_info' => 'Shop info', 'catalog' => 'Catalog', 'orders' => 'Orders', 'logistics' => 'Logistics', 'full' => 'Everything'] as $pack => $packLabel)
                                <form method="POST" action="{{ route('ext.shopee.packs_run') }}">
                                    @csrf
                                    <input type="hidden" name="pack" value="{{ $pack }}">
                                    <x-ui.button type="submit" size="row">{{ $packLabel }}</x-ui.button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('ext.shopee.explorer_run') }}" data-ch-ex-form class="ch-ex__form" novalidate>
                    @csrf
                    <div class="grid grid--2">
                        <x-ui.field for="api-explorer-method" label="Method">
                            <select id="api-explorer-method" name="method" class="select" data-ch-ex-method>
                                <option value="GET">GET</option>
                                <option value="POST">POST</option>
                            </select>
                        </x-ui.field>
                        <div class="field">
                            <span class="label">Send with the request</span>
                            <x-ui.checkbox name="use_access_token" label="Access token" checked data-ch-ex-auth />
                            <x-ui.checkbox name="use_shop_id" label="Shop ID" checked data-ch-ex-shop />
                        </div>
                    </div>
                    <x-ui.input name="api_path" id="api-explorer-path" label="API path" mono data-ch-ex-path value="/api/v2/shop/get_shop_info" placeholder="/api/v2/shop/get_shop_info" />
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
                                <tbody data-ch-ex-kv></tbody>
                            </table>
                        </div>
                        <div class="api-row-actions">
                            <x-ui.button size="row" icon="plus" data-ch-ex-add>Add parameter</x-ui.button>
                            <x-ui.button size="row" data-ch-ex-sync>Read from JSON</x-ui.button>
                            <x-ui.button size="row" data-ch-ex-sample>Fill sample values</x-ui.button>
                        </div>
                    </div>
                    <x-ui.field for="api-explorer-params" label="Parameters as JSON">
                        <textarea id="api-explorer-params" name="params_json" rows="6" class="input textarea mono" data-ch-ex-params placeholder='{"page_size":10}'>{}</textarea>
                    </x-ui.field>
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

<div id="sp-tab-logs" class="ch-set__panel" @if($csSection !== 'logs') hidden @endif>
    @include('partials.channel-api-log', [
        'logChannel' => 'Shopee',
        'canManage' => $canManageShopee,
        'logMode' => $setting->api_log_mode ?? 'all',
        'modeUrl' => route('ext.shopee.api_log_mode'),
        'logs' => $logs,
        'clearUrl' => route('ext.shopee.clear_api_logs'),
        'map' => [
            'path' => 'api_path', 'status' => 'response_status',
            'okFn' => fn ($r) => (bool) $r->ok,
            'ms' => null, 'pack' => 'pack', 'signed' => 'auth_required',
            'request' => 'request_params', 'response' => 'response_body',
            'requestLabel' => 'Request parameters',
        ],
    ])

    @if($canManageShopee)
        <x-ui.settings-sheet title="Free up space" id="sp-purge"
            line="Every synced Shopee order and return keeps the full API response it came from. Clearing those payloads on older rows frees database space and changes nothing about the orders themselves.">
            <form method="POST" action="{{ route('ext.shopee.purge_raw') }}" class="set-sheet__row ch-inline-form" novalidate>
                @csrf
                <x-ui.input name="days" id="sp-purge-days" label="Clear payloads older than" type="number" value="30" min="1" max="3650" required mono num suffix="days" help="Anything from 1 to 3650 days." />
                <x-ui.button type="submit" variant="danger" size="row"
                    data-confirm="Clear the stored API payloads on Shopee rows older than the number of days given?"
                    data-confirm-text="The orders and returns stay, only the raw payloads go, and this cannot be undone."
                    data-confirm-label="Clear stored payloads">Clear stored payloads</x-ui.button>
            </form>
        </x-ui.settings-sheet>
    @endif
</div>

@if($canManageShopee)
<div id="sp-tab-automations" class="ch-set__panel" @if($csSection !== 'automations') hidden @endif>
    @include('partials._automations_tab', ['extension' => 'shopee', 'storeId' => null])
</div>
@endif

</div>
</x-channel.settings>
