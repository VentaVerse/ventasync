@php
    $canManage = auth()->user()?->hasPermission('manage_magento/settings') ?? false;
    $storeName = $store->store_name ?: 'Unnamed store';
    $syncLevel = $store->sync_log_level;
    $syncLevelLabel = $syncLevel
        ? \App\Support\LogRetention::LEVELS[$syncLevel]
        : \App\Support\LogRetention::LEVELS[\App\Support\LogRetention::level()] . ' (default)';
    $csKnown = ['connection', 'status', 'automations', 'logs', 'sync', 'guide', 'newlistings'];
    $csSection = in_array(request('tab'), $csKnown, true) ? request('tab') : 'connection';

    $steps = [
        ['title' => 'Save the keys', 'tone' => $store->isConnected() ? 'done' : 'todo',
         'hint' => 'In the Magento Admin go to System > Integrations > Add New Integration, give it access to the resources VentaSync needs, save, then Activate. Paste the four values Magento shows below. Nothing is installed in Magento.',
         'state' => $store->isConnected() ? 'Keys saved' : 'Fill in the keys below and save'],
        ['title' => 'Check the connection', 'key' => 'connected', 'tone' => $store->currency ? 'done' : 'todo',
         'hint' => 'Asks the store for its store view and currency with the saved keys.',
         'button' => $store->isConnected() ? ['label' => 'Check connection', 'variant' => $store->currency ? 'secondary' : 'primary', 'attr' => 'data-test-connection'] : null,
         'state' => $store->currency ? trim(($store->magento_version ?: 'Magento') . ', ' . $store->currency) : 'Not checked yet'],
        ['title' => 'Set up the store', 'tone' => $categoryCount > 0 ? 'done' : 'todo',
         'hint' => 'Reads the categories your store already has; a listing picks one of them. It runs on its own the first time the keys are saved; press it again to refresh them. Nothing is written to the store\'s categories.',
         'button' => $store->isConnected() ? ['label' => 'Set up store', 'variant' => $categoryCount > 0 ? 'secondary' : 'primary', 'attr' => 'data-setup-open'] : null,
         'state' => $categoryCount > 0 ? number_format($categoryCount) . ' ' . \Illuminate\Support\Str::plural('category', $categoryCount) . ' on file' : 'Nothing fetched yet'],
        ['title' => 'Map statuses', 'tone' => $statusMap->isNotEmpty() ? 'done' : 'todo',
         'hint' => 'Which sales order status a Magento order lands in. Set them under Status mapping.',
         'button' => ['label' => 'Status mapping', 'variant' => 'secondary', 'href' => route('ext.magento.settings.show', ['store' => $store->id, 'tab' => 'status'])],
         'state' => $statusMap->isNotEmpty() ? count($statusMap) . ' of ' . count(\Extensions\Magento\Models\MagentoOrderStatusMap::STATUSES) . ' mapped' : 'Not mapped yet'],
    ];

    $csSaveForm = match (true) {
        ! $canManage => null,
        $csSection === 'connection' => 'wc-save-connection',
        $csSection === 'newlistings' => 'nl-form-magento',
        default => null,
    };
    $csSaveLabel = $csSection === 'connection' ? 'Save connection' : 'Save';
@endphp
<x-channel.settings :section="$csSection" :line="$storeName . ' at ' . $store->host()">
    <x-slot:actions>
        @if($store->enabled)
            <x-ui.badge state="good">Syncing</x-ui.badge>
        @else
            <x-ui.badge state="neutral">Paused</x-ui.badge>
        @endif
        @if($canManage)
            <x-ui.row-menu label="More for this store" id="wc-store-more">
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
        @unless($canManage)
            <x-ui.banner state="info"><strong>You can look, not change.</strong> The connection, status mapping and both logs are readable with the Magento view permission. Editing the connection, mapping statuses and clearing logs need the manage tier. The keys are not shown.</x-ui.banner>
        @endunless
    </x-slot:banners>

<div class="ch-set__body"
     data-channel-settings
     data-store-settings
     data-store-id="{{ $store->id }}"
     data-tab-prefix="wc-tab-"
     data-tab-storage-key="wc-active-tab"
     data-test-url="{{ $canManage ? route('ext.magento.test', ['store' => $store->id]) : '' }}"
     data-channel-label="Magento">

@if($canManage)
    @include('partials.channel-setup', [
        'channelLabel' => 'Magento',
        'storeName' => $store->store_name ?? '',
        'run' => (bool) session('settings_setup'),
        'steps' => [
            ['label' => 'Categories', 'url' => route('ext.magento.setup_step', ['store' => $store->id, 'step' => 'categories'])],
        ],
    ])
    @include('partials.channel-delete-store', [
        'action' => route('ext.magento.stores.destroy', ['store' => $store->id]),
        'storeName' => $store->store_name,
        'channelLabel' => 'Magento',
        'holds' => 'its listings, links, categories, Magento orders and both logs',
    ])
@endif

<div id="wc-tab-connection" class="ch-set__panel" @if($csSection !== 'connection') hidden @endif>

    @include('partials.channel-connect-flow', ['canManage' => $canManage, 'steps' => $steps])

    <form method="POST" action="{{ route('ext.magento.save', ['store' => $store->id]) }}" id="wc-save-connection" novalidate
          @if($canManage) data-save-mode="page" @endif @if($errors->any()) data-start-dirty @endif>
        @csrf
        <x-ui.settings-sheet title="This store" id="wc-store">
            <div class="set-sheet__pad">
                <x-channel.key-source />
            </div>
            <x-ui.input name="store_name" id="wc-store-name" label="Store name" :required="true" :value="$store->store_name"
                placeholder="e.g. Main store" :disabled="!$canManage"
                help="What this store is called in VentaSync. It is never sent to the store itself." />
            <x-ui.input name="base_url" id="wc-base-url" label="Store URL" :required="true" mono :value="$store->base_url"
                placeholder="https://shop.example.com" :disabled="!$canManage"
                help="The address of the Magento storefront, with no trailing slash." />
            <x-ui.input name="store_code" id="wc-store-code" label="Store view code" mono :value="$store->store_code ?: 'default'"
                placeholder="default" :disabled="!$canManage"
                help="Which Magento store view VentaSync reads and pushes to. Most stores have one, called default." />
            <x-blotter.credential
                name="consumer_key"
                id="wc-consumer-key"
                label="Consumer key"
                channel="magento"
                :store="$store->id"
                hint="From the Integration's Integration Details in Magento."
                :length="\App\Support\Credentials::length($store->consumer_key ?: null)"
                :can-reveal="$canManage"
                :disabled="!$canManage" />
            <x-blotter.credential
                name="consumer_secret"
                id="wc-consumer-secret"
                label="Consumer secret"
                channel="magento"
                :store="$store->id"
                hint="Stored encrypted here."
                :length="\App\Support\Credentials::length($store->consumer_secret ?: null)"
                :can-reveal="$canManage"
                :disabled="!$canManage" />
            <x-blotter.credential
                name="access_token"
                id="wc-access-token"
                label="Access token"
                channel="magento"
                :store="$store->id"
                hint="Shown once the Integration is activated. Stored encrypted here."
                :length="\App\Support\Credentials::length($store->access_token ?: null)"
                :can-reveal="$canManage"
                :disabled="!$canManage" />
            <x-blotter.credential
                name="access_token_secret"
                id="wc-access-token-secret"
                label="Access token secret"
                channel="magento"
                :store="$store->id"
                hint="Shown next to the access token. Stored encrypted here."
                :length="\App\Support\Credentials::length($store->access_token_secret ?: null)"
                :can-reveal="$canManage"
                :disabled="!$canManage" />
            <x-ui.input name="warehouse_id" id="wc-warehouse" label="Warehouse" type="number" min="1" mono num
                :value="$store->warehouse_id" placeholder="Any" :disabled="!$canManage"
                help="Optional. Stock operations for this store read and write that warehouse only." />
            <x-ui.input name="sync_last_days" id="wc-sync-days" label="Pull orders from the last" type="number" min="1" max="365" mono num suffix="days"
                :value="$store->sync_last_days" placeholder="30" :disabled="!$canManage"
                help="A rolling window. It wins over the fixed date below whenever it is set." />
            <x-ui.input name="sync_orders_from" id="wc-sync-from" label="Or from a fixed date" type="date" mono
                :value="$store->sync_orders_from ? $store->sync_orders_from->format('Y-m-d') : ''" :disabled="!$canManage"
                help="Only used when the rolling window above is empty." />
            <div class="field ch-switch-field">
                <span class="label">
                    <label for="wc-enabled">Syncing</label>
                    <button type="button" class="help" data-tip="Off leaves the store configured but stops every scheduled pull and push." aria-label="About Syncing: Off leaves the store configured but stops every scheduled pull and push.">?</button>
                </span>
                <label class="switch ch-store-switch" for="wc-enabled">
                    <input type="checkbox" role="switch" id="wc-enabled" name="enabled" value="1" @checked($store->enabled) @disabled(!$canManage)>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="sr-only">Syncing</span>
                </label>
            </div>
            @if($canManage)
                <div class="set-sheet__row">
                    <span class="note" data-test-result role="status" aria-live="polite"></span>
                </div>
            @endif
        </x-ui.settings-sheet>
    </form>

    <x-ui.settings-sheet title="What connects here" id="wc-facts"
        line="Magento's own REST API, through an Integration made in the Magento Admin. Every request is signed with its four values. Magento sends no notices of its own, so Sync Orders asks for new and changed orders on a schedule.">
        @if($canManage && $store->isConnected())
            <x-slot:tools>
                <form method="POST" action="{{ route('ext.magento.disconnect', ['store' => $store->id]) }}" data-slow-action>
                    @csrf
                    <x-ui.button type="submit" size="row"
                        :data-confirm="'Disconnect '.$storeName.'?'"
                        data-confirm-text="The keys are forgotten. Groups, links and history stay."
                        data-confirm-label="Disconnect">Disconnect</x-ui.button>
                </form>
            </x-slot:tools>
        @endif
        <div class="set-sheet__pad">
            <div class="kvs">
                <div class="kv"><span class="ink-3">Store</span><span>{{ $storeName }}</span></div>
                <div class="kv"><span class="ink-3">Address</span><span class="mono">{{ $store->base_url }}</span></div>
                <div class="kv"><span class="ink-3">Store view</span><span class="mono">{{ $store->store_code ?: 'default' }}</span></div>
                <div class="kv"><span class="ink-3">Magento</span><span class="mono" data-test-fact="magento_version">{{ $store->magento_version ?: 'Not checked yet' }}</span></div>
                <div class="kv"><span class="ink-3">Currency</span><span class="mono" data-test-fact="currency">{{ $store->currency ?: 'Not checked yet' }}</span></div>
                <div class="kv"><span class="ink-3">Connected</span><span>{{ $store->connected_at ? $store->connected_at->diffForHumans() : 'Not yet' }}</span></div>
            </div>
        </div>
    </x-ui.settings-sheet>
</div>

<div id="wc-tab-newlistings" class="ch-set__panel" @if($csSection !== 'newlistings') hidden @endif>
    @include('channels.settings.new-listings', ['channel' => 'magento'])
</div>

<div id="wc-tab-status" class="ch-set__panel" @if($csSection !== 'status') hidden @endif>
    <form method="POST" action="{{ route('ext.magento.save_status_map', ['store' => $store->id]) }}" novalidate @if($canManage) data-save-mode="beside" @endif>
        @csrf
        <x-ui.settings-sheet title="Order status mapping" id="wc-status-map"
            :line="'Magento starts with nine order statuses. When an order is pulled from '.$storeName.', its status becomes the sales order status chosen here. Unmapped statuses keep the raw Magento status.'">
            <div class="tscroll">
                <table class="table table--phone-cards">
                    <caption class="sr-only">Order status mapping</caption>
                    <thead><tr><th>Magento status</th><th>Sales order status</th></tr></thead>
                    <tbody>
                        @foreach(\Extensions\Magento\Models\MagentoOrderStatusMap::STATUSES as $magentoStatus)
                            @php $mapped = (int) ($statusMap[$magentoStatus]->order_status_id ?? 0); @endphp
                            <tr>
                                <td data-label="Magento status"><span class="mono ch-code">{{ $magentoStatus }}</span></td>
                                <td data-label="Sales order status">
                                    <select class="select select--row ch-map-select" name="map[{{ $magentoStatus }}]" aria-label="Sales order status for {{ $magentoStatus }}" @disabled(!$canManage)>
                                        <option value="0" @selected($mapped === 0)>Leave the raw Magento status</option>
                                        @foreach($salesOrderStatuses as $salesStatus)
                                            <option value="{{ $salesStatus->order_status_id }}" @selected($mapped === (int) $salesStatus->order_status_id)>{{ $salesStatus->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.settings-sheet>
        @if($canManage)
            <div class="form-acts">
                <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save mapping</x-ui.button>
            </div>
        @endif
    </form>
</div>

<div id="wc-tab-automations" class="ch-set__panel" @if($csSection !== 'automations') hidden @endif>
    @include('partials._automations_tab', ['extension' => 'magento', 'storeId' => $store->id])
</div>

<div id="wc-tab-logs" class="ch-set__panel" @if($csSection !== 'logs') hidden @endif>
    @include('partials.channel-api-log', [
        'logChannel' => $storeName,
        'canManage' => $canManage,
        'logMode' => $store->api_log_mode ?? 'all',
        'modeUrl' => route('ext.magento.api_log_mode', ['store' => $store->id]),
        'logs' => $apiLogs,
        'clearUrl' => route('ext.magento.clear_api_logs', ['store' => $store->id]),
        'map' => [
            'path' => 'endpoint', 'status' => 'status_code',
            'okFn' => fn ($r) => (bool) $r->ok,
            'ms' => 'response_time_ms', 'pack' => null, 'signed' => null,
            'request' => 'request_body', 'response' => 'response_body',
            'requestLabel' => 'Request body',
        ],
    ])
</div>

<div id="wc-tab-sync" class="ch-set__panel" @if($csSection !== 'sync') hidden @endif>
    <form method="POST" action="{{ route('ext.magento.sync_log_level', ['store' => $store->id]) }}" novalidate @if($canManage) data-save-mode="beside" @endif>
        @csrf
        <x-ui.settings-sheet title="Recording" id="wc-sync-recording"
            line="A run that pulled nothing is rarely worth keeping. Only runs that had a problem turns this into an exception list. How long the kept rows survive is set once for every channel in Settings, Website.">
            <x-slot:tools>
                <x-ui.badge :state="$syncLevel === 'off' ? 'neutral' : 'good'">{{ $syncLevelLabel }}</x-ui.badge>
            </x-slot:tools>
            @if($canManage)
                <x-ui.select name="sync_log_level" :id="'wc-sync-level-'.$store->id" label="What to record" placeholder="Follow the default"
                    :options="\App\Support\LogRetention::LEVELS" :value="(string) $syncLevel" />
            @endif
        </x-ui.settings-sheet>
        @if($canManage)
            <div class="form-acts">
                <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save</x-ui.button>
            </div>
        @endif
    </form>

    <section class="ch-log" aria-labelledby="wc-sync-runs">
        <div class="ch-log__head">
            <h2 class="set-sheet__title" id="wc-sync-runs">Recent runs</h2>
            @if($syncLogCount > 0 && $canManage)
                <form method="POST" action="{{ route('ext.magento.clear_sync_logs', ['store' => $store->id]) }}" data-busy="Deleting the sync log" class="ch-log__tools">
                    @csrf
                    <span class="ink-3">{{ number_format($syncLogCount) }} {{ Str::plural('run', $syncLogCount) }} recorded</span>
                    <x-ui.button type="submit" variant="danger" size="row" icon="trash"
                        :data-confirm="'Delete every recorded sync run for '.$storeName.'?'"
                        data-confirm-text="This cannot be undone."
                        data-confirm-label="Delete all">Delete all</x-ui.button>
                </form>
            @endif
        </div>

        @if($syncLogs->total() === 0)
            <section class="sheet" aria-label="Recent runs">
                <x-ui.empty icon="history" title="Nothing has run yet" line="Runs appear here once the scheduled jobs under Automations have fired at least once." />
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
                @foreach($syncLogs as $log)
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
            @include('partials.channel-pages', ['paginator' => $syncLogs])
        @endif
    </section>
</div>

<div id="wc-tab-guide" class="ch-set__panel" @if($csSection !== 'guide') hidden @endif>
    <x-ui.settings-sheet title="1. Create the Integration in Magento" id="wc-guide-1"
        line="Nothing is installed in Magento. VentaSync talks to Magento's own REST API through an Integration the store issues.">
        <div class="set-sheet__pad">
            <ol class="ch-guide">
                <li>In the Magento Admin, open <span class="mono">System &gt; Integrations</span> and press <span class="mono">Add New Integration</span>.</li>
                <li>Name it <span class="mono">VentaSync</span>. Under <span class="mono">API</span>, set <span class="mono">Resource Access</span> to <span class="mono">Custom</span>, tick Magento's own Catalog, Sales and Stores resources, then save.</li>
                <li>Press <span class="mono">Activate</span>, then <span class="mono">Allow</span>. Magento shows the consumer key, consumer secret, access token and access token secret. Copy all four.</li>
            </ol>
        </div>
    </x-ui.settings-sheet>
    <x-ui.settings-sheet title="2. Connect the store here" id="wc-guide-2">
        <div class="set-sheet__pad">
            <ol class="ch-guide">
                <li>On <span class="mono">Channels</span>, press <span class="mono">Add store</span> on the Magento card: a name for VentaSync and the storefront's address.</li>
                <li>On this store's Connection page, paste the four values, check the store view code, and press <span class="mono">Save connection</span>.</li>
                <li>Press <span class="mono">Check connection</span>. The store answers with its store view and currency.</li>
                <li>Press <span class="mono">Set up store</span>. The store's own categories are read in; a listing picks one of them at any level. Nothing is ever written to the store's categories.</li>
                <li>Under <span class="mono">Status mapping</span>, choose which sales order status each Magento status lands in.</li>
                <li>Under <span class="mono">Automations</span>, turn on Sync Orders, Push Stock, Push Price and Refresh Listing Status.</li>
            </ol>
        </div>
    </x-ui.settings-sheet>
    <x-ui.settings-sheet title="3. Orders" id="wc-guide-3">
        <div class="set-sheet__pad">
            <ol class="ch-guide">
                <li>Sync Orders asks the store for new and changed orders every few minutes. Magento sends no notices of its own.</li>
                <li>Each order becomes a sales order stamped with this store's name, its lines matched to Master Catalog products by SKU, stock adjusted on the statuses the mapping marks as deducting.</li>
                <li>The Orders page mirrors Magento's own: one list, a status filter, and a status change per order or for a selection. Complete ships the order on the store, with the tracking number when you type one, and invoices it.</li>
            </ol>
        </div>
    </x-ui.settings-sheet>
    <x-ui.settings-sheet title="4. Products" id="wc-guide-4">
        <div class="set-sheet__pad">
            <ol class="ch-guide">
                <li>On <span class="mono">Products</span>, press <span class="mono">Add products</span> to bring Master Catalog products onto this store's list, then push them. A push creates the product on the store by SKU, or updates the one already there. A product with variations goes up as a configurable product with one simple product per variation.</li>
                <li>Each listing has its own page: the store category, a price rule, and a name or description for this store only. Saving never changes the Master Catalog product.</li>
                <li>Push Stock keeps stock current on every linked product and Push Price the rule-priced prices. Refresh Listing Status reads back what is enabled, disabled or missing.</li>
            </ol>
        </div>
    </x-ui.settings-sheet>
    <x-ui.settings-sheet title="5. Import and removal" id="wc-guide-5">
        <div class="set-sheet__pad">
            <ol class="ch-guide">
                <li><span class="mono">Import</span> reads the store live and lists the products the Master Catalog does not have. Import creates the real product here, with its variations and images, and links it; Link ties a store product to a Master Catalog product it already is.</li>
                <li>Deleting a Master Catalog product removes it from this store's list only. The product stays on the Magento store: delete it there, or press <span class="mono">Delete from {{ $storeName }}</span> on <span class="mono">Products</span> first.</li>
                <li><span class="mono">Delete this store</span> on the Connection page removes everything the store holds in VentaSync. Sales already imported stay. Nothing on the Magento store itself is deleted.</li>
            </ol>
        </div>
    </x-ui.settings-sheet>
</div>

</div>
</x-channel.settings>
