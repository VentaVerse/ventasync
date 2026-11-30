@extends('layouts.channel')
@section('breadcrumb', 'Settings')
@section('title', 'Magento Settings')

@section('content')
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
@endphp

<div class="cs-page"
     data-channel-settings
     data-store-settings
     data-store-id="{{ $store->id }}"
     data-tab-prefix="wc-tab-"
     data-tab-storage-key="wc-active-tab"
     data-test-url="{{ $canManage ? route('ext.magento.test', ['store' => $store->id]) : '' }}"
     data-channel-label="Magento">

<div class="x-list-head">
    <div>
        <h1 class="x-page-title">Settings</h1>
        <p class="x-page-sub">{{ $storeName }} at <span class="cs-code">{{ $store->host() }}</span></p>
    </div>
    <div class="cs-state">
        @if($store->enabled)
            <x-blotter.badge tone="success">Syncing</x-blotter.badge>
        @else
            <x-blotter.badge tone="neutral">Paused</x-blotter.badge>
        @endif
    </div>
</div>

@unless($canManage)
<div class="cs-readonly">
    <div>
        <strong>You can look, not change.</strong>
        The connection, status mapping and both logs are readable with the Magento view permission. Editing the connection, mapping statuses and clearing logs need the manage tier. The keys are not shown.
    </div>
</div>
@endunless

@if($canManage)
    @include('partials.channel-setup', [
        'channelLabel' => 'Magento',
        'storeName' => $store->store_name ?? '',
        'run' => (bool) session('settings_setup'),
        'steps' => [
            ['label' => 'Categories', 'url' => route('ext.magento.setup_step', ['store' => $store->id, 'step' => 'categories'])],
        ],
    ])
@endif
<div id="wc-tab-connection" class="cs-panel" @if($csSection !== 'connection') hidden @endif>

    @include('partials.channel-connect-flow', ['canManage' => $canManage, 'steps' => $steps])


    <div class="cs-grid">
        <section class="fm-section">
            <div class="fm-section__head">
                <div>
                    <h2 class="fm-section__title">This store</h2>
                    <x-channel.key-source />
                </div>
            </div>

            <form method="POST" action="{{ route('ext.magento.save', ['store' => $store->id]) }}">
                @csrf
                <div class="fm-fields">
                    <x-blotter.field label="Store name" for="wc-store-name" name="store_name" :required="true" wide
                                hint="What this store is called in VentaSync. It is never sent to the store itself.">
                        <x-blotter.input id="wc-store-name" name="store_name" value="{{ $store->store_name }}"
                                    placeholder="e.g. Main store" :disabled="!$canManage" />
                    </x-blotter.field>

                    <x-blotter.field label="Store URL" for="wc-base-url" name="base_url" :required="true" wide
                                hint="The address of the Magento storefront, with no trailing slash.">
                        <x-blotter.input id="wc-base-url" name="base_url" value="{{ $store->base_url }}"
                                    placeholder="https://shop.example.com" :disabled="!$canManage" />
                    </x-blotter.field>

                    <x-blotter.field label="Store view code" for="wc-store-code" name="store_code"
                                hint="Which Magento store view VentaSync reads and pushes to. Most stores have one, called default.">
                        <x-blotter.input id="wc-store-code" name="store_code" value="{{ $store->store_code ?: 'default' }}"
                                    placeholder="default" :disabled="!$canManage" />
                    </x-blotter.field>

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

                    <x-blotter.field label="Warehouse" for="wc-warehouse" name="warehouse_id"
                                hint="Optional. Stock operations for this store read and write that warehouse only.">
                        <x-blotter.input id="wc-warehouse" name="warehouse_id" type="number" min="1"
                                    class="fm-input--num" value="{{ $store->warehouse_id }}"
                                    placeholder="Any" :disabled="!$canManage" />
                    </x-blotter.field>

                    <x-blotter.field label="Pull orders from the last" for="wc-sync-days" name="sync_last_days"
                                hint="A rolling window. It wins over the fixed date below whenever it is set.">
                        <div class="cs-inline">
                            <x-blotter.input id="wc-sync-days" name="sync_last_days" type="number" min="1" max="365"
                                        class="fm-input--num cs-days" value="{{ $store->sync_last_days }}"
                                        placeholder="30" :disabled="!$canManage" />
                            <span class="cs-inline__unit">days</span>
                        </div>
                    </x-blotter.field>

                    <x-blotter.field label="Or from a fixed date" for="wc-sync-from" name="sync_orders_from"
                                hint="Only used when the rolling window above is empty.">
                        <x-blotter.input id="wc-sync-from" name="sync_orders_from" type="date"
                                    value="{{ $store->sync_orders_from ? $store->sync_orders_from->format('Y-m-d') : '' }}"
                                    :disabled="!$canManage" />
                    </x-blotter.field>

                    <div class="fm-field fm-field--wide">
                        <label class="fm-switch">
                            <input type="checkbox" class="fm-switch__input" name="enabled" value="1"
                                   @checked($store->enabled) @disabled(!$canManage)>
                            <span class="fm-switch__track"></span>
                            <span class="fm-switch__text">
                                <span class="fm-switch__label">Syncing</span>
                                <span class="fm-switch__note">Off leaves the store configured but stops every scheduled pull and push.</span>
                            </span>
                        </label>
                    </div>
                </div>

                @if($canManage)
                <div class="cs-actions">
                    <x-blotter.button type="submit" variant="primary">Save connection</x-blotter.button>
                    <span class="cs-actions__note" data-test-result role="status" aria-live="polite"></span>
                </div>
                @endif
            </form>
        </section>

        <section class="fm-section">
            <div class="fm-section__head">
                <h2 class="fm-section__title">What connects here <x-blotter.hint label="About the connection">Magento's own REST API, through an Integration made in the Magento Admin. Every request is signed with its four values. Magento sends no notices of its own, so Sync Orders asks for new and changed orders on a schedule.</x-blotter.hint></h2>
            </div>

            <dl class="cs-facts">
                <div class="cs-fact"><dt>Store</dt><dd>{{ $storeName }}</dd></div>
                <div class="cs-fact"><dt>Address</dt><dd class="cs-fact__mono">{{ $store->base_url }}</dd></div>
                <div class="cs-fact"><dt>Store view</dt><dd class="cs-fact__mono">{{ $store->store_code ?: 'default' }}</dd></div>
                <div class="cs-fact"><dt>Magento</dt><dd class="cs-fact__mono" data-test-fact="magento_version">{{ $store->magento_version ?: 'Not checked yet' }}</dd></div>
                <div class="cs-fact"><dt>Currency</dt><dd class="cs-fact__mono" data-test-fact="currency">{{ $store->currency ?: 'Not checked yet' }}</dd></div>
                <div class="cs-fact"><dt>Connected</dt><dd>{{ $store->connected_at ? $store->connected_at->diffForHumans() : 'Not yet' }}</dd></div>
            </dl>

            @if($canManage && $store->isConnected())
            <div class="cs-actions">
                <form method="POST" action="{{ route('ext.magento.disconnect', ['store' => $store->id]) }}" data-slow-action
                      data-confirm="Disconnect {{ $storeName }}? The keys are forgotten. Groups, links and history stay." data-confirm-verb="Disconnect">
                    @csrf
                    <x-blotter.button type="submit" size="sm" variant="secondary">Disconnect</x-blotter.button>
                </form>
            </div>
            @endif

            @if($canManage)
            <div class="cs-danger">
                <div>
                    <span class="cs-danger__title">Remove this store <x-blotter.hint label="What removal does">Everything this store holds in VentaSync goes with it: listings, links, groups, categories, Magento orders and its logs. Sales already imported stay under its name. Nothing on the Magento store is deleted. There is no undo.</x-blotter.hint></span>
                </div>
                <x-blotter.button type="button" variant="danger" size="sm" data-delete-open>Delete this store</x-blotter.button>
            </div>
            @endif
        </section>
    </div>

    @if($canManage)
    @include('partials.channel-delete-store', [
        'action' => route('ext.magento.stores.destroy', ['store' => $store->id]),
        'storeName' => $store->store_name,
        'channelLabel' => 'Magento',
        'holds' => 'its listings, links, categories, Magento orders and both logs',
    ])
    @endif
</div>

<div id="wc-tab-newlistings" class="cs-panel" @if($csSection !== 'newlistings') hidden @endif>
    @include('channels.settings.new-listings', ['channel' => 'magento'])
</div>

<div id="wc-tab-status" class="cs-panel" @if($csSection !== 'status') hidden @endif>
    <section class="fm-section">
        <div class="fm-section__head">
            <h2 class="fm-section__title">Order status mapping <x-blotter.hint label="About the mapping">Magento starts with nine order statuses. When an order is pulled from {{ $storeName }}, its status becomes the sales order status chosen here. Unmapped statuses keep the raw Magento status.</x-blotter.hint></h2>
        </div>

        <form method="POST" action="{{ route('ext.magento.save_status_map', ['store' => $store->id]) }}">
            @csrf
            <x-blotter.table>
                <x-slot:head>
                    <tr>
                        <th scope="col" class="cs-col-src">Magento status</th>
                        <th scope="col">Sales order status</th>
                    </tr>
                </x-slot:head>
                @foreach(\Extensions\Magento\Models\MagentoOrderStatusMap::STATUSES as $magentoStatus)
                    @php $mapped = (int) ($statusMap[$magentoStatus]->order_status_id ?? 0); @endphp
                    <tr>
                        <td class="cs-col-src" data-label="Magento status">
                            <span class="cs-code">{{ $magentoStatus }}</span>
                        </td>
                        <td data-label="Sales order status">
                            <div class="x-select-wrap cs-map-select">
                                <select class="x-input" name="map[{{ $magentoStatus }}]" aria-label="Sales order status for {{ $magentoStatus }}" @disabled(!$canManage)>
                                    <option value="0" @selected($mapped === 0)>Leave the raw Magento status</option>
                                    @foreach($salesOrderStatuses as $salesStatus)
                                        <option value="{{ $salesStatus->order_status_id }}" @selected($mapped === (int) $salesStatus->order_status_id)>{{ $salesStatus->name }}</option>
                                    @endforeach
                                </select>
                                <x-blotter.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-blotter.table>

            @if($canManage)
            <div class="cs-actions">
                <x-blotter.button type="submit" variant="primary">Save mapping</x-blotter.button>
            </div>
            @endif
        </form>
    </section>
</div>

<div id="wc-tab-automations" class="cs-panel" @if($csSection !== 'automations') hidden @endif>
    <section class="fm-section">
        <div class="fm-section__head">
            <h2 class="fm-section__title">Scheduled jobs</h2>
            <x-blotter.hint label="About the scheduled jobs">How often each Magento sync runs for {{ $storeName }}. Changes take effect the next time the scheduler wakes up.</x-blotter.hint>
        </div>
        @include('partials._automations_tab', ['extension' => 'magento', 'storeId' => $store->id])
    </section>
</div>

<div id="wc-tab-logs" class="cs-panel" @if($csSection !== 'logs') hidden @endif>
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

<div id="wc-tab-sync" class="cs-panel" @if($csSection !== 'sync') hidden @endif>
    <section class="fm-section">
        <div class="fm-section__head">
            <h2 class="fm-section__title">Recording <x-blotter.hint label="About recording">A run that pulled nothing is rarely worth keeping. Only runs that had a problem turns this into an exception list. How long the kept rows survive is set once for every channel in Settings, Website.</x-blotter.hint></h2>
            <div class="fm-section__aside">
                <x-blotter.badge :tone="$syncLevel === 'off' ? 'neutral' : 'success'">{{ $syncLevelLabel }}</x-blotter.badge>
            </div>
        </div>

        @if($canManage)
            <form method="POST" action="{{ route('ext.magento.sync_log_level', ['store' => $store->id]) }}">
                @csrf
                <div class="fm-fields">
                    <x-blotter.field label="What to record" for="wc-sync-level-{{ $store->id }}" name="sync_log_level">
                        <x-blotter.select id="wc-sync-level-{{ $store->id }}" name="sync_log_level">
                            <option value="" @selected($syncLevel === null)>Follow the default</option>
                            @foreach(\App\Support\LogRetention::LEVELS as $value => $label)
                                <option value="{{ $value }}" @selected($syncLevel === $value)>{{ $label }}</option>
                            @endforeach
                        </x-blotter.select>
                    </x-blotter.field>
                </div>
                <div class="cs-actions">
                    <x-blotter.button type="submit" variant="primary">Save</x-blotter.button>
                </div>
            </form>
        @endif
    </section>

    <section class="fm-section">
        <div class="fm-section__head">
            <h2 class="fm-section__title">Recent runs</h2>
            @if($syncLogCount > 0 && $canManage)
            <div class="fm-section__aside">
                <span class="x-cell-muted">{{ number_format($syncLogCount) }} {{ Str::plural('run', $syncLogCount) }} recorded</span>
                <form method="POST" action="{{ route('ext.magento.clear_sync_logs', ['store' => $store->id]) }}"
                      data-confirm="Delete every recorded sync run for {{ $storeName }}? This cannot be undone."
                      data-busy="Deleting the sync log">
                    @csrf
                    <x-blotter.button type="submit" variant="danger" size="sm">Delete all</x-blotter.button>
                </form>
            </div>
            @endif
        </div>

        @if($syncLogs->total() === 0)
            <x-blotter.empty title="Nothing has run yet"
                        description="Runs appear here once the scheduled jobs under Automations have fired at least once." />
        @else
            <x-blotter.table>
                <x-slot:head>
                    <tr>
                        <th scope="col" class="cs-col-when">When</th>
                        <th scope="col" class="cs-col-entity">What</th>
                        <th scope="col" class="cs-col-dir">Direction</th>
                        <th scope="col" class="cs-col-status">Result</th>
                        <th scope="col" class="cs-col-count x-td-num">Seen</th>
                        <th scope="col" class="cs-col-count x-td-num">Added</th>
                        <th scope="col" class="cs-col-count x-td-num">Changed</th>
                        <th scope="col" class="cs-col-count x-td-num">Failed</th>
                        <th scope="col">Error</th>
                    </tr>
                </x-slot:head>
                @foreach($syncLogs as $log)
                    <tr>
                        <td class="cs-col-when" data-label="When">{{ ($log->started_at ?? $log->created_at)->format('M d, H:i') }}</td>
                        <td class="cs-col-entity" data-label="What">{{ ucfirst((string) $log->entity_type) }}</td>
                        <td class="cs-col-dir" data-label="Direction">{{ $log->direction === 'pull' ? 'Pulled in' : 'Pushed out' }}</td>
                        <td class="cs-col-status" data-label="Result">
                            @if($log->status === 'completed')
                                <x-blotter.badge tone="success">Completed</x-blotter.badge>
                            @elseif($log->status === 'failed')
                                <x-blotter.badge tone="danger">Failed</x-blotter.badge>
                            @else
                                <span class="x-cell-muted">{{ ucfirst((string) $log->status) }}</span>
                            @endif
                        </td>
                        <td class="cs-col-count x-td-num" data-label="Seen"><span class="x-num">{{ number_format((int) $log->records_processed) }}</span></td>
                        <td class="cs-col-count x-td-num" data-label="Added"><span class="x-num">{{ number_format((int) $log->records_created) }}</span></td>
                        <td class="cs-col-count x-td-num" data-label="Changed"><span class="x-num">{{ number_format((int) $log->records_updated) }}</span></td>
                        <td class="cs-col-count x-td-num" data-label="Failed">
                            @if((int) $log->records_failed > 0)
                                <span class="x-num cs-fail">{{ number_format((int) $log->records_failed) }}</span>
                            @else
                                <span class="x-num">0</span>
                            @endif
                        </td>
                        <td data-label="Error">
                            @if($log->error_message)
                                <span class="cc-err">{{ \Illuminate\Support\Str::limit($log->error_message, 120) }}</span>
                            @else
                                <span class="x-cell-muted">None</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-blotter.table>
            <x-blotter.pager :paginator="$syncLogs" />
        @endif
    </section>
</div>

<div id="wc-tab-guide" class="cs-panel" @if($csSection !== 'guide') hidden @endif>
    <div class="cs-grid">
        <section class="fm-section">
            <div class="fm-section__head"><h2 class="fm-section__title">1. Create the Integration in Magento</h2></div>
            <p class="fm-section__note">Nothing is installed in Magento. VentaSync talks to Magento's own REST API through an Integration the store issues.</p>
            <ol class="cs-guide">
                <li>In the Magento Admin, open <span class="cs-code">System &gt; Integrations</span> and press <span class="cs-code">Add New Integration</span>.</li>
                <li>Name it <span class="cs-code">VentaSync</span>. Under <span class="cs-code">API</span>, set <span class="cs-code">Resource Access</span> to <span class="cs-code">Custom</span>, tick Magento's own Catalog, Sales and Stores resources, then save.</li>
                <li>Press <span class="cs-code">Activate</span>, then <span class="cs-code">Allow</span>. Magento shows the consumer key, consumer secret, access token and access token secret. Copy all four.</li>
            </ol>
        </section>
        <section class="fm-section">
            <div class="fm-section__head"><h2 class="fm-section__title">2. Connect the store here</h2></div>
            <ol class="cs-guide">
                <li>On <span class="cs-code">Channels</span>, press <span class="cs-code">Add store</span> on the Magento card: a name for VentaSync and the storefront's address.</li>
                <li>On this store's Connection page, paste the four values, check the store view code, and press <span class="cs-code">Save connection</span>.</li>
                <li>Press <span class="cs-code">Check connection</span>. The store answers with its store view and currency.</li>
                <li>Press <span class="cs-code">Set up store</span>. The store's own categories are read in; a listing picks one of them at any level. Nothing is ever written to the store's categories.</li>
                <li>Under <span class="cs-code">Status mapping</span>, choose which sales order status each Magento status lands in.</li>
                <li>Under <span class="cs-code">Automations</span>, turn on Sync Orders, Push Stock, Push Price and Refresh Listing Status.</li>
            </ol>
        </section>
        <section class="fm-section">
            <div class="fm-section__head"><h2 class="fm-section__title">3. Orders</h2></div>
            <ol class="cs-guide">
                <li>Sync Orders asks the store for new and changed orders every few minutes. Magento sends no notices of its own.</li>
                <li>Each order becomes a sales order stamped with this store's name, its lines matched to Master Catalog products by SKU, stock adjusted on the statuses the mapping marks as deducting.</li>
                <li>The Orders page mirrors Magento's own: one list, a status filter, and a status change per order or for a selection. Complete ships the order on the store, with the tracking number when you type one, and invoices it.</li>
            </ol>
        </section>
        <section class="fm-section">
            <div class="fm-section__head"><h2 class="fm-section__title">4. Products</h2></div>
            <ol class="cs-guide">
                <li>On <span class="cs-code">Products</span>, press <span class="cs-code">Add products</span> to bring Master Catalog products onto this store's list, then push them. A push creates the product on the store by SKU, or updates the one already there. A product with variations goes up as a configurable product with one simple product per variation.</li>
                <li>Each listing has its own page: the store category, a price rule, and a name or description for this store only. Saving never changes the Master Catalog product.</li>
                <li>Push Stock keeps stock current on every linked product and Push Price the rule-priced prices. Refresh Listing Status reads back what is enabled, disabled or missing.</li>
            </ol>
        </section>
        <section class="fm-section">
            <div class="fm-section__head"><h2 class="fm-section__title">5. Import and removal</h2></div>
            <ol class="cs-guide">
                <li><span class="cs-code">Import</span> reads the store live and lists the products the Master Catalog does not have. Import creates the real product here, with its variations and images, and links it; Link ties a store product to a Master Catalog product it already is.</li>
                <li>Deleting a Master Catalog product removes it from this store's list only. The product stays on the Magento store: delete it there, or press <span class="cs-code">Delete from {{ $storeName }}</span> on <span class="cs-code">Products</span> first.</li>
                <li><span class="cs-code">Delete this store</span> on the Connection page removes everything the store holds in VentaSync. Sales already imported stay. Nothing on the Magento store itself is deleted.</li>
            </ol>
        </section>
    </div>
</div>

</div>
@endsection
