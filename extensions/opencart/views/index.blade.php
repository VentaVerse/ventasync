@php
    $canManageOpencart = auth()->user()?->hasPermission('manage_opencart/settings') ?? false;

    $store = $stores->first();

    $storeName = $store->store_name ?: 'Unnamed store';
    $storeHost = parse_url((string) $store->base_url, PHP_URL_HOST) ?: $store->base_url;

    $statusMap = $orderStatusMaps->get($store->id, collect());
    $storeSyncLogs = $recentLogs->where('store_id', $store->id);

    $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $salesOrderStatusOptions = $salesOrderStatuses->map(fn ($s) => ['id' => (int) $s->order_status_id, 'name' => (string) $s->name])->values();

    $csKnown = ['connection', 'orders', 'status', 'automations', 'sync', 'newlistings'];
    $csSection = in_array(request('tab'), $csKnown, true) ? request('tab') : ('connection');

    $csSaveForm = match (true) {
        ! $canManageOpencart => null,
        $csSection === 'connection' => 'oc-save',
        $csSection === 'newlistings' => 'nl-form-opencart',
        default => null,
    };
    $csSaveLabel = $csSection === 'connection' ? 'Save connection' : 'Save';
@endphp
<x-channel.settings :section="$csSection" :line="$storeName . ' at ' . $storeHost">
    <x-slot:actions>
        @if($store->enabled)
            <x-ui.badge state="good">Syncing</x-ui.badge>
        @else
            <x-ui.badge state="neutral">Paused</x-ui.badge>
        @endif
        @if($canManageOpencart)
            <x-ui.row-menu label="More for this store" id="oc-store-more">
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
        @unless($canManageOpencart)
            <x-ui.banner state="info"><strong>You can look, not change.</strong> The connection, sync window, status mapping and the run log are readable with the OpenCart view permission. Editing the connection, running syncs and pushing products need the manage tier. The API key is not shown.</x-ui.banner>
        @endunless
    </x-slot:banners>

<div class="ch-set__body"
     data-channel-settings
     data-store-settings
     data-store-id="{{ $store->id }}"
     data-tab-prefix="oc-tab-"
     data-tab-storage-key="oc-active-tab"
     data-test-url="{{ $canManageOpencart ? route('ext.opencart.test') : '' }}"
     data-fetch-statuses-url="{{ $canManageOpencart ? route('ext.opencart.fetch_oc_statuses') : '' }}"
     data-save-map-url="{{ $canManageOpencart ? route('ext.opencart.save_status_map') : '' }}"
     data-map-id-field="opencart_status_id"
     data-map-name-field="opencart_status_name"
     data-map-server-id="order_status_id"
     data-map-server-key="sales_order_status_id"
     data-map-name-match
     data-sync-url="{{ $canManageOpencart ? route('ext.opencart.sync') : '' }}"
     data-push-qty-url="{{ $canManageOpencart ? route('ext.opencart.push_qty') : '' }}"
     data-channel-label="OpenCart">

@if($canManageOpencart)
    @include('partials.channel-delete-store', [
        'action' => route('ext.opencart.stores.destroy', ['store' => $store->id]),
        'storeName' => $store->store_name,
        'channelLabel' => 'OpenCart',
        'holds' => 'its product links, listings, status map and sync log',
    ])
@endif

<div id="oc-tab-connection" class="ch-set__panel" @if($csSection !== 'connection') hidden @endif>
    <form method="POST" action="{{ route('ext.opencart.save') }}" id="oc-save" novalidate
          @if($canManageOpencart) data-save-mode="page" @endif @if($errors->any()) data-start-dirty @endif>
        @csrf
        <input type="hidden" name="store_id" value="{{ $store->id }}">
        <x-ui.settings-sheet title="This store" id="oc-store">
            @if($canManageOpencart)
                <x-slot:tools>
                    <span data-test-result role="status" aria-live="polite"></span>
                    <x-ui.button size="row" data-test-connection>Test connection</x-ui.button>
                </x-slot:tools>
            @endif
            <div class="set-sheet__pad">
                <x-channel.key-source />
            </div>
            <x-ui.input name="store_name" id="oc-store-name" label="Store name" :value="$store->store_name" placeholder="e.g. Main store" :disabled="!$canManageOpencart"
                help="What this store is called in VentaSync. It is never sent to the store itself." />
            <x-ui.input name="base_url" id="oc-base-url" label="Base URL" :required="true" :value="$store->base_url" placeholder="https://store.example.com" :disabled="!$canManageOpencart"
                help="The storefront's address, with no trailing slash." />
            <x-blotter.credential name="api_key" id="oc-api-key" label="API key" channel="opencart" :store="$store->id"
                hint="Stored encrypted. Read-only until you choose to edit it."
                :length="\App\Support\Credentials::length($store->api_key ?? null)" :can-reveal="$canManageOpencart" :disabled="!$canManageOpencart" />
            <x-ui.field for="oc-brand-color" label="Color" help="Used wherever this store appears in a chart or a report.">
                <div class="ch-color" data-color-pair>
                    <input type="color" id="oc-brand-color" name="brand_color" class="ch-color__swatch"
                           value="{{ $store->brand_color ?: '#16a34a' }}" data-color-input
                           @disabled(!$canManageOpencart) aria-label="Store color">
                    <input type="text" class="input mono ch-color__hex" maxlength="7" data-color-hex
                           value="{{ $store->brand_color ?: '#16a34a' }}"
                           aria-label="Store color as a hex value" @disabled(!$canManageOpencart)>
                </div>
            </x-ui.field>
            <x-ui.field for="oc-enabled" label="Syncing" help="Off leaves the store configured but stops every scheduled pull and push.">
                <label class="switch ch-store-switch" for="oc-enabled">
                    <input type="checkbox" role="switch" id="oc-enabled" name="enabled" value="1" @checked($store->enabled) @disabled(!$canManageOpencart)>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="sr-only">Syncing</span>
                </label>
            </x-ui.field>
        </x-ui.settings-sheet>
    </form>

    <x-ui.settings-sheet title="What connects here" id="oc-facts"
        line="The ERP Sync module has to be installed on the OpenCart server first. The key above is the shared secret set in that module, and both sides must hold the same one.">
        <div class="set-sheet__pad">
            <div class="kvs">
                <div class="kv"><span class="ink-3">Store</span><span>{{ $storeName }}</span></div>
                <div class="kv"><span class="ink-3">Store ID</span><span class="mono">{{ $store->id }}</span></div>
                <div class="kv"><span class="ink-3">Address</span><span class="mono ch-code">{{ $store->base_url }}</span></div>
            </div>
        </div>
    </x-ui.settings-sheet>
</div>

<div id="oc-tab-orders" class="ch-set__panel" @if($csSection !== 'orders') hidden @endif>
    <form method="POST" action="{{ route('ext.opencart.sync_date') }}" novalidate @if($canManageOpencart) data-save-mode="beside" @endif>
        @csrf
        <input type="hidden" name="store_id" value="{{ $store->id }}">
        <x-ui.settings-sheet title="How far back to look" id="oc-window"
            :line="$store->sync_last_days
                ? 'Right now every run fetches orders changed in the last ' . $store->sync_last_days . ' ' . \Illuminate\Support\Str::plural('day', $store->sync_last_days) . '.' . ($store->sync_orders_from ? ' The fixed date is ignored while the rolling window is set.' : '')
                : ($store->sync_orders_from
                    ? 'Right now every run fetches orders changed on or after ' . $store->sync_orders_from->format('j M Y') . '.'
                    : 'Nothing is set, so every run fetches every order the store has ever had. Set one of the two below.')">
            <x-ui.input name="sync_last_days" id="oc-sync-days" label="A rolling window of" type="number" min="1" max="365" mono num suffix="days"
                :value="$store->sync_last_days" placeholder="7" :disabled="!$canManageOpencart" help="Wins over the fixed date whenever it is set." />
            <x-ui.input name="sync_orders_from" id="oc-sync-from" label="Or a fixed date" type="date" mono
                :value="$store->sync_orders_from ? $store->sync_orders_from->format('Y-m-d') : ''" :disabled="!$canManageOpencart" help="Only used when the rolling window is empty." />
        </x-ui.settings-sheet>
        @if($canManageOpencart)
            <div class="form-acts">
                <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save the window</x-ui.button>
            </div>
        @endif
    </form>

    @if($canManageOpencart)
        <x-ui.settings-sheet title="Run one now" id="oc-run"
            line="Outside the schedule, for when you need something immediately. Leave both dates empty to use the window above. Both talk to the store directly and can take a while. The result lands on the Run log tab.">
            <x-slot:tools>
                <x-ui.button size="row" data-sync-run data-entity="orders">Pull orders</x-ui.button>
                <x-ui.button size="row" data-push-qty>Push stock</x-ui.button>
            </x-slot:tools>
            <x-channel.readout :readonly="false" id="oc-pull-from" label="From" type="date" data-pull-from />
            <x-channel.readout :readonly="false" id="oc-pull-to" label="To" type="date" data-pull-to />
        </x-ui.settings-sheet>
    @endif

    <form method="POST" action="{{ route('ext.opencart.save_review_settings') }}" novalidate @if($canManageOpencart) data-save-mode="beside" @endif>
        @csrf
        <input type="hidden" name="store_id" value="{{ $store->id }}">
        <x-ui.settings-sheet title="Reviews pushed to this store" id="oc-reviews">
            <x-ui.field for="oc-review-approve" label="Publish them straight away" help="Off leaves each pushed review waiting for approval inside OpenCart.">
                <label class="switch ch-store-switch" for="oc-review-approve">
                    <input type="checkbox" role="switch" id="oc-review-approve" name="review_auto_approve" value="1" @checked($store->review_auto_approve) @disabled(!$canManageOpencart)>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="sr-only">Publish them straight away</span>
                </label>
            </x-ui.field>
        </x-ui.settings-sheet>
        @if($canManageOpencart)
            <div class="form-acts">
                <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save review setting</x-ui.button>
            </div>
        @endif
    </form>
</div>

<div id="oc-tab-newlistings" class="ch-set__panel" @if($csSection !== 'newlistings') hidden @endif>
    @include('channels.settings.new-listings', ['channel' => 'opencart'])
</div>

<div id="oc-tab-status" class="ch-set__panel" @if($csSection !== 'status') hidden @endif>
    <x-ui.settings-sheet title="Order status mapping" id="oc-map"
        :line="'When an order is pulled from ' . $storeName . ', its OpenCart status becomes the sales order status chosen here. Fetching asks the store what statuses it has; anything already mapped keeps its mapping, and a status whose name matches a VentaSync status exactly is proposed for you.'">
        @if($canManageOpencart)
            <x-slot:tools>
                <x-ui.button size="row" data-fetch-statuses>Fetch statuses from OpenCart</x-ui.button>
            </x-slot:tools>
        @endif
        <div data-status-map>
            @if($statusMap->isEmpty())
                <x-ui.empty icon="layers" title="Nothing mapped yet"
                    :line="$canManageOpencart
                        ? 'Fetch the statuses from the store, then choose what each one becomes here.'
                        : 'Someone with the manage tier needs to fetch the statuses from the store first.'" />
            @else
                <div class="tscroll">
                    <table class="table table--phone-cards">
                        <caption class="sr-only">Order status mapping</caption>
                        <thead><tr><th>OpenCart status</th><th>Sales order status</th></tr></thead>
                        <tbody>
                            @foreach($statusMap as $map)
                                <tr>
                                    <td data-label="OpenCart status">{{ $map->opencart_status_name }}</td>
                                    <td data-label="Sales order status">
                                        <select class="select select--row ch-map-select" data-map-select
                                                data-map-id="{{ $map->opencart_status_id }}"
                                                data-map-name="{{ $map->opencart_status_name }}"
                                                aria-label="Sales order status for {{ $map->opencart_status_name }}"
                                                @disabled(!$canManageOpencart)>
                                            <option value="0">Leave the raw OpenCart status</option>
                                            @foreach($salesOrderStatuses as $salesStatus)
                                                <option value="{{ $salesStatus->order_status_id }}" @selected((int) $map->order_status_id === (int) $salesStatus->order_status_id)>{{ $salesStatus->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-ui.settings-sheet>
    @if($canManageOpencart)
        <div class="form-acts" data-save-map-bar @if($statusMap->isEmpty()) hidden @endif>
            <x-ui.button variant="primary" data-save-map>Save mapping</x-ui.button>
        </div>
    @endif
    <script type="application/json" data-sales-order-statuses>{!! json_encode($salesOrderStatusOptions, $jsonFlags) !!}</script>
</div>

@if($canManageOpencart)
<div id="oc-tab-automations" class="ch-set__panel" @if($csSection !== 'automations') hidden @endif>
    @include('partials._automations_tab', ['extension' => 'opencart', 'storeId' => $store->id])
</div>
@endif

<div id="oc-tab-sync" class="ch-set__panel" @if($csSection !== 'sync') hidden @endif>
    <x-ui.settings-sheet title="Recent runs" id="oc-runs"
        :line="'One line per scheduled or manual run against ' . $storeName . '. The counts are what the run itself reported.'">
        @if($storeSyncLogs->count() === 0)
            <x-ui.empty icon="history" title="Nothing has run yet"
                line="Runs appear here once the scheduled commands on the Scheduling tab have fired at least once, or you run one from the Order sync tab." />
        @else
            <div class="tscroll">
                <table class="table table--phone-cards">
                    <caption class="sr-only">Recent runs</caption>
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>What</th>
                            <th>Direction</th>
                            <th class="col-status">Result</th>
                            <th class="num">Seen</th>
                            <th class="num">Added</th>
                            <th class="num">Changed</th>
                            <th class="num">Failed</th>
                            <th>Error</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($storeSyncLogs as $log)
                            <tr>
                                <td data-label="When"><span class="mono">{{ ($log->started_at ?? $log->created_at)->format('M d, H:i') }}</span></td>
                                <td data-label="What">{{ ucfirst((string) $log->entity_type) }}</td>
                                <td data-label="Direction">{{ $log->direction === 'pull' ? 'Pulled in' : 'Pushed out' }}</td>
                                <td class="col-status" data-label="Result">
                                    @if($log->status === 'completed')
                                        <x-ui.badge state="good">Completed</x-ui.badge>
                                    @elseif($log->status === 'failed')
                                        <x-ui.badge state="bad">Failed</x-ui.badge>
                                    @else
                                        <span class="ink-3">{{ ucfirst((string) $log->status) }}</span>
                                    @endif
                                </td>
                                <td class="num" data-label="Seen"><span class="mono">{{ number_format((int) $log->records_processed) }}</span></td>
                                <td class="num" data-label="Added"><span class="mono">{{ number_format((int) $log->records_created) }}</span></td>
                                <td class="num" data-label="Changed"><span class="mono">{{ number_format((int) $log->records_updated) }}</span></td>
                                <td class="num" data-label="Failed"><span @class(['mono', 'ch-err' => (int) $log->records_failed > 0])>{{ number_format((int) $log->records_failed) }}</span></td>
                                <td data-label="Error">
                                    @if($log->error_message)
                                        <span class="ch-err">{{ \Illuminate\Support\Str::limit($log->error_message, 120) }}</span>
                                    @else
                                        <span class="ink-3">None</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.settings-sheet>
</div>

</div>
</x-channel.settings>
