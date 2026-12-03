@php
    $canManageVenta = auth()->user()?->hasPermission('manage_ventacart/settings') ?? false;

    $store = $stores->first();

    $storeName = $store->store_name ?: 'Unnamed store';
    $storeHost = parse_url((string) $store->base_url, PHP_URL_HOST) ?: $store->base_url;

    $statusMap = $orderStatusMaps->get($store->id, collect());
    $storeApiLogs = $apiLogs;
    $storeSyncLogs = $syncLogs;
    $syncLevel = $store->sync_log_level;
    $syncLevelLabel = $syncLevel
        ? \App\Support\LogRetention::LEVELS[$syncLevel]
        : \App\Support\LogRetention::LEVELS[\App\Support\LogRetention::level()] . ' (default)';

    $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $salesOrderStatusOptions = $salesOrderStatuses->map(fn ($s) => ['id' => (int) $s->order_status_id, 'name' => (string) $s->name])->values();

    $csKnown = ['connection', 'status', 'automations', 'logs', 'sync', 'newlistings'];
    $csSection = in_array(request('tab'), $csKnown, true) ? request('tab') : ('connection');

    $csHasToken = \App\Support\Credentials::length($store->api_token ?? null) > 0 && trim((string) $store->base_url) !== '';
    $csCategories = \Extensions\VentaCart\Models\VentaCartCategory::query()->where('store_id', $store->id)->count();
    $csStatuses = $statusMap->count();
    $csSetUp = $csCategories > 0 && $csStatuses > 0;
    $csSetupState = $csCategories > 0 || $csStatuses > 0
        ? number_format($csCategories) . ' ' . \Illuminate\Support\Str::plural('category', $csCategories) . ' and ' . number_format($csStatuses) . ' ' . \Illuminate\Support\Str::plural('status', $csStatuses) . ' on file'
        : 'Nothing fetched yet';
    $steps = [
        ['title' => 'Save the address and token', 'tone' => $csHasToken ? 'done' : 'todo',
         'hint' => 'The token is issued by the VentaCart store itself, under its own API settings. It has to allow reading orders and writing products, stock and prices.',
         'state' => $csHasToken ? 'Address and token saved' : 'Fill in the address and token below and save'],
        ['title' => 'Check the connection', 'tone' => $store->connected_at ? 'done' : 'todo',
         'key' => 'connected',
         'hint' => 'Asks the store for its category list with the saved token. A refusal here means the token or the address is wrong.',
         'state' => $store->connected_at ? 'Reached ' . $store->connected_at->diffForHumans() : 'Not checked yet'],
        ['title' => 'Set up the store', 'tone' => $csSetUp ? 'done' : 'todo',
         'hint' => 'Reads the categories and brands a listing picks from, and the order statuses the mapping needs. It runs on its own the first time the token is saved; press it again to refresh them. Nothing is written to the store.',
         'button' => $csHasToken ? ['label' => 'Set up store', 'variant' => $csSetUp ? 'secondary' : 'primary', 'attr' => 'data-setup-open'] : null,
         'state' => $csSetupState],
        ['title' => 'Turn syncing on', 'tone' => $store->enabled ? 'done' : 'todo',
         'hint' => 'Until this is on, the store stays configured and nothing is fetched or pushed. The switch is at the bottom of the connection form.',
         'state' => $store->enabled ? 'Syncing' : 'Off, so nothing is fetched or pushed yet'],
        ['title' => 'Map statuses', 'tone' => $statusMap->isNotEmpty() ? 'done' : 'todo',
         'hint' => 'Which sales order status a VentaCart order lands in. Fetch the store\'s statuses and set them under Status mapping.',
         'button' => ['label' => 'Status mapping', 'variant' => 'secondary', 'href' => route('ext.ventacart.settings.show', ['store' => $store->id, 'tab' => 'status'])],
         'state' => $statusMap->isNotEmpty() ? $statusMap->count() . ' mapped' : 'Not mapped yet'],
    ];

    $csSaveForm = match (true) {
        ! $canManageVenta => null,
        $csSection === 'connection' => 'vt-save-connection',
        $csSection === 'newlistings' => 'nl-form-ventacart',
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
        @if($canManageVenta)
            <x-ui.row-menu label="More for this store" id="vt-store-more">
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
        @unless($canManageVenta)
            <x-ui.banner state="info"><strong>You can look, not change.</strong> The connection, status mapping and both logs are readable with the VentaCart view permission. Editing the connection, mapping statuses and clearing logs need the manage tier. The API token is not shown.</x-ui.banner>
        @endunless
    </x-slot:banners>

<div class="ch-set__body"
     data-channel-settings
     data-store-settings
     data-store-id="{{ $store->id }}"
     data-tab-prefix="vt-tab-"
     data-tab-storage-key="vt-active-tab"
     data-test-url="{{ $canManageVenta ? route('ext.ventacart.test') : '' }}"
     data-fetch-statuses-url="{{ $canManageVenta ? route('ext.ventacart.fetch_statuses') : '' }}"
     data-save-map-url="{{ $canManageVenta ? route('ext.ventacart.save_status_map') : '' }}"
     data-map-id-field="ventacart_status_id"
     data-map-name-field="ventacart_status_name"
     data-map-server-id="id"
     data-map-server-key="order_status_id"
     data-channel-label="VentaCart">

@if($canManageVenta)
    @include('partials.channel-setup', [
        'channelLabel' => 'VentaCart',
        'storeName' => $store->store_name ?? '',
        'run' => (bool) session('settings_setup'),
        'steps' => [
            ['label' => 'Categories', 'url' => route('ext.ventacart.setup_step', ['store' => $store->id, 'step' => 'categories'])],
            ['label' => 'Order statuses', 'url' => route('ext.ventacart.setup_step', ['store' => $store->id, 'step' => 'statuses'])],
        ],
    ])
    @include('partials.channel-delete-store', [
        'action' => route('ext.ventacart.stores.destroy', ['store' => $store->id]),
        'storeName' => $store->store_name,
        'channelLabel' => 'VentaCart',
        'holds' => 'its listings, links, categories, brands, VentaCart orders and both logs',
    ])
@endif

<div id="vt-tab-connection" class="ch-set__panel" @if($csSection !== 'connection') hidden @endif>

    @include('partials.channel-connect-flow', ['canManage' => $canManageVenta, 'steps' => $steps])

    <form method="POST" action="{{ route('ext.ventacart.save') }}" id="vt-save-connection" novalidate
          @if($canManageVenta) data-save-mode="page" @endif @if($errors->any()) data-start-dirty @endif>
        @csrf
        <input type="hidden" name="store_id" value="{{ $store->id }}">

        <x-ui.settings-sheet title="This store" id="vt-store">
            <div class="set-sheet__pad">
                <x-channel.key-source />
            </div>
            <x-ui.input name="store_name" id="vt-store-name" label="Store name" :value="$store->store_name"
                placeholder="e.g. Main store" :disabled="!$canManageVenta"
                help="What this store is called in VentaSync. It is never sent to the store itself." />
            <x-ui.input name="base_url" id="vt-base-url" label="Base URL" :required="true" mono :value="$store->base_url"
                placeholder="https://store.example.com" :disabled="!$canManageVenta"
                help="The store's address, with no trailing slash." />
            <x-channel.credential
                name="api_token"
                id="vt-api-token"
                label="API token"
                channel="ventacart"
                :store="$store->id"
                hint="Stored encrypted. Read-only until you choose to edit it."
                :length="\App\Support\Credentials::length($store->api_token ?? null)"
                :can-reveal="$canManageVenta"
                :disabled="!$canManageVenta" />
            <x-ui.field for="vt-brand-color" label="Color" help="Used wherever this store appears in a chart or a report.">
                <div class="ch-color" data-color-pair>
                    <input type="color" id="vt-brand-color" name="brand_color" class="ch-color__swatch"
                           value="{{ $store->brand_color ?: '#059669' }}" data-color-input
                           @disabled(!$canManageVenta) aria-label="Store color">
                    <input type="text" class="input mono ch-color__hex" maxlength="7" data-color-hex
                           value="{{ $store->brand_color ?: '#059669' }}"
                           aria-label="Store color as a hex value" @disabled(!$canManageVenta)>
                </div>
            </x-ui.field>
            <x-ui.input name="warehouse_id" id="vt-warehouse" label="Warehouse" type="number" min="1" mono num
                :value="$store->warehouse_id" placeholder="Any" :disabled="!$canManageVenta"
                help="Optional. Stock operations for this store read and write that warehouse only." />
            <x-ui.input name="sync_last_days" id="vt-sync-days" label="Pull orders from the last" type="number" min="1" max="365" mono num suffix="days"
                :value="$store->sync_last_days" placeholder="30" :disabled="!$canManageVenta"
                help="A rolling window. It wins over the fixed date below whenever it is set." />
            <x-ui.input name="sync_orders_from" id="vt-sync-from" label="Or from a fixed date" type="date" mono
                :value="$store->sync_orders_from ? $store->sync_orders_from->format('Y-m-d') : ''" :disabled="!$canManageVenta"
                help="Only used when the rolling window above is empty." />
            <div class="field ch-switch-field">
                <span class="label">
                    <label for="vt-enabled">Syncing</label>
                    <button type="button" class="help" data-tip="Off leaves the store configured but stops every scheduled pull and push." aria-label="About Syncing: Off leaves the store configured but stops every scheduled pull and push.">?</button>
                </span>
                <label class="switch ch-store-switch" for="vt-enabled">
                    <input type="checkbox" role="switch" id="vt-enabled" name="enabled" value="1" @checked($store->enabled) @disabled(!$canManageVenta)>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="sr-only">Syncing</span>
                </label>
            </div>
            @if($canManageVenta)
                <div class="set-sheet__row">
                    <span class="note" data-test-result role="status" aria-live="polite"></span>
                    @if($csHasToken)
                        <x-ui.button size="row" data-test-connection>Check connection</x-ui.button>
                    @endif
                </div>
            @endif
        </x-ui.settings-sheet>
    </form>

    <x-ui.settings-sheet title="What connects here" id="vt-facts"
        line="The token is issued by the VentaCart store itself, under its own API settings. It has to allow reading orders and writing products, stock and prices, or the pushes below will come back refused.">
        <div class="set-sheet__pad">
            <div class="kvs">
                <div class="kv"><span class="ink-3">Store</span><span>{{ $storeName }}</span></div>
                <div class="kv"><span class="ink-3">Store ID</span><span class="mono">{{ $store->id }}</span></div>
                <div class="kv"><span class="ink-3">Address</span><span class="mono">{{ $store->base_url }}</span></div>
                <div class="kv"><span class="ink-3">Warehouse</span><span class="mono">{{ $store->warehouse_id ?: 'Any' }}</span></div>
                <div class="kv"><span class="ink-3">Connected</span><span>{{ $store->connected_at ? $store->connected_at->diffForHumans() : 'Not yet' }}</span></div>
            </div>
        </div>
    </x-ui.settings-sheet>
</div>

<div id="vt-tab-newlistings" class="ch-set__panel" @if($csSection !== 'newlistings') hidden @endif>
    @include('channels.settings.new-listings', ['channel' => 'ventacart'])
</div>

<div id="vt-tab-status" class="ch-set__panel" @if($csSection !== 'status') hidden @endif>
    <x-ui.settings-sheet title="Order status mapping" id="vt-status-map"
        :line="'When an order is pulled from '.$storeName.', its VentaCart status becomes the sales order status chosen here. Fetching asks the store what statuses it has; anything already mapped keeps its mapping.'">
        @if($canManageVenta && $store->enabled)
            <x-slot:tools>
                <x-ui.button size="row" data-fetch-statuses>Fetch statuses from VentaCart</x-ui.button>
            </x-slot:tools>
        @endif
        @unless($store->enabled)
            <x-ui.empty icon="layers" title="Syncing is off for this store" line="Turn syncing on under Connection before mapping statuses. Nothing is pulled from a paused store." />
        @else
            <div data-status-map>
                @if($statusMap->isEmpty())
                    <x-ui.empty icon="layers" title="Nothing mapped yet"
                        :line="$canManageVenta
                            ? 'Fetch the statuses from the store, then choose what each one becomes here.'
                            : 'Someone with the manage tier needs to fetch the statuses from the store first.'" />
                @else
                    <div class="tscroll">
                        <table class="table table--phone-cards">
                            <caption class="sr-only">Order status mapping</caption>
                            <thead><tr><th>VentaCart status</th><th>Sales order status</th></tr></thead>
                            <tbody>
                                @foreach($statusMap as $map)
                                    <tr>
                                        <td data-label="VentaCart status">{{ $map->ventacart_status_name }}</td>
                                        <td data-label="Sales order status">
                                            <select class="select select--row ch-map-select" data-map-select
                                                    data-map-id="{{ $map->ventacart_status_id }}"
                                                    data-map-name="{{ $map->ventacart_status_name }}"
                                                    aria-label="Sales order status for {{ $map->ventacart_status_name }}"
                                                    @disabled(!$canManageVenta)>
                                                <option value="0">Leave the raw VentaCart status</option>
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
        @endunless
    </x-ui.settings-sheet>
    @if($store->enabled)
        @if($canManageVenta)
            <div class="form-acts" data-save-map-bar @if($statusMap->isEmpty()) hidden @endif>
                <x-ui.button variant="primary" data-save-map>Save mapping</x-ui.button>
            </div>
        @endif
        <script type="application/json" data-sales-order-statuses>{!! json_encode($salesOrderStatusOptions, $jsonFlags) !!}</script>
    @endif
</div>

<div id="vt-tab-automations" class="ch-set__panel" @if($csSection !== 'automations') hidden @endif>
    @include('partials._automations_tab', ['extension' => 'ventacart', 'storeId' => $store->id])
</div>

<div id="vt-tab-logs" class="ch-set__panel" @if($csSection !== 'logs') hidden @endif>
    @include('partials.channel-api-log', [
        'logChannel' => $storeName,
        'canManage' => $canManageVenta,
        'logMode' => $store->api_log_mode ?? 'all',
        'modeUrl' => route('ext.ventacart.api_log_mode', $store->id),
        'logs' => $storeApiLogs,
        'clearUrl' => route('ext.ventacart.clear_api_logs', $store->id),
        'map' => [
            'path' => 'endpoint', 'status' => 'status_code',
            'okFn' => fn ($r) => (bool) $r->ok,
            'ms' => 'response_time_ms', 'pack' => null, 'signed' => null,
            'request' => 'request_body', 'response' => 'response_body',
            'requestLabel' => 'Request body',
        ],
    ])
</div>

<div id="vt-tab-sync" class="ch-set__panel" @if($csSection !== 'sync') hidden @endif>
    @php
        $syncTitle = 'Recording';
        $syncLine = 'A run that pulled nothing is rarely worth keeping, and on a store syncing every few minutes those rows are almost all of them. Only runs that had a problem turns this into an exception list. How long the kept rows survive is set once for every channel in Settings, Website.';
        $syncLevelUrl = route('ext.ventacart.set_sync_log_level', $store->id);
        $syncClearUrl = route('ext.ventacart.clear_sync_logs', $store->id);
        $syncEmptyLine = 'Runs appear here once the scheduled commands on the Scheduling tab have fired at least once.';
        $syncNote = 'One line per scheduled or manual run against ' . $storeName . '. The counts are what the run itself reported.';
        $syncCanManage = $canManageVenta;
    @endphp
    <form method="POST" action="{{ $syncLevelUrl }}" novalidate @if($syncCanManage) data-save-mode="beside" @endif>
        @csrf
        <x-ui.settings-sheet :title="$syncTitle" :line="$syncLine" id="vt-sync-recording">
            <x-slot:tools>
                <x-ui.badge :state="$syncLevel === 'off' ? 'neutral' : 'good'">{{ $syncLevelLabel }}</x-ui.badge>
            </x-slot:tools>
            @if($syncCanManage)
                <x-ui.select name="sync_log_level" :id="'vt-sync-level-'.$store->id" label="What to record" placeholder="Follow the default"
                    :options="\App\Support\LogRetention::LEVELS" :value="(string) $syncLevel" />
            @endif
        </x-ui.settings-sheet>
        @if($syncCanManage)
            <div class="form-acts">
                <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save</x-ui.button>
            </div>
        @endif
    </form>

    <section class="ch-log" aria-labelledby="vt-sync-runs">
        <div class="ch-log__head">
            <div>
                <h2 class="set-sheet__title" id="vt-sync-runs">Recent runs</h2>
                <p class="set-sheet__line">{{ $syncNote }}</p>
            </div>
            @if($syncLogCount > 0 && $syncCanManage)
                <form method="POST" action="{{ $syncClearUrl }}" data-busy="Deleting the sync log" class="ch-log__tools">
                    @csrf
                    @method('DELETE')
                    <span class="ink-3">{{ number_format($syncLogCount) }} {{ Str::plural('run', $syncLogCount) }} recorded</span>
                    <x-ui.button type="submit" variant="danger" size="row" icon="trash"
                        :data-confirm="'Delete every recorded sync run for '.$storeName.'?'"
                        data-confirm-text="This cannot be undone."
                        data-confirm-label="Delete all">Delete all</x-ui.button>
                </form>
            @endif
        </div>

        @if($storeSyncLogs->total() === 0)
            <section class="sheet" aria-label="Recent runs">
                <x-ui.empty icon="history" title="Nothing has run yet" :line="$syncEmptyLine" />
            </section>
        @else
            <x-ui.table caption="Recent sync runs" phone="cards" :rows="false" class="ch-log__table">
                <x-slot:head>
                    <tr>
                        <th class="ch-col-when">When</th>
                        <th>What</th>
                        <th>Direction</th>
                        <th class="col-status">Result</th>
                        <th class="num">Seen</th>
                        <th class="num">Added</th>
                        <th class="num">Changed</th>
                        <th class="num">Failed</th>
                        <th>Error</th>
                    </tr>
                </x-slot:head>
                @foreach($storeSyncLogs as $log)
                    <tr>
                        <td class="ch-col-when" data-label="When"><span class="mono">{{ ($log->started_at ?? $log->created_at)->format('M d, H:i') }}</span></td>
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
                        <td class="num" data-label="Failed">
                            @if((int) $log->records_failed > 0)
                                <span class="mono ch-err">{{ number_format((int) $log->records_failed) }}</span>
                            @else
                                <span class="mono">0</span>
                            @endif
                        </td>
                        <td data-label="Error">
                            @if($log->error_message)
                                <span class="ch-err">{{ \Illuminate\Support\Str::limit($log->error_message, 120) }}</span>
                            @else
                                <span class="ink-3">None</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            @include('partials.channel-pages', ['paginator' => $storeSyncLogs])
        @endif
    </section>
</div>

</div>
</x-channel.settings>
