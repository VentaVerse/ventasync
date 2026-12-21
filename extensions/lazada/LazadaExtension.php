<?php

namespace Extensions\Lazada;

use App\Extensions\ExtensionProvider;
use App\Channels\Contracts\CredentialRevealer;
use App\Channels\Concerns\RevealsCredentials;
use App\Channels\Contracts\DashboardContributor;
use App\Channels\Contracts\LayoutBannerContributor;
use App\Channels\Contracts\ListingStateSource;
use App\Channels\Contracts\ChannelOptionsProvider;
use App\Channels\Contracts\MobileMarketplaceProvider;
use App\Channels\Contracts\OrderFeesContributor;
use App\Channels\Contracts\OrderImagesContributor;
use App\Channels\Contracts\SkuResolver;
use App\Channels\Contracts\SkuSyncContributor;
use Illuminate\Http\Request;
use App\Models\Catalog\Order;
use App\Channels\Dto\RecentOrder;
use App\Channels\Dto\TopProduct;
use App\Channels\ChannelCard;
use App\Channels\ChannelProvider;
use App\Channels\ChannelRegistry;
use App\Channels\MenuItem;
use App\Channels\OrderTab;
use Extensions\Lazada\Models\LazadaApiLog;
use Extensions\Lazada\Models\LazadaOrder;
use Extensions\Lazada\Models\LazadaListing;
use Extensions\Lazada\Models\LazadaListingVariation;
use Extensions\Lazada\Models\LazadaStore;
use Extensions\Lazada\Services\Lazada\LazadaClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class LazadaExtension extends ExtensionProvider implements ChannelProvider, SkuResolver, SkuSyncContributor, DashboardContributor, OrderImagesContributor, OrderFeesContributor, \App\Channels\Contracts\ChannelFeeSource, MobileMarketplaceProvider, \App\Channels\Contracts\MobileFulfillmentProvider, LayoutBannerContributor, ChannelOptionsProvider, CredentialRevealer, ListingStateSource, \App\Channels\Contracts\StoreOptionsProvider, \App\Channels\Contracts\ProductRemover, \App\Channels\Contracts\VariationForgetter, \App\Channels\Contracts\VariationChangeListener, \App\Channels\Contracts\ChannelOrderRefRenderer, \App\Channels\Contracts\SaleLinesSource, \App\Channels\Listings\ProvidesListingFields, \App\Channels\Contracts\WebhookReceiver
{
    private const MOBILE_TAB_STATUS_MAP = [
        'UNPAID'              => ['unpaid'],
        'PENDING'             => ['pending', 'repacked', 'packed', 'ready_to_ship'],
        'SHIPPING'            => ['shipped'],
        'DELIVERED_COMPLETED' => ['delivered'],
        'CANCELLED'           => ['canceled', 'cancelled'],
        'RETURN'              => ['returned'],
    ];

    private const MOBILE_PENDING_SUB_MAP = [
        'to_pack'     => ['pending', 'repacked'],
        'to_arrange'  => ['packed'],
        'to_handover' => ['ready_to_ship'],
    ];

    protected string $id = 'lazada';

    public function register(): void
    {
        parent::register();

        \App\Channels\Listings\ListingPictureReferences::register($this->app, 'ch_lazada_listings', ['image_order', 'image_off'], 'Lazada listings');
    }

    public static function listingFields(int $storeId): \App\Channels\Listings\Bulk\ListingFields
    {
        return new \Extensions\Lazada\Services\Lazada\LazadaListingFields($storeId);
    }

    public static function storeModel(): string
    {
        return \Extensions\Lazada\Models\LazadaStore::class;
    }

    private const ORDER_PUSH_TYPES = ['order_status', 'order_package', 'return_update'];

    public function webhookChannel(): string
    {
        return 'lazada';
    }

    // Lazada signs a push with HMAC-SHA256(app key + raw body, app secret), lower-case hex, in the Authorization header.
    public function verifyWebhook(Request $request): bool
    {
        $received = strtolower(trim((string) $request->header('Authorization', '')));
        if ($received === '') {
            return false;
        }

        $body = (string) $request->getContent();
        $tried = [];
        foreach (LazadaStore::query()->orderBy('id')->get() as $store) {
            $setting = $store->decrypted();
            foreach ([[$setting->app_key ?? null, $setting->app_secret ?? null], [$setting->sandbox_app_key ?? null, $setting->sandbox_app_secret ?? null]] as [$key, $secret]) {
                if (! is_string($key) || $key === '' || ! is_string($secret) || $secret === '' || isset($tried[$key . '|' . $secret])) {
                    continue;
                }
                $tried[$key . '|' . $secret] = true;
                if (hash_equals(hash_hmac('sha256', $key . $body, $secret), $received)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function webhookStore(array $payload): ?LazadaStore
    {
        $sellerId = trim((string) ($payload['seller_id'] ?? ''));
        if (! preg_match('/^[0-9]+$/', $sellerId)) {
            return null;
        }

        $stores = LazadaStore::query()->where('seller_id', $sellerId)->orderBy('id')->get();
        $site = str_replace('-', '_', strtolower(trim((string) ($payload['site'] ?? ''))));
        if ($stores->count() > 1 && str_starts_with($site, 'lazada_')) {
            $region = substr($site, 7);

            return $stores->first(fn ($s) => strtolower((string) $s->region) === $region) ?? $stores->first();
        }

        return $stores->first();
    }

    public function webhookEventType(array $payload): ?string
    {
        $type = isset($payload['message_type']) && is_numeric($payload['message_type']) ? (int) $payload['message_type'] : null;
        $data = (array) ($payload['data'] ?? []);

        return match (true) {
            $type === 0 && isset($data['trade_order_id']) => 'order_status',
            $type === 14 && isset($data['trade_order_id']) => 'order_package',
            $type === 10 && isset($data['trade_order_id']) => 'return_update',
            $type !== null => 'type_' . $type,
            default => null,
        };
    }

    public function handleWebhookEvent(\App\Models\ChannelWebhookEvent $event): string
    {
        if (! in_array($event->event_type, self::ORDER_PUSH_TYPES, true)) {
            return 'stored; no handler for ' . ($event->event_type ?? 'this shape') . ' yet';
        }

        $payload = (array) $event->payload;
        $data = (array) ($payload['data'] ?? []);
        $orderId = trim((string) ($data['trade_order_id'] ?? ''));
        $status = trim((string) ($data['order_status'] ?? $data['status'] ?? $data['reverse_status'] ?? ''));
        $said = $status !== '' ? $status : 'an update';
        $what = 'order ' . $orderId;
        $later = "{$what} moved to {$said} on Lazada; the next order sync applies it (stock rides that path)";

        if (! preg_match('/^[0-9]+$/', $orderId)) {
            return 'order push without an order number; nothing applied';
        }

        $store = $this->webhookStore($payload);
        if (! $store) {
            return $later . '. No store here has seller ' . trim((string) ($payload['seller_id'] ?? '')) . ' yet';
        }
        if (! $store->apply_order_pushes) {
            return $later;
        }

        $setting = $store->decrypted();
        $creds = LazadaStore::activeCredentials($setting);
        if (! $setting->region || ! $creds['app_key'] || ! $creds['app_secret'] || ! $creds['access_token']) {
            return "{$what}: the store is not connected to Lazada; the next sync applies it";
        }
        if (! empty($setting->expires_at) && strtotime((string) $setting->expires_at) <= time()) {
            return "{$what}: the store's Lazada access has expired; the next sync applies it";
        }
        if ($paused = \Illuminate\Support\Facades\Cache::get('lazada_sync_paused')) {
            return "{$what}: Lazada sync is paused after an error ({$paused}); the next sync applies it";
        }

        // Lazada sends one push per order line; one read of the order covers them all.
        $done = 'lazada_push_applied:' . $store->id . ':' . $orderId . ':' . $event->event_type . ':' . strtolower($status);
        if (\Illuminate\Support\Facades\Cache::has($done)) {
            return "{$what} ({$said}) was read from Lazada a moment ago for the same change";
        }

        $lock = \Illuminate\Support\Facades\Cache::lock('lazada_push_order:' . $store->id . ':' . $orderId, 120);
        if (! $lock->get()) {
            return "{$what} ({$said}) was being written by another push; left to it";
        }

        try {
            $r = app(\Extensions\Lazada\Commands\LazadaSyncOrders::class)->ingestOrder($store, $orderId);
        } finally {
            $lock->release();
        }

        if ($r['outcome'] === 'failed' || $r['outcome'] === 'missing') {
            return 'failed: ' . ($r['message'] !== '' ? $r['message'] : 'Lazada did not return ' . $what);
        }

        \Illuminate\Support\Facades\Cache::put($done, 1, 20);
        $tail = $event->event_type === 'return_update' ? '; the return itself arrives with the next return sync' : '';

        return $r['outcome'] === 'created'
            ? "{$what} ({$said}) brought in from Lazada{$tail}"
            : "{$what} ({$said}) updated from Lazada{$tail}";
    }

    private function applyPushNow(int $eventId): void
    {
        try {
            $event = \App\Models\ChannelWebhookEvent::query()->find($eventId);
            if (! $event || $event->processed_at !== null) {
                return;
            }
            if (! $this->webhookStore((array) $event->payload)?->apply_order_pushes) {
                return;
            }

            $outcome = $this->handleWebhookEvent($event);
            if (str_starts_with($outcome, 'failed:')) {
                return;
            }

            \App\Models\ChannelWebhookEvent::query()
                ->whereKey($eventId)
                ->whereNull('processed_at')
                ->update(['processed_at' => now(), 'outcome' => mb_substr($outcome . ' (on arrival)', 0, 255)]);
        } catch (\Throwable $e) {
            Log::warning('Lazada push could not be applied on arrival; webhooks:process will', ['event' => $eventId, 'error' => $e->getMessage()]);
        }
    }

    public function boot(): void
    {
        parent::boot();

        LazadaStore::syncUrlDefault();

        \App\Models\ChannelWebhookEvent::created(function (\App\Models\ChannelWebhookEvent $event) {
            if ($event->channel === 'lazada' && $event->signature_ok && in_array($event->event_type, self::ORDER_PUSH_TYPES, true)
                && $this->webhookStore((array) $event->payload)?->apply_order_pushes) {
                $this->app->terminating(fn () => $this->applyPushNow((int) $event->id));
            }
        });

        $this->commands([
            \Extensions\Lazada\Commands\LazadaPushStock::class,
            \Extensions\Lazada\Commands\LazadaPushPrice::class,
            \Extensions\Lazada\Commands\LazadaRefreshListingStatus::class,
            \Extensions\Lazada\Commands\LazadaRefreshToken::class,
            \Extensions\Lazada\Commands\LazadaSyncOrders::class,
            \Extensions\Lazada\Commands\LazadaSyncPayouts::class,
            \Extensions\Lazada\Commands\LazadaSyncReviews::class,
        ]);

        $this->app->make(ChannelRegistry::class)->register($this);

        $this->app->make(\App\Services\Payouts\PayoutRegistry::class)->register(new \App\Services\Payouts\PayoutChannel(
            id: 'lazada',
            name: 'Lazada',
            accent: '#0F146D',
            attention: \Extensions\Lazada\Services\Lazada\LazadaPayoutSync::attention(),
            stores: fn () => \Extensions\Lazada\Models\LazadaStore::enabledStores(),
            readBalance: fn (object $store) => app(\Extensions\Lazada\Services\Lazada\LazadaBalance::class)->read($store),
            pageRoute: 'ext.lazada.dashboard',
        ));
    }

    public function forgetVariations(int $productId, array $skus): void
    {
        \Extensions\Lazada\Services\Lazada\LazadaVariationForgetter::forget($productId, $skus);
    }

    public function variationSkuRenamed(int $productId, string $oldSku, string $newSku): void
    {
        \Extensions\Lazada\Models\LazadaListingVariation::query()
            ->whereIn('lazada_listing_id', \Extensions\Lazada\Models\LazadaListing::query()->withoutGlobalScopes()->where('product_id', $productId)->select('id'))
            ->where('seller_sku', $oldSku)
            ->update(['seller_sku' => $newSku]);
    }

    public function variationValuesDeleted(int $productId, array $productVariationValueIds): void
    {
        \Extensions\Lazada\Models\LazadaListingVariation::query()
            ->whereIn('product_variation_value_id', $productVariationValueIds)
            ->update(['product_variation_value_id' => null]);
    }


    public function channelCards(): array
    {
        $stores = [];
        foreach ($this->allStores() as $store) {
            $p = ['store' => (int) $store->id];
            $stores[] = new \App\Channels\StoreLink(
                id: $this->id . ':' . $store->id,
                label: $store->store_name ?: ('Store #' . $store->id),
                menu: [
                    new MenuItem('Orders', 'ext.lazada.orders.index', 'view_lazada/order', null, $p + ['tab' => 'TO_SHIP'], 'Sell'),
                    new MenuItem('Returns', 'ext.lazada.orders.returns', 'view_lazada/order', null, $p, 'Sell'),
                    new MenuItem('Vouchers', 'ext.lazada.vouchers.index', 'view_lazada/voucher', null, $p, 'Sell'),
                    new MenuItem('Products', 'ext.lazada.products.index', 'view_lazada/product', null, $p, 'Catalog'),
                    new MenuItem('Description Templates', 'ext.lazada.description-templates.index', 'view_lazada/description_template', null, $p, 'Catalog'),
                    new MenuItem('Watermarks', 'ext.lazada.watermarks.index', 'view_lazada/watermark_template', null, $p, 'Catalog'),
                    new MenuItem('Categories', 'ext.lazada.categories.index', 'view_lazada/category', null, $p, 'Catalog'),
                    new MenuItem('Brands', 'ext.lazada.brands.index', 'view_lazada/brand', null, $p, 'Catalog'),
                    new MenuItem('Import', 'ext.lazada.products.import', 'view_lazada/product', null, $p, 'Catalog'),
                    new MenuItem('Settings', 'ext.lazada.index', 'view_lazada/settings', null, $p, 'Channel', children: [
                        ['label' => 'Connection', 'section' => 'connection'],
                        ['label' => 'New listings', 'section' => 'newlistings'],
                        ['label' => 'Status mapping', 'section' => 'status'],
                        ['label' => 'API explorer', 'section' => 'explorer', 'permission' => 'manage_lazada/settings'],
                        ['label' => 'API log', 'section' => 'logs'],
                        ['label' => 'Automations', 'section' => 'automations', 'permission' => 'manage_lazada/settings'],
                    ]),
                ],
                status: $store->enabled ? 'active' : 'setup_pending',
            );
        }

        return [
            new ChannelCard(
                id: $this->id,
                name: 'Lazada',
                icon: 'lazada',
                accent: '#0f146d',
                permission: 'view_lazada/dashboard',
                menu: [],
                stores: $stores,
                addStore: new \App\Channels\AddStoreAction(
                    route: 'ext.lazada.stores.store',
                    permission: 'manage_lazada/settings',
                    label: 'Add store',
                ),
            ),
        ];
    }

    protected function allStores(): iterable
    {
        try {
            if (! Schema::hasTable('ch_lazada_stores')) {
                return [];
            }

            return LazadaStore::query()->orderBy('id')->get();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function orderTabs(): array
    {
        if (! Schema::hasTable('ch_lazada_stores')) {
            return [];
        }
        $stores = LazadaStore::query()->where('enabled', true)->orderBy('id')->get(['id', 'store_name']);

        return $stores->map(fn ($store) => $this->buildOrderTab(
            (int) $store->id,
            \App\Support\StoreLabel::of('Lazada', $store->store_name ?: ('Store #' . $store->id))
        ))->all();
    }

    private function buildOrderTab(int $storeId, string $label): OrderTab
    {
        $lazadaStatusCount = function (array $statuses) use ($storeId): int {
            if (!Schema::hasTable('ch_lazada_orders')) {
                return 0;
            }

            return LazadaOrder::query()->where('store_id', $storeId)->whereIn('status', $statuses)->count();
        };


        return
            new OrderTab(
                id: $this->id . ':' . $storeId,
                label: $label,
                icon: 'lazada',
                accent: '#0f146d',
                routeName: 'ext.lazada.orders.index',
                permission: 'view_lazada/order',
                routeParams: ['store' => $storeId, 'tab' => 'TO_SHIP'],
                unprocessedCounter: function () use ($storeId) {
                    if (!Schema::hasTable('ch_lazada_orders')) {
                        return 0;
                    }
                    return LazadaOrder::query()
                        ->where('store_id', $storeId)
                        ->whereIn('status', ['pending', 'repacked', 'packed', 'ready_to_ship'])
                        ->count();
                },
                stages: [
                    ['key' => 'to_pack', 'label' => 'to pack', 'counter' => fn () => $lazadaStatusCount(['pending', 'repacked'])],
                    ['key' => 'to_arrange', 'label' => 'to arrange', 'counter' => fn () => $lazadaStatusCount(['packed'])],
                    ['key' => 'to_handover', 'label' => 'to handover', 'counter' => fn () => $lazadaStatusCount(['ready_to_ship'])],
                ],
                dailyOrdersCounter: function () use ($storeId) {
                    if (!Schema::hasTable('ch_lazada_orders')) {
                        return 0;
                    }
                    return LazadaOrder::query()
                        ->where('store_id', $storeId)
                        ->where('order_created_at', '>=', now()->startOfDay())
                        ->count();
                },
                dailyRevenueCounter: function () use ($storeId) {
                    if (!Schema::hasTable('ch_lazada_orders') || !Schema::hasTable('ch_lazada_order_products')) {
                        return 0.0;
                    }
                    return (float) DB::table('ch_lazada_order_products as p')
                        ->join('ch_lazada_orders as o', 'o.id', '=', 'p.lazada_order_id')
                        ->where('o.store_id', $storeId)
                        ->where('o.order_created_at', '>=', now()->startOfDay())
                        ->sum(DB::raw('p.quantity * COALESCE(p.paid_price, p.item_price)'));
                },
                topProductsCallback: function (int $limit) use ($storeId) {
                    if (!Schema::hasTable('ch_lazada_orders') || !Schema::hasTable('ch_lazada_order_products')) {
                        return [];
                    }
                    return DB::table('ch_lazada_order_products as p')
                        ->join('ch_lazada_orders as o', 'o.id', '=', 'p.lazada_order_id')
                        ->where('o.store_id', $storeId)
                        ->where('o.order_created_at', '>=', now()->startOfDay())
                        ->whereNotNull('p.sku')
                        ->where('p.sku', '!=', '')
                        ->groupBy('p.sku')
                        ->orderByDesc('qty_sold')->orderByDesc('revenue')->orderBy('name')
                        ->limit($limit)
                        ->select(
                            'p.sku',
                            DB::raw('MAX(p.name) as name'),
                            DB::raw('MAX(p.image) as image'),
                            DB::raw('SUM(p.quantity) as qty_sold'),
                            DB::raw('MAX(p.variation) as variation'),
                            DB::raw('SUM(p.quantity * COALESCE(p.paid_price, p.item_price)) as revenue'),
                        )
                        ->get()
                        ->map(fn ($r) => new TopProduct(
                            sku: (string) $r->sku,
                            name: (string) ($r->name ?? $r->sku),
                            imageUrl: $r->image ?: null,
                            qtySold: (int) $r->qty_sold,
                            revenue: (float) $r->revenue,
                            variation: trim((string) ($r->variation ?? '')) ?: null,
                        ))->all();
                },
                recentOrdersCallback: function (int $limit) use ($storeId) {
                    if (!Schema::hasTable('ch_lazada_orders')) {
                        return [];
                    }
                    $orders = LazadaOrder::query()
                        ->where('store_id', $storeId)
                        ->orderByDesc('order_created_at')
                        ->limit($limit)
                        ->get(['id', 'order_id', 'status', 'order_created_at']);

                    $totals = DB::table('ch_lazada_order_products')
                        ->whereIn('lazada_order_id', $orders->pluck('id'))
                        ->select('lazada_order_id', DB::raw('SUM(quantity * COALESCE(paid_price, item_price)) as total'))
                        ->groupBy('lazada_order_id')
                        ->pluck('total', 'lazada_order_id');

                    return $orders->map(fn ($o) => new RecentOrder(
                        reference: (string) $o->order_id,
                        customerName: null,
                        total: (float) ($totals[$o->id] ?? 0),
                        statusLabel: (string) $o->status,
                        orderedAt: $o->order_created_at,
                        url: route('ext.lazada.orders.show', $o->order_id),
                    ))->all();
                },
            );
    }

    public function resolveCatalogProduct(string $sku): ?array
    {
        if ($sku === '' || !Schema::hasTable('ch_lazada_listing_variations')) {
            return null;
        }

        $variant = LazadaListingVariation::where('seller_sku', $sku)->first();
        if (!$variant) {
            return null;
        }

        $lazadaProduct = LazadaListing::where('id', $variant->lazada_listing_id)->first();
        if (!$lazadaProduct || !$lazadaProduct->product_id) {
            return null;
        }

        return [
            'product_id' => (int) $lazadaProduct->product_id,
            'product_variation_value_id' => $variant->product_variation_value_id ?: null,
        ];
    }

    public function pushSkuChanges(int $productId, array $skuChanges): ?string
    {
        $listing = LazadaListing::where('product_id', $productId)->first();
        if (!$listing) {
            return null;
        }

        $results = [];

        if (!empty($skuChanges['product_sku'])) {
            $old = $skuChanges['product_sku']['old'];
            $new = $skuChanges['product_sku']['new'];

            $updated = LazadaListingVariation::where('lazada_listing_id', $listing->id)
                ->where('seller_sku', $old)
                ->update(['seller_sku' => $new]);

            if ($updated > 0) {
                $results[] = "seller_sku updated ({$old} -> {$new})";
            }

            if (!empty($listing->lazada_item_id)) {
                $apiResult = $this->lazadaUpdateSellerSku($listing, $old, $new);
                if ($apiResult) {
                    $results[] = $apiResult;
                    \Extensions\Lazada\Services\Lazada\LazadaListingStates::on((int) ($listing->store_id ?? 0))
                        ->recordOutcome((int) $listing->product_id, $apiResult === 'API OK' ? null
                            : 'SKU change: ' . (str_starts_with($apiResult, 'API: ') ? substr($apiResult, 5) : 'Lazada did not answer.'));
                }
            }
        }

        if (!empty($skuChanges['variation_skus'])) {
            foreach ($skuChanges['variation_skus'] as $povId => $change) {
                $old = $change['old'];
                $new = $change['new'];

                $variant = LazadaListingVariation::where('lazada_listing_id', $listing->id)
                    ->where('seller_sku', $old)
                    ->first();

                if ($variant) {
                    $variant->seller_sku = $new;
                    $variant->save();
                    $results[] = "variant SKU ({$old} -> {$new})";
                }
            }
        }

        try {
            if (! ($listing->last_sync_ok !== null && ! $listing->last_sync_ok)) {
                $listing->update([
                    'last_synced_at' => now(),
                    'last_sync_action' => 'sku_sync',
                    'last_sync_ok' => true,
                ]);
            }
        } catch (\Throwable) {
        }

        return empty($results) ? null : 'Lazada: ' . implode('; ', $results);
    }

    private function lazadaUpdateSellerSku(LazadaListing $listing, string $oldSku, string $newSku): ?string
    {
        $store = LazadaStore::defaultStore()?->decrypted();
        $creds = LazadaStore::activeCredentials($store);
        if (!$store || !$creds['access_token'] || !$creds['app_key']) {
            return null;
        }

        try {
            $client = new LazadaClient();
            $apiPath = '/product/update';

            $itemId = htmlspecialchars((string) $listing->lazada_item_id, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $newSkuEsc = htmlspecialchars($newSku, ENT_XML1 | ENT_QUOTES, 'UTF-8');

            $payloadXml = '<Request><Product>'
                . '<ItemId>' . $itemId . '</ItemId>'
                . '<Skus><Sku>'
                . '<SellerSku>' . $newSkuEsc . '</SellerSku>'
                . '</Sku></Skus>'
                . '</Product></Request>';

            $params = [
                'app_key'      => (string) $creds['app_key'],
                'sign_method'  => 'sha256',
                'timestamp'    => (string) round(microtime(true) * 1000),
                'access_token' => (string) $creds['access_token'],
                'payload'      => $payloadXml,
            ];
            $params['sign'] = $client->sign($apiPath, $params, (string) $creds['app_secret']);

            $result = $client->post((string) $store->region, $apiPath, $params);

            LazadaApiLog::safeCreate([
                'pack'            => 'lazada.product.update.sku_sync',
                'method'          => 'POST',
                'api_path'        => $apiPath,
                'auth_required'   => true,
                'request_params'  => $params,
                'response_status' => (int) ($result['status'] ?? 0),
                'ok'              => (bool) ($result['ok'] ?? false),
                'response_body'   => $result['body'] ?? null,
                'user_id'         => auth()->id(),
            ]);

            $body = $result['body'] ?? [];
            $code = is_array($body) ? ($body['code'] ?? null) : null;

            if (($result['ok'] ?? false) && ($code === '0' || $code === 0 || $code === null)) {
                return 'API OK';
            }

            $msg = is_array($body) ? ($body['message'] ?? 'API error') : 'API error';
            Log::info('Lazada SellerSku update response', ['code' => $code, 'message' => $msg]);
            return 'API: ' . $msg;
        } catch (\Throwable $e) {
            Log::warning('Lazada SellerSku update failed', ['error' => $e->getMessage()]);
            return 'API error';
        }
    }

    public function dashboardData(): array
    {
        $data = [
            'lazadaProducts' => 0,
            'lazadaPending' => 0,
            'lazadaSyncStatus' => null,
        ];

        if (Schema::hasTable('ch_lazada_listings')) {
            $data['lazadaProducts'] = (int) DB::table('ch_lazada_listings')->count();
        }

        if (Schema::hasTable('ch_lazada_orders')) {
            $data['lazadaPending'] = (int) DB::table('ch_lazada_orders')
                ->whereIn('status', ['pending', 'repacked', 'packed', 'ready_to_ship'])
                ->count();
        }

        if (Schema::hasTable('ch_lazada_stores')) {
            $lzSetting = LazadaStore::defaultStore();
            if ($lzSetting) {
                $flags = null;
                $attention = 0;
                try {
                    $sum = app(\Extensions\Lazada\Services\Lazada\LazadaListingStates::class)->summary();
                    $attention = (int) $sum['attention'];
                    $flags = \App\Channels\Listings\ListingTrouble::figures($sum, fn (string $bucket) => route('ext.lazada.products.index', ['store' => $lzSetting->id, 'state' => $bucket]));
                } catch (\Throwable) {
                }

                $data['lazadaSyncStatus'] = (object) [
                    'order_sync_at' => $lzSetting->last_order_sync_at,
                    'push_stock_at' => $lzSetting->last_stock_push_at,
                    'return_sync_at' => $lzSetting->last_return_sync_at,
                    'expires_at'    => $lzSetting->expires_at,
                    'listing_flags' => $flags,
                    'listing_attention' => $attention,
                ];
            }
        }


        $data += $this->perStoreDashboardFigures();

        return $data;
    }

    private function perStoreDashboardFigures(): array
    {
        $pending = [];
        $statuses = [];
        if (! Schema::hasTable('ch_lazada_stores')) {
            return ['channelPending' => $pending, 'channelSyncStatuses' => $statuses];
        }

        foreach (LazadaStore::query()->orderBy('id')->get() as $store) {
            $key = \App\Support\StoreKey::of('lazada', (int) $store->id);
            if (Schema::hasTable('ch_lazada_orders')) {
                $pending[$key] = (int) DB::table('ch_lazada_orders')
                    ->where('store_id', $store->id)
                    ->whereIn('status', ['pending', 'repacked', 'packed', 'ready_to_ship'])
                    ->count();
            }
            $flags = null;
            $attention = 0;
            $previous = app()->bound('lazada.route-store') ? app('lazada.route-store') : null;
            try {
                app()->instance('lazada.route-store', $store);
                $sum = app(\Extensions\Lazada\Services\Lazada\LazadaListingStates::class)->summary();
                $attention = (int) $sum['attention'];
                $flags = \App\Channels\Listings\ListingTrouble::figures($sum, fn (string $bucket) => route('ext.lazada.products.index', ['store' => $store->id, 'state' => $bucket]));
            } catch (\Throwable) {
            } finally {
                if ($previous !== null) {
                    app()->instance('lazada.route-store', $previous);
                } else {
                    app()->forgetInstance('lazada.route-store');
                }
            }

            $statuses[$key] = (object) [
                'order_sync_at' => $store->last_order_sync_at,
                'push_stock_at' => $store->last_stock_push_at,
                'return_sync_at' => $store->last_return_sync_at ?? null,
                'expires_at' => $store->expires_at,
                'listing_flags' => $flags,
                'listing_attention' => $attention,
            ];
        }

        return ['channelPending' => $pending, 'channelSyncStatuses' => $statuses];
    }

    public function imagesForSalesOrders(array $salesOrderIds): array
    {
        if (empty($salesOrderIds) || !Schema::hasTable('ch_lazada_orders')) {
            return [];
        }

        $lazadaOrders = LazadaOrder::whereIn('sales_order_id', $salesOrderIds)
            ->with('products')
            ->get()
            ->keyBy('sales_order_id');

        if ($lazadaOrders->isEmpty()) {
            return [];
        }

        $opTable = 'order_products';
        if (!Schema::hasTable($opTable)) {
            return [];
        }

        $orderProducts = DB::table($opTable)
            ->whereIn('order_id', $salesOrderIds)
            ->get(['order_product_id', 'order_id', 'sku']);

        $result = [];
        foreach ($orderProducts as $op) {
            $lzOrder = $lazadaOrders->get($op->order_id);
            if (!$lzOrder) {
                continue;
            }
            $sku = trim((string) $op->sku);
            if ($sku === '') {
                continue;
            }
            $lzProduct = $lzOrder->products->firstWhere('sku', $sku);
            $image = $lzProduct ? trim((string) ($lzProduct->image ?? '')) : '';
            if ($image !== '') {
                $result[(int) $op->order_product_id] = $image;
            }
        }

        return $result;
    }

    public function saleLinesForOrder(int $coreOrderId, float $itemsSubtotal, float $shipping): ?array
    {
        $order = \Extensions\Lazada\Models\LazadaOrder::query()->withoutGlobalScope('lazadaStore')->where('sales_order_id', $coreOrderId)->first();
        if (! $order) {
            return null;
        }

        return \Extensions\Lazada\Services\LazadaSaleLines::lines(is_array($order->raw) ? $order->raw : [], $itemsSubtotal, $shipping);
    }

    public function feeBucketsForOrder(int $coreOrderId): ?array
    {
        if (! Schema::hasTable('ch_lazada_orders')) {
            return null;
        }

        $row = \Extensions\Lazada\Models\LazadaOrder::query()->withoutGlobalScope('lazadaStore')
            ->where('sales_order_id', $coreOrderId)->first();
        if (! $row) {
            return null;
        }

        $payload = \App\Channels\Orders\FeePayload::decode($row->fees);
        if (\App\Channels\Orders\FeePayload::isEmpty($payload)) {
            return null;
        }

        $other = 0.0;
        foreach ((array) ($payload['other_fees'] ?? []) as $amount) {
            if ((float) $amount < 0) {
                $other += abs((float) $amount);
            }
        }

        return [
            'commission' => \App\Channels\Orders\FeePayload::amount($payload, 'commission'),
            'payment' => \App\Channels\Orders\FeePayload::amount($payload, 'payment_fee'),
            'shipping' => \App\Channels\Orders\FeePayload::amount($payload, 'shipping_service_cost'),
            'other' => $other,
            'voucher' => \App\Channels\Orders\FeePayload::amount($payload, 'voucher_seller'),
        ];
    }

    public function renderOrderRef(string $orderChannel, string $channelOrderId): ?array
    {
        if ($orderChannel !== 'lazada') {
            return null;
        }

        $store = LazadaOrder::query()->withoutGlobalScope('lazadaStore')->where('order_id', $channelOrderId)->value('store_id');

        return ['display' => $channelOrderId, 'url' => $store ? route('ext.lazada.orders.show', ['store' => $store, 'orderId' => $channelOrderId]) : null];
    }

    public function feesForOrder(Order $order): ?array
    {
        if ((string) $order->channel !== 'lazada') {
            return null;
        }

        $mktOrderId = (string) $order->channel_order_id;
        if ($mktOrderId === '' || !Schema::hasTable('ch_lazada_orders')) {
            return null;
        }

        $lzOrder = LazadaOrder::where('order_id', $mktOrderId)->first();
        if (!$lzOrder || empty($lzOrder->fees)) {
            return ['total' => 0, 'items' => [], 'source' => 'lazada'];
        }

        $fees = is_array($lzOrder->fees) ? $lzOrder->fees : [];
        $items = [];
        $total = 0;

        $commission = abs((float) ($fees['commission'] ?? 0));
        $paymentFee = abs((float) ($fees['payment_fee'] ?? 0));
        $shippingCost = abs((float) ($fees['shipping_service_cost'] ?? 0));

        if ($commission > 0)   { $items[] = ['label' => 'Commission',    'amount' => $commission];  $total += $commission; }
        if ($paymentFee > 0)   { $items[] = ['label' => 'Payment Fee',   'amount' => $paymentFee];  $total += $paymentFee; }
        if ($shippingCost > 0) { $items[] = ['label' => 'Shipping Fee',  'amount' => $shippingCost]; $total += $shippingCost; }

        $otherFees = $fees['other_fees'] ?? [];
        if (is_array($otherFees)) {
            foreach ($otherFees as $label => $amount) {
                if ((float) $amount < 0) {
                    $amt = abs((float) $amount);
                    $items[] = ['label' => ucwords(str_replace('_', ' ', $label)), 'amount' => $amt];
                    $total += $amt;
                }
            }
        }

        return ['total' => round($total, 2), 'items' => $items, 'source' => 'lazada'];
    }

    public function mobileChannelSlug(): string
    {
        return 'lazada';
    }

    public function mobileIndexResponse(Request $request): array
    {
        $tab = strtoupper((string) $request->query('tab', 'ALL'));
        $search = trim((string) $request->query('q', ''));
        $pendingSub = (string) $request->query('pending_sub', '');
        if ($tab !== 'PENDING' || !array_key_exists($pendingSub, self::MOBILE_PENDING_SUB_MAP)) {
            $pendingSub = '';
        }

        $storeId = $request->integer('store') ?: null;
        $allowed = $request->attributes->get(\App\Support\Fulfillment\FulfillmentAccess::APP_STORES);
        if ($storeId !== null) {
            $base = LazadaOrder::query()->where('store_id', $storeId);
            $query = LazadaOrder::query()->where('store_id', $storeId);
        } elseif (is_array($allowed)) {
            $base = LazadaOrder::query()->whereIn('store_id', $allowed);
            $query = LazadaOrder::query()->whereIn('store_id', $allowed);
        } else {
            $region = LazadaStore::defaultStore()->region ?? 'ph';
            $base = LazadaOrder::query()->where('region', $region);
            $query = LazadaOrder::query()->where('region', $region);
        }
        $storeNames = LazadaStore::query()->pluck('store_name', 'id');

        if ($tab !== 'ALL') {
            $statuses = $tab === 'PENDING' && $pendingSub !== ''
                ? self::MOBILE_PENDING_SUB_MAP[$pendingSub]
                : (self::MOBILE_TAB_STATUS_MAP[$tab] ?? []);
            if (!empty($statuses)) {
                $query->whereIn('status', $statuses);
            }
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('order_id', 'like', $like)
                    ->orWhere('raw->customer_first_name', 'like', $like)
                    ->orWhere('raw->customer_name', 'like', $like)
                    ->orWhere('raw->buyer_name', 'like', $like);
            });
        }

        $tabCounts = ['ALL' => (clone $base)->count()];
        foreach (self::MOBILE_TAB_STATUS_MAP as $k => $statuses) {
            $tabCounts[$k] = !empty($statuses) ? (clone $base)->whereIn('status', $statuses)->count() : 0;
        }
        $pendingSubCounts = [];
        foreach (self::MOBILE_PENDING_SUB_MAP as $subKey => $subStatuses) {
            $pendingSubCounts[$subKey] = !empty($subStatuses) ? (clone $base)->whereIn('status', $subStatuses)->count() : 0;
        }

        $orders = $query->with('products')->orderByDesc('order_created_at')->orderByDesc('created_at')->paginate(20);

        $stamped = \App\Support\OrderSnapshot::storeNames($orders->pluck('sales_order_id')->all());
        $data = \App\Support\Fulfillment\AppOrderLines::rows($orders, function ($order) use ($storeNames, $stamped) {
            $raw = $order->raw ?? [];
            $firstProduct = $order->products->sortBy('id')->first();
            $productRaw = $firstProduct?->raw ?? [];
            $productImage = $firstProduct
                ? \App\Support\LineImage::url($firstProduct->sku, $firstProduct->image
                    ?? ($productRaw['image_info']['image_url'] ?? null)
                    ?? ($productRaw['product_main_image'] ?? null))
                : null;

            return [
                'id'              => $order->id,
                'store_id'        => (int) $order->store_id,
                'store_name'      => (string) ($stamped[(int) $order->sales_order_id] ?? $storeNames[$order->store_id] ?? ''),
                'order_id'        => (string) $order->order_id,
                'status'          => $order->status,
                'customer_name'   => $raw['customer_first_name'] ?? $raw['customer_name'] ?? $raw['buyer_name'] ?? '',
                'buyer_name'      => $raw['customer_first_name'] ?? $raw['customer_name'] ?? $raw['buyer_name'] ?? '',
                'total_amount'    => isset($raw['price']) ? \App\Support\Money::parse($raw['price']) : null,
                'currency'        => $raw['currency'] ?? \App\Support\Money::defaultSymbol(),
                'items_count'     => $order->products->count(),
                'product_image'   => $productImage ?: null,
                'payment_method'  => $raw['payment_method'] ?? null,
                'shipping_provider' => $order->courier(),
                'tracking_number' => $order->trackingNumber() ?: null,
                'date'            => $order->order_created_at?->format('Y-m-d H:i'),
                'products'        => self::mobileProducts($order),
                'fulfillment'      => \Extensions\Lazada\Services\LazadaAppFulfillment::block($order),
            ];
        });

        return [
            'data'               => $data,
            'current_page'       => $orders->currentPage(),
            'last_page'          => $orders->lastPage(),
            'total'              => $orders->total(),
            'tab_counts'         => $tabCounts,
            'pending_sub_counts' => $pendingSubCounts,
        ];
    }

    private static function mobileProducts(LazadaOrder $order): array
    {
        return $order->products
            ->groupBy(fn ($p) => ($p->sku ?? '') . '|' . ($p->variation ?? ''))
            ->map(function ($group) use ($order) {
                $first = $group->first();
                $pRaw = $first->raw ?? [];
                return [
                    'name'      => $first->name,
                    'sku'       => $first->sku ?? '',
                    'variation' => \App\Support\LineVariation::label($first->sku, $first->variation, $order->sales_order_id, $first->name),
                    'quantity'  => $group->sum('quantity'),
                    'price'     => isset($pRaw['item_price']) ? \App\Support\Money::parse($pRaw['item_price']) : 0,
                    'image'     => \App\Support\LineImage::url($first->sku, $first->image ?? $pRaw['product_main_image'] ?? null) ?? '',
                ];
            })->values()->all();
    }

    public function mobileShowResponse(int $id): ?array
    {
        $order = LazadaOrder::with('products')->find($id);
        if (!$order) {
            return null;
        }

        $raw = $order->raw ?? [];
        $detail = $raw['_detail'] ?? $raw;
        $address = $detail['address_shipping'] ?? [];


        return [
            'id'                => $order->id,
            'order_id'          => (string) $order->order_id,
            'store_id'          => (int) $order->store_id,
            'store_name'        => (string) (\App\Support\OrderSnapshot::storeNames([$order->sales_order_id])[(int) $order->sales_order_id] ?? LazadaStore::query()->whereKey($order->store_id)->value('store_name')),
            'status'            => $order->status,
            'customer_name'     => $detail['customer_first_name'] ?? $detail['customer_name'] ?? $detail['buyer_name'] ?? '',
            'buyer_name'        => $detail['customer_first_name'] ?? $detail['customer_name'] ?? $detail['buyer_name'] ?? '',
            'total_amount'      => isset($detail['price']) ? \App\Support\Money::parse($detail['price']) : null,
            'currency'          => $detail['currency'] ?? \App\Support\Money::defaultSymbol(),
            'payment_method'    => $detail['payment_method'] ?? '',
            'shipping_provider' => $order->courier(),
            'tracking_number'   => $order->trackingNumber(),
            'shipping_name'     => trim(($address['first_name'] ?? '') . ' ' . ($address['last_name'] ?? '')),
            'shipping_telephone' => $address['phone'] ?? $address['phone2'] ?? '',
            'shipping_phone'    => $address['phone'] ?? $address['phone2'] ?? '',
            'shipping_address'  => trim(implode(', ', array_filter([
                $address['address1'] ?? '',
                $address['address2'] ?? '',
                $address['address3'] ?? '',
                $address['city'] ?? '',
                $address['post_code'] ?? '',
            ]))),
            'date'              => $order->order_created_at?->format('Y-m-d H:i'),
            'products'          => self::mobileProducts($order),
            'fulfillment'        => \Extensions\Lazada\Services\LazadaAppFulfillment::block($order),
        ];
    }

    public function mobileFulfillmentActions(): array
    {
        return \Extensions\Lazada\Services\LazadaAppFulfillment::ACTIONS;
    }

    public function mobileFulfillmentAction(string $action, int $id, Request $request): \Symfony\Component\HttpFoundation\Response
    {
        return app(\Extensions\Lazada\Services\LazadaAppFulfillment::class)->handle($action, $id, $request);
    }

    public function layoutBanners(): array
    {
        return [];
    }

    public function resolveSourceLabel(string $source): ?string
    {
        return $source === 'lazada' ? 'Lazada' : null;
    }

    public function availableStoreOptions(): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ch_lazada_stores')) {
            return [];
        }

        return \Extensions\Lazada\Models\LazadaStore::query()->orderBy('id')->get(['id', 'store_name'])->map(fn ($s) => [
            'key'        => \App\Support\StoreKey::of('lazada', (int) $s->id),
            'label'      => $s->store_name ?: ('Store #' . $s->id),
            'channel'    => 'Lazada',
            'source'     => 'lazada',
            'store_id'   => (int) $s->id,
            'permission' => 'view_lazada/order',
        ])->all();
    }

    public function availableSourceOptions(): array
    {
        return [[
            'value'       => 'lazada',
            'label'       => 'Lazada',
            'channel'     => 'Lazada',
            'badge_class' => 'badge-indigo',
            'chart_color' => '#0F146D',
        ]];
    }

    use RevealsCredentials;

    protected function credentialSettingsModel(): string
    {
        return \Extensions\Lazada\Models\LazadaStore::class;
    }

    public function revealableCredentials(): array
    {
        return [
            'app_secret'           => 'App Secret',
            'access_token'         => 'Access token',
            'sandbox_app_secret'   => 'Sandbox App Secret',
            'sandbox_access_token' => 'Sandbox access token',
        ];
    }

    public function credentialManagePermission(): string
    {
        return 'manage_lazada/settings';
    }

    public function listingStates(array $productIds): array
    {
        return app(\Extensions\Lazada\Services\Lazada\LazadaListingStates::class)->forProducts($productIds);
    }


    public function listedProductIds(): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ch_lazada_listings')) {
            return [];
        }

        return \Extensions\Lazada\Models\LazadaListing::query()
            ->whereNotNull('lazada_item_id')->whereNull('lazada_deleted_at')
            ->distinct()->pluck('product_id')->map(fn ($v) => (int) $v)->all();
    }

    public function listingUrls(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        $rows = LazadaListing::query()
            ->whereIn('product_id', $productIds ?: [0])
            ->orderByRaw("(lazada_item_id IS NOT NULL AND lazada_item_id <> '' AND unlinked_at IS NULL) asc")
            ->orderBy('id')
            ->pluck('id', 'product_id');

        $out = [];
        foreach ($productIds as $pid) {
            $out[$pid] = route('ext.lazada.products.edit', $pid);
        }

        return $out;
    }

    public function productPresence(array $productIds): array
    {
        return app(\Extensions\Lazada\Services\Lazada\LazadaProductRemover::class)->presence($productIds);
    }

    public function removeProduct(int $productId): array
    {
        return app(\Extensions\Lazada\Services\Lazada\LazadaProductRemover::class)->remove($productId);
    }

    public function strandedProductIds(): array
    {
        return app(\Extensions\Lazada\Services\Lazada\LazadaProductRemover::class)->stranded();
    }

    public function automations(): array
    {
        return [
            ['lazada:sync-orders', 'Sync Orders', 15, 'minute', ['no_returns' => true]],
            ['lazada:sync-orders', 'Sync Returns', 30, 'minute', ['returns' => true]],
            ['lazada:sync-payouts', 'Sync Payouts', 1, 'hour', ['days' => \App\Support\PayoutStatus::DEFAULT_LOOKBACK_DAYS]],
            ['lazada:push-stock', 'Push Stock', 30, 'minute'],
            ['lazada:push-price', 'Push Price', 30, 'minute'],
            ['lazada:sync-reviews', 'Sync Reviews', 1, 'hour', ['days' => 7]],
            ['lazada:refresh-token', 'Refresh Access Token', 12, 'hour'],
            ['lazada:refresh-listing-status', 'Refresh Listing Status', 30, 'minute'],
        ];
    }
}
