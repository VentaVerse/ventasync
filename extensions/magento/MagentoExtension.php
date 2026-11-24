<?php

namespace Extensions\Magento;

use App\Extensions\ExtensionProvider;
use App\Channels\AddStoreAction;
use App\Channels\Contracts\CredentialRevealer;
use App\Channels\Contracts\DashboardContributor;
use App\Channels\Contracts\ListingStateSource;
use App\Channels\Contracts\ChannelOptionsProvider;
use App\Channels\Contracts\OrderFeesContributor;
use App\Channels\Contracts\SkuSyncContributor;
use App\Channels\Contracts\StoreOptionsProvider;
use App\Channels\Listings\ListingState;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Services\Magento\MagentoClient;
use Extensions\Magento\Services\Magento\MagentoListingStates;
use Extensions\Magento\Services\Magento\MagentoStoreProducts;
use Illuminate\Support\Facades\Log;
use App\Channels\Dto\RecentOrder;
use App\Channels\Dto\TopProduct;
use App\Channels\ChannelCard;
use App\Channels\ChannelProvider;
use App\Channels\ChannelRegistry;
use App\Channels\MenuItem;
use App\Channels\OrderTab;
use App\Channels\StoreLink;
use App\Models\Catalog\Order;
use App\Models\Catalog\OrderStatus;
use Extensions\Magento\Models\MagentoOrder;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MagentoExtension extends ExtensionProvider implements ChannelProvider, CredentialRevealer, ChannelOptionsProvider, StoreOptionsProvider, DashboardContributor, OrderFeesContributor, ListingStateSource, SkuSyncContributor, \App\Channels\Contracts\ProductRemover, \App\Channels\Contracts\VariationForgetter, \App\Channels\Contracts\SaleLinesSource, \App\Channels\Contracts\ChannelFeeSource, \App\Channels\GroupMove\ProvidesGroupMove, \App\Channels\Listings\ProvidesListingFields
{
    protected string $id = 'magento';

    public const ACCENT = '#f26322';

    public static function listingFields(int $storeId): \App\Channels\Listings\Bulk\ListingFields
    {
        return new \Extensions\Magento\Services\Magento\MagentoListingFields($storeId);
    }

    public static function storeModel(): string
    {
        return \Extensions\Magento\Models\MagentoStore::class;
    }

    public static function groupMove(): \App\Channels\GroupMove\GroupMoveChannel
    {
        return new \Extensions\Magento\Services\MagentoGroupMove();
    }

    public function boot(): void
    {
        parent::boot();

        $this->commands([
            \Extensions\Magento\Commands\MagentoSync::class,
            \Extensions\Magento\Commands\MagentoPushStock::class,
            \Extensions\Magento\Commands\MagentoPushPrice::class,
            \Extensions\Magento\Commands\MagentoRefreshListingStatus::class,
        ]);

        $this->app->make(ChannelRegistry::class)->register($this);
    }

    public function forgetVariations(int $productId, array $skus): void
    {
        \Extensions\Magento\Services\Magento\MagentoVariationForgetter::forget($productId, $skus);
    }


    public function channelCards(): array
    {
        $stores = [];
        foreach ($this->allStores() as $store) {
            $stores[] = new StoreLink(
                id: $this->id . ':' . $store->id,
                label: $store->store_name,
                menu: [
                    new MenuItem('Settings', 'ext.magento.settings.show', 'view_magento/settings', null, ['store' => $store->id], 'Channel', children: [
                        ['label' => 'Connection', 'section' => 'connection'],
                        ['label' => 'New listings', 'section' => 'newlistings'],
                        ['label' => 'Status mapping', 'section' => 'status'],
                        ['label' => 'Automations', 'section' => 'automations'],
                        ['label' => 'API log', 'section' => 'logs'],
                        ['label' => 'Sync log', 'section' => 'sync'],
                        ['label' => 'Guide', 'section' => 'guide'],
                    ]),
                    new MenuItem('Products', 'ext.magento.listings.index', 'view_magento/listing', null, ['store' => $store->id], 'Catalog'),
                    new MenuItem('Product Groups', 'ext.magento.product-groups.index', 'view_magento/product_group', null, ['store' => $store->id], 'Catalog'),
                    new MenuItem('Listing Templates', 'ext.magento.listing-templates.index', 'view_magento/listing_template', null, ['store' => $store->id], 'Catalog'),
                    new MenuItem('Description Templates', 'ext.magento.description-templates.index', 'view_magento/description_template', null, ['store' => $store->id], 'Catalog'),
                    new MenuItem('Watermarks', 'ext.magento.watermarks.index', 'view_magento/watermark_template', null, ['store' => $store->id], 'Catalog'),
                    new MenuItem('Categories', 'ext.magento.categories.index', 'view_magento/category', null, ['store' => $store->id], 'Catalog'),
                    new MenuItem('Import', 'ext.magento.products.import', 'view_magento/listing', null, ['store' => $store->id], 'Catalog'),
                    new MenuItem('Orders', 'ext.magento.orders.index', 'view_magento/order', null, ['store' => $store->id], 'Sell'),
                ],
                status: $store->enabled ? 'active' : 'setup_pending',
            );
        }

        return [
            new ChannelCard(
                id: $this->id,
                name: 'Magento',
                tagline: 'Your Magento store. Connect with an Integration, sync orders, push products and stock.',
                icon: 'shop',
                accent: self::ACCENT,
                permission: 'view_magento/dashboard',
                menu: [],
                stores: $stores,
                addStore: new AddStoreAction(
                    route: 'ext.magento.stores.store',
                    permission: 'manage_magento/settings',
                    label: 'Add store',
                    fields: [
                        ['name' => 'base_url', 'label' => 'Store URL', 'type' => 'url', 'placeholder' => 'https://shop.example.com', 'hint' => 'The address of the Magento storefront.'],
                    ],
                ),
            ),
        ];
    }

    public function orderTabs(): array
    {
        $tabs = [];
        foreach ($this->enabledStores() as $store) {
            $tabs[] = $this->buildOrderTab((int) $store->id, \App\Support\StoreLabel::of('Magento', (string) $store->store_name));
        }

        return $tabs;
    }

    protected function enabledStores(): iterable
    {
        if (! Schema::hasTable('ch_magento_stores')) {
            return [];
        }

        return MagentoStore::query()->where('enabled', true)->orderBy('id')->get();
    }

    protected function allStores(): iterable
    {
        if (! Schema::hasTable('ch_magento_stores')) {
            return [];
        }

        return MagentoStore::query()->orderBy('id')->get();
    }

    public static function openCount(int $storeId): int
    {
        if (! Schema::hasTable('ch_magento_orders')) {
            return 0;
        }

        return MagentoOrder::query()->where('store_id', $storeId)->whereIn('status', ['pending', 'pending_payment', 'processing', 'holded', 'payment_review'])->count();
    }

    protected function buildOrderTab(int $storeId, string $storeName): OrderTab
    {
        $source = 'magento:' . $storeId;
        $orderTable = 'orders';
        $productTable = 'order_products';

        return new OrderTab(
            id: $this->id . ':' . $storeId,
            label: $storeName,
            icon: 'shop',
            accent: self::ACCENT,
            routeName: 'ext.magento.orders.index',
            permission: 'view_magento/order',
            routeParams: ['store' => $storeId],
            unprocessedCounter: fn () => self::openCount($storeId),
            dailyOrdersCounter: fn () => Schema::hasTable($orderTable)
                ? DB::table($orderTable)->where('channel', $source)->where('date_added', '>=', now()->startOfDay())->count()
                : 0,
            dailyRevenueCounter: fn () => Schema::hasTable($orderTable)
                ? (float) DB::table($orderTable)->where('channel', $source)->where('date_added', '>=', now()->startOfDay())->sum('total')
                : 0.0,
            topProductsCallback: function (int $limit) use ($source, $orderTable, $productTable) {
                if (! Schema::hasTable($orderTable) || ! Schema::hasTable($productTable)) {
                    return [];
                }
                $catalogProductTable = 'products';
                $variationTable = 'order_variations';

                return DB::table($productTable . ' as p')
                    ->join($orderTable . ' as o', 'o.order_id', '=', 'p.order_id')
                    ->leftJoin($catalogProductTable . ' as cp', 'cp.product_id', '=', 'p.product_id')
                    ->where('o.channel', $source)
                    ->where('o.date_added', '>=', now()->startOfDay())
                    ->whereNotNull('p.sku')->where('p.sku', '!=', '')
                    ->leftJoin(DB::raw('(SELECT order_product_id, GROUP_CONCAT(CONCAT(name, \': \', value) ORDER BY order_variation_id SEPARATOR \', \') AS variation FROM `' . $variationTable . '` GROUP BY order_product_id) AS oo'), 'oo.order_product_id', '=', 'p.order_product_id')
                    ->groupBy('p.sku', 'oo.variation')
                    ->orderByDesc('qty_sold')->orderByDesc('revenue')->orderBy('name')
                    ->limit($limit)
                    ->select('p.sku', DB::raw('MAX(p.name) as name'), DB::raw('MAX(cp.image) as image'), DB::raw('oo.variation as variation'), DB::raw('SUM(p.quantity) as qty_sold'), DB::raw('SUM(p.total) as revenue'))
                    ->get()
                    ->map(fn ($r) => new TopProduct(
                        sku: (string) $r->sku,
                        name: (string) ($r->name ?? $r->sku),
                        imageUrl: $r->image ? \App\Services\Media\ImageCache::url($r->image) : null,
                        qtySold: (int) $r->qty_sold,
                        revenue: (float) $r->revenue,
                        variation: trim((string) ($r->variation ?? '')) ?: null,
                    ))->all();
            },
            recentOrdersCallback: function (int $limit) use ($source, $orderTable) {
                if (! Schema::hasTable($orderTable)) {
                    return [];
                }
                $statuses = Schema::hasTable('order_statuses') ? OrderStatus::query()->pluck('name', 'order_status_id')->all() : [];

                return DB::table($orderTable)->where('channel', $source)->orderByDesc('date_added')->limit($limit)
                    ->select('order_id', 'firstname', 'lastname', 'total', 'order_status_id', 'date_added')
                    ->get()
                    ->map(fn ($o) => new RecentOrder(
                        reference: '#' . $o->order_id,
                        customerName: trim(($o->firstname ?? '') . ' ' . ($o->lastname ?? '')) ?: null,
                        total: (float) $o->total,
                        statusLabel: (string) ($statuses[$o->order_status_id] ?? '-'),
                        orderedAt: $o->date_added ? new \DateTimeImmutable((string) $o->date_added) : null,
                        url: route('orders.show', $o->order_id),
                    ))->all();
            },
        );
    }

    public function dashboardData(): array
    {
        $statuses = [];
        if (Schema::hasTable('ch_magento_listings')) {
            foreach ($this->allStores() as $store) {
                try {
                    $sum = \Extensions\Magento\Services\Magento\MagentoListingStates::for((int) $store->id)->summary();
                } catch (\Throwable) {
                    continue;
                }
                $statuses[$this->id . ':' . $store->id] = (object) [
                    'last_order_sync_at' => $store->last_order_sync_at,
                    'listing_flags' => \App\Channels\Listings\ListingTrouble::figures(
                        $sum,
                        fn (string $bucket) => route('ext.magento.listings.index', ['store' => $store->id, 'state' => $bucket])
                    ),
                    'listing_attention' => (int) $sum['attention'],
                ];
            }
        }

        return [
            'channelSyncStatuses' => $statuses,
            'magentoStoreNames' => Schema::hasTable('ch_magento_stores')
                ? DB::table('ch_magento_stores')->pluck('store_name', 'id')->all()
                : [],
        ];
    }

    public function feeBucketsForOrder(int $coreOrderId): ?array
    {
        $order = \Extensions\Magento\Models\MagentoOrder::query()->withoutGlobalScope('magentoStore')->where('sales_order_id', $coreOrderId)->first();
        $raw = $order && is_array($order->raw) ? $order->raw : [];
        if (! isset($raw['base_grand_total'])) {
            return null;
        }

        $beforeCoupon = 0.0;
        foreach (\Extensions\Magento\Services\Magento\MagentoOrderSync::topLevelItems($raw) as $item) {
            $beforeCoupon += \App\Support\Money::parse($item['base_row_total'] ?? 0);
        }
        $insideLines = max(0.0, round($beforeCoupon - \App\Services\Orders\OrderLineRevenue::foreign($coreOrderId), 2));

        return [
            'commission' => 0.0,
            'payment' => 0.0,
            'shipping' => 0.0,
            'other' => 0.0,
            'voucher' => max(0.0, round(abs(\App\Support\Money::parse($raw['base_discount_amount'] ?? 0)) - $insideLines, 2)),
        ];
    }

    public function saleLinesForOrder(int $coreOrderId, float $itemsSubtotal, float $shipping): ?array
    {
        $order = \Extensions\Magento\Models\MagentoOrder::query()->withoutGlobalScope('magentoStore')->where('sales_order_id', $coreOrderId)->first();
        if (! $order) {
            return null;
        }

        return \Extensions\Magento\Services\Magento\MagentoSaleLines::lines(is_array($order->raw) ? $order->raw : [], $itemsSubtotal, $shipping);
    }

    public function feesForOrder(Order $order): ?array
    {
        if (! str_starts_with((string) $order->channel, 'magento')) {
            return null;
        }

        return ['total' => 0, 'items' => [], 'source' => 'magento'];
    }

    public function availableSourceOptions(): array
    {
        $out = [];
        foreach ($this->allStores() as $store) {
            $out[] = [
                'value' => 'magento:' . $store->id,
                'label' => \App\Support\StoreLabel::of('Magento', $store->store_name ?: ('Magento #' . $store->id)),
                'channel' => 'Magento',
                'badge_class' => 'badge-orange',
                'chart_color' => self::ACCENT,
            ];
        }

        return $out;
    }

    public function resolveSourceLabel(string $source): ?string
    {
        if ($source !== 'magento' && ! str_starts_with($source, 'magento:')) {
            return null;
        }
        $id = (int) substr($source, strlen('magento:'));
        $store = $id > 0 && Schema::hasTable('ch_magento_stores') ? MagentoStore::query()->find($id) : null;

        return $store ? \App\Support\StoreLabel::of('Magento', $store->store_name) : 'Magento';
    }

    public function availableStoreOptions(): array
    {
        $out = [];
        foreach ($this->allStores() as $store) {
            $out[] = [
                'key' => 'magento:' . $store->id,
                'label' => (string) $store->store_name,
                'channel' => 'Magento',
                'source' => 'magento:' . $store->id,
                'store_id' => null,
                'permission' => 'view_magento/order',
            ];
        }

        return $out;
    }

    public function revealableCredentials(): array
    {
        return ['consumer_key' => 'Consumer key', 'consumer_secret' => 'Consumer secret', 'access_token' => 'Access token', 'access_token_secret' => 'Access token secret'];
    }

    public function revealCredential(string $field, ?int $storeId = null): ?string
    {
        $store = $storeId ? MagentoStore::query()->find($storeId) : MagentoStore::defaultStore();
        if (! $store || ! array_key_exists($field, $this->revealableCredentials())) {
            return null;
        }

        return (string) ($store->{$field} ?? '') ?: null;
    }

    public function credentialManagePermission(): string
    {
        return 'manage_magento/settings';
    }

    public function listingStates(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === [] || ! Schema::hasTable('ch_magento_listings')) {
            return [];
        }
        $out = [];
        foreach ($this->enabledStores() as $store) {
            $here = array_values(array_intersect($productIds, MagentoStoreProducts::ids((int) $store->id)));
            $here = array_values(array_diff($here, array_keys($out)));
            if ($here === []) {
                continue;
            }
            foreach (MagentoListingStates::for((int) $store->id)->forProducts($here) as $pid => $state) {
                $out[$pid] = $state;
            }
        }

        return $out;
    }

    public function listingUrls(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        $out = array_fill_keys($productIds, null);
        if ($productIds === [] || ! Schema::hasTable('ch_magento_listings')) {
            return $out;
        }
        $first = null;
        foreach ($this->enabledStores() as $store) {
            $first ??= (int) $store->id;
            foreach (array_intersect($productIds, MagentoStoreProducts::ids((int) $store->id)) as $pid) {
                $out[$pid] ??= route('ext.magento.listings.edit', ['store' => $store->id, 'productId' => $pid]);
            }
        }
        if ($first !== null) {
            foreach ($out as $pid => $url) {
                $out[$pid] = $url ?? route('ext.magento.listings.index', ['store' => $first]);
            }
        }

        return $out;
    }

    public function listedProductIds(): array
    {
        if (! Schema::hasTable('ch_magento_listing_links')) {
            return [];
        }

        return MagentoListingLink::query()->whereNull('product_variation_value_id')->whereNotNull('magento_product_id')
            ->distinct()->pluck('product_id')->map(fn ($v) => (int) $v)->all();
    }

    public function pushSkuChanges(int $productId, array $skuChanges): ?string
    {
        if (! Schema::hasTable('ch_magento_listing_links')) {
            return null;
        }
        $links = MagentoListingLink::query()->where('product_id', $productId)->get();
        if ($links->isEmpty()) {
            return null;
        }
        $stores = MagentoStore::query()->where('enabled', true)->get()->keyBy('id');
        $results = [];
        $outcomes = [];
        foreach ($links as $link) {
            $store = $stores->get($link->store_id);
            if (! $store || ! $store->isConnected()) {
                continue;
            }
            $new = null;
            $entityId = null;
            if ($link->product_variation_value_id === null) {
                $new = $skuChanges['product_sku']['new'] ?? null;
                $entityId = (int) $link->magento_product_id;
            } else {
                $change = $skuChanges['variation_skus'][(int) $link->product_variation_value_id] ?? null;
                $new = $change['new'] ?? null;
                if (isset($change['old']) && (string) $change['old'] !== (string) $link->sku) {
                    continue;
                }
                $entityId = (int) $link->magento_variation_id;
            }
            if ($new === null || (string) $new === (string) $link->sku || $entityId <= 0) {
                continue;
            }
            try {
                $answer = MagentoClient::forStore($store)->post('products', ['product' => ['id' => $entityId, 'sku' => (string) $new]], MagentoClient::ALL);
                $ok = (bool) ($answer['ok'] ?? false);
                if ($ok) {
                    $link->update(['sku' => (string) $new]);
                }
                $results[$store->store_name] = ($results[$store->store_name] ?? true) && $ok;
                $failure = $ok ? null : 'SKU change failed: ' . \Extensions\Magento\Services\Magento\MagentoAnswer::text($answer);
            } catch (\Throwable $e) {
                Log::warning('SKU sync to Magento failed', ['store' => $store->store_name, 'product_id' => $productId, 'error' => $e->getMessage()]);
                $results[$store->store_name] = false;
                $failure = 'SKU change failed: ' . $store->store_name . ' did not answer.';
            }
            $sid = (int) $store->id;
            if ($failure !== null || ! array_key_exists($sid, $outcomes)) {
                $outcomes[$sid] = $failure ?? ($outcomes[$sid] ?? null);
            }
        }
        foreach ($outcomes as $sid => $failure) {
            MagentoListingStates::for($sid)->recordOutcome($productId, $failure);
        }
        if ($results === []) {
            return null;
        }
        $parts = [];
        foreach ($results as $name => $ok) {
            $parts[] = $name . ': ' . ($ok ? 'OK' : 'Failed');
        }

        return 'Magento: ' . implode(', ', $parts);
    }

    public function productPresence(array $productIds): array
    {
        return app(\Extensions\Magento\Services\Magento\MagentoProductRemover::class)->presence($productIds);
    }

    public function removeProduct(int $productId): array
    {
        return app(\Extensions\Magento\Services\Magento\MagentoProductRemover::class)->remove($productId);
    }

    public function strandedProductIds(): array
    {
        return app(\Extensions\Magento\Services\Magento\MagentoProductRemover::class)->stranded();
    }

    public function automations(): array
    {
        return \Extensions\Magento\Support\MagentoScheduledJobs::JOBS;
    }

    public function automationStoreIds(): ?array
    {
        return \Extensions\Magento\Models\MagentoStore::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
