<?php

namespace Extensions\TikTok;

use App\Extensions\ExtensionProvider;
use App\Channels\Contracts\DashboardContributor;
use App\Channels\Contracts\LayoutBannerContributor;
use App\Channels\Contracts\ChannelOptionsProvider;
use App\Channels\Contracts\MobileMarketplaceProvider;
use App\Channels\Contracts\OrderFeesContributor;
use App\Channels\Contracts\SkuSyncContributor;
use App\Models\Catalog\Order;
use Illuminate\Http\Request;
use App\Channels\Dto\RecentOrder;
use App\Channels\Dto\TopProduct;
use App\Channels\ChannelCard;
use App\Channels\ChannelProvider;
use App\Channels\ChannelRegistry;
use App\Channels\MenuItem;
use App\Channels\OrderTab;
use Extensions\TikTok\Models\TikTokOrder;
use Extensions\TikTok\Models\TikTokListing;
use Extensions\TikTok\Models\TikTokStore;
use Extensions\TikTok\Services\TikTok\TikTokClient;
use Extensions\TikTok\Services\TikTok\TikTokVariationPush;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

use App\Channels\Contracts\CredentialRevealer;
use App\Channels\Concerns\RevealsCredentials;

class TikTokExtension extends ExtensionProvider implements ChannelProvider, SkuSyncContributor, DashboardContributor, OrderFeesContributor, \App\Channels\Contracts\ChannelFeeSource, MobileMarketplaceProvider, \App\Channels\Contracts\MobileFulfillmentProvider, LayoutBannerContributor, ChannelOptionsProvider, CredentialRevealer, \App\Channels\Contracts\ListingStateSource, \App\Channels\Contracts\WebhookReceiver, \App\Channels\Contracts\StoreOptionsProvider, \App\Channels\Contracts\ProductRemover, \App\Channels\Contracts\VariationForgetter, \App\Channels\Contracts\SaleLinesSource, \App\Channels\Contracts\ChannelOrderRefRenderer, \App\Channels\Listings\ProvidesListingFields
{
    private const MOBILE_TAB_STATUS_MAP = [
        'UNPAID'              => ['UNPAID'],
        'PENDING'             => ['AWAITING_SHIPMENT', 'AWAITING_COLLECTION'],
        'SHIPPING'            => ['IN_TRANSIT'],
        'DELIVERED_COMPLETED' => ['DELIVERED', 'COMPLETED'],
        'CANCELLED'           => ['CANCELLED'],
    ];

    private const MOBILE_PENDING_SUB_MAP = [
        'to_pack'     => ['AWAITING_SHIPMENT'],
        'to_handover' => ['AWAITING_COLLECTION'],
    ];

    protected string $id = 'tiktok';

    public function register(): void
    {
        parent::register();

        \App\Channels\Listings\ListingPictureReferences::register($this->app, 'ch_tiktok_listings', ['image_order', 'image_off'], 'TikTok listings');
    }

    public static function listingFields(int $storeId): \App\Channels\Listings\Bulk\ListingFields
    {
        return new \Extensions\TikTok\Services\TikTok\TikTokListingFields($storeId);
    }

    public static function storeModel(): string
    {
        return \Extensions\TikTok\Models\TikTokStore::class;
    }

    public function boot(): void
    {
        parent::boot();

        TikTokStore::syncUrlDefault();

        \App\Models\ChannelWebhookEvent::created(function (\App\Models\ChannelWebhookEvent $event) {
            if ($event->channel === 'tiktok' && $event->signature_ok && in_array($event->event_type, self::ORDER_PUSH_TYPES, true)
                && $this->webhookStore((array) $event->payload)?->apply_order_pushes) {
                $this->app->terminating(fn () => $this->applyPushNow((int) $event->id));
            }
        });

        $this->commands([
            \Extensions\TikTok\Commands\TikTokPushStock::class,
            \Extensions\TikTok\Commands\TikTokPushPrice::class,
            \Extensions\TikTok\Commands\TikTokRefreshListingStatus::class,
            \Extensions\TikTok\Commands\TikTokRefreshToken::class,
            \Extensions\TikTok\Commands\TikTokSyncOrders::class,
            \Extensions\TikTok\Commands\TikTokSyncPayouts::class,
            \Extensions\TikTok\Commands\TikTokBackfillPayouts::class,
            \Extensions\TikTok\Commands\TikTokFixOrderTimes::class,
        ]);

        $this->app->make(ChannelRegistry::class)->register($this);

        $this->app->make(\App\Services\Payouts\PayoutRegistry::class)->register(new \App\Services\Payouts\PayoutChannel(
            id: 'tiktok',
            name: 'TikTok Shop',
            accent: '#111111',
            attention: \Extensions\TikTok\Services\TikTok\TikTokPayoutSync::attention(),
            stores: fn () => \Extensions\TikTok\Models\TikTokStore::enabledStores(),
            readBalance: fn (object $store) => app(\Extensions\TikTok\Services\TikTok\TikTokBalance::class)->read($store),
            pageRoute: 'ext.tiktok.dashboard',
        ));
    }

    public function forgetVariations(int $productId, array $skus): void
    {
        \Extensions\TikTok\Services\TikTok\TikTokVariationForgetter::forget($productId, $skus);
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
                    new MenuItem('Orders', 'ext.tiktok.orders.index', 'view_tiktok/order', null, $p, 'Sell'),
                    new MenuItem('Returns', 'ext.tiktok.orders.returns', 'view_tiktok/order', null, $p, 'Sell'),
                    new MenuItem('Coupons', 'ext.tiktok.coupons.index', 'view_tiktok/coupon', null, $p, 'Sell'),
                    new MenuItem('Products', 'ext.tiktok.products.index', 'view_tiktok/product', null, $p, 'Catalog'),
                    new MenuItem('Description Templates', 'ext.tiktok.description-templates.index', 'view_tiktok/description_template', null, $p, 'Catalog'),
                    new MenuItem('Watermarks', 'ext.tiktok.watermarks.index', 'view_tiktok/watermark_template', null, $p, 'Catalog'),
                    new MenuItem('Categories', 'ext.tiktok.categories.index', 'view_tiktok/category', null, $p, 'Catalog'),
                    new MenuItem('Import', 'ext.tiktok.products.import', 'view_tiktok/product', null, $p, 'Catalog'),
                    new MenuItem('Settings', 'ext.tiktok.index', 'view_tiktok/settings', null, $p, 'Channel', children: [
                        ['label' => 'Connection', 'section' => 'connection'],
                        ['label' => 'New listings', 'section' => 'newlistings'],
                        ['label' => 'Status mapping', 'section' => 'status'],
                        ['label' => 'API explorer', 'section' => 'explorer', 'permission' => 'manage_tiktok/settings'],
                        ['label' => 'API log', 'section' => 'logs'],
                        ['label' => 'Automations', 'section' => 'automations', 'permission' => 'manage_tiktok/settings'],
                    ]),
                ],
                status: $store->enabled ? 'active' : 'setup_pending',
            );
        }

        return [
            new ChannelCard(
                id: $this->id,
                name: 'TikTok Shop',
                icon: 'video',
                accent: '#1e1e1e',
                permission: 'view_tiktok/dashboard',
                menu: [],
                stores: $stores,
                addStore: new \App\Channels\AddStoreAction(
                    route: 'ext.tiktok.stores.store',
                    permission: 'manage_tiktok/settings',
                    label: 'Add store',
                ),
            ),
        ];
    }

    protected function allStores(): iterable
    {
        try {
            if (! Schema::hasTable('ch_tiktok_stores')) {
                return [];
            }

            return TikTokStore::query()->orderBy('id')->get();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function orderTabs(): array
    {
        if (! Schema::hasTable('ch_tiktok_stores')) {
            return [];
        }
        $stores = TikTokStore::query()->where('enabled', true)->orderBy('id')->get(['id', 'store_name']);

        return $stores->map(fn ($store) => $this->buildOrderTab(
            (int) $store->id,
            \App\Support\StoreLabel::of('TikTok', $store->store_name ?: ('Store #' . $store->id))
        ))->all();
    }

    private function buildOrderTab(int $storeId, string $label): OrderTab
    {
        $tiktokStatusCount = function (array $statuses) use ($storeId): int {
            if (!Schema::hasTable('ch_tiktok_orders')) {
                return 0;
            }

            return TikTokOrder::query()->where('store_id', $storeId)->whereIn('status', $statuses)->count();
        };


        return
            new OrderTab(
                id: $this->id . ':' . $storeId,
                label: $label,
                icon: 'video',
                accent: '#1e1e1e',
                routeName: 'ext.tiktok.orders.index',
                permission: 'view_tiktok/order',
                routeParams: ['store' => $storeId],
                unprocessedCounter: function () use ($storeId) {
                    if (!Schema::hasTable('ch_tiktok_orders')) {
                        return 0;
                    }
                    return TikTokOrder::query()
                        ->where('store_id', $storeId)
                        ->whereIn('status', ['AWAITING_SHIPMENT', 'AWAITING_COLLECTION'])
                        ->count();
                },
                stages: [
                    ['key' => 'to_pack', 'label' => 'to pack', 'counter' => fn () => $tiktokStatusCount(['AWAITING_SHIPMENT'])],
                    ['key' => 'to_handover', 'label' => 'to handover', 'counter' => fn () => $tiktokStatusCount(['AWAITING_COLLECTION'])],
                ],
                dailyOrdersCounter: function () use ($storeId) {
                    if (!Schema::hasTable('ch_tiktok_orders')) {
                        return 0;
                    }
                    return TikTokOrder::query()
                        ->where('store_id', $storeId)
                        ->where('order_created_at', '>=', now()->startOfDay())
                        ->count();
                },
                dailyRevenueCounter: function () use ($storeId) {
                    if (!Schema::hasTable('ch_tiktok_orders') || !Schema::hasTable('ch_tiktok_order_products')) {
                        return 0.0;
                    }
                    return (float) DB::table('ch_tiktok_order_products as p')
                        ->join('ch_tiktok_orders as o', 'o.id', '=', 'p.tiktok_order_id')
                        ->where('o.store_id', $storeId)
                        ->where('o.order_created_at', '>=', now()->startOfDay())
                        ->sum(DB::raw('p.quantity * COALESCE(p.sale_price, p.item_price)'));
                },
                topProductsCallback: function (int $limit) use ($storeId) {
                    if (!Schema::hasTable('ch_tiktok_orders') || !Schema::hasTable('ch_tiktok_order_products')) {
                        return [];
                    }
                    return DB::table('ch_tiktok_order_products as p')
                        ->join('ch_tiktok_orders as o', 'o.id', '=', 'p.tiktok_order_id')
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
                            DB::raw('SUM(p.quantity * COALESCE(p.sale_price, p.item_price)) as revenue'),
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
                    if (!Schema::hasTable('ch_tiktok_orders')) {
                        return [];
                    }
                    $orders = TikTokOrder::query()
                        ->where('store_id', $storeId)
                        ->orderByDesc('order_created_at')
                        ->limit($limit)
                        ->get(['id', 'order_id', 'status', 'customer_name', 'order_created_at']);

                    $totals = DB::table('ch_tiktok_order_products')
                        ->whereIn('tiktok_order_id', $orders->pluck('id'))
                        ->select('tiktok_order_id', DB::raw('SUM(quantity * COALESCE(sale_price, item_price)) as total'))
                        ->groupBy('tiktok_order_id')
                        ->pluck('total', 'tiktok_order_id');

                    return $orders->map(fn ($o) => new RecentOrder(
                        reference: (string) $o->order_id,
                        customerName: $o->customer_name,
                        total: (float) ($totals[$o->id] ?? 0),
                        statusLabel: (string) $o->status,
                        orderedAt: $o->order_created_at,
                        url: route('ext.tiktok.orders.show', $o->id),
                    ))->all();
                },
            );
    }

    public function pushSkuChanges(int $productId, array $skuChanges): ?string
    {
        if (empty($skuChanges['product_sku']) || !Schema::hasTable('ch_tiktok_listings')) {
            return null;
        }

        $store = TikTokStore::defaultStore();
        if (!$store || TikTokStore::credentials() === null) {
            return null;
        }

        $listing = TikTokListing::query()->withoutGlobalScope('tiktokStore')->where('store_id', $store->id)
            ->where('product_id', $productId)
            ->whereNotNull('tiktok_product_id')->where('tiktok_product_id', '!=', '')
            ->first();
        if (!$listing) {
            return null;
        }

        $previous = app()->bound('tiktok.route-store') ? app('tiktok.route-store') : null;
        $originalSkuIds = $listing->tiktok_sku_id;
        $rekeyed = false;
        try {
            app()->instance('tiktok.route-store', $store);
            if (!isset(TikTokVariationPush::withVariations([$productId])[$productId])) {
                $map = TikTokVariationPush::existingIds($originalSkuIds);
                if (!isset($map['__single__'])) {
                    $byKey = array_change_key_case(array_map('strval', $map), CASE_LOWER);
                    $old = strtolower(trim((string) ($skuChanges['product_sku']['old'] ?? '')));
                    $skuId = ($old !== '' ? ($byKey[$old] ?? null) : null) ?? (count($map) === 1 ? reset($byKey) : null);
                    if ($skuId) {
                        $listing->forceFill(['tiktok_sku_id' => (string) $skuId])->save();
                        $rekeyed = true;
                    }
                }
            }
            $answer = app(\Extensions\TikTok\Controllers\TikTokListingController::class)->updateOne($productId, app(TikTokClient::class));
        } catch (\Throwable $e) {
            Log::warning('TikTok SKU change push failed', ['product_id' => $productId, 'store_id' => $store->id, 'error' => $e->getMessage()]);
            $answer = ['ok' => false, 'message' => 'TikTok Shop could not be reached'];
        } finally {
            if ($previous !== null) {
                app()->instance('tiktok.route-store', $previous);
            } else {
                app()->forgetInstance('tiktok.route-store');
            }
        }

        if ($rekeyed && !$answer['ok']) {
            try {
                TikTokListing::query()->withoutGlobalScope('tiktokStore')->whereKey($listing->id)->update(['tiktok_sku_id' => $originalSkuIds]);
            } catch (\Throwable $e) {
                Log::warning('TikTok SKU map restore failed', ['listing_id' => $listing->id, 'error' => $e->getMessage()]);
            }
        }

        return 'TikTok: Product ' . $listing->tiktok_product_id . ': ' . ($answer['ok'] ? 'OK' : 'Failed (' . $answer['message'] . ')');
    }

    public function dashboardData(): array
    {
        $data = [
            'tiktokPending' => 0,
            'tiktokSyncStatus' => null,
        ];

        if (Schema::hasTable('ch_tiktok_stores')) {
            $ttSetting = TikTokStore::defaultStore();
            if ($ttSetting) {
                $flags = null;
                $attention = 0;
                try {
                    $sum = app(\Extensions\TikTok\Services\TikTok\TikTokListingStates::class)->summary();
                    $attention = (int) $sum['attention'];
                    $flags = \App\Channels\Listings\ListingTrouble::figures($sum, fn (string $bucket) => route('ext.tiktok.products.index', ['store' => $ttSetting->id, 'state' => $bucket]));
                } catch (\Throwable) {
                }

                $data['tiktokSyncStatus'] = (object) [
                    'order_sync_at'  => $ttSetting->last_order_sync_at,
                    'push_stock_at'  => $ttSetting->last_stock_push_at,
                    'expires_at'     => $ttSetting->expires_at,
                    'listing_flags'  => $flags,
                    'listing_attention' => $attention,
                ];
            }
        }

        if (Schema::hasTable('ch_tiktok_orders')) {
            $data['tiktokPending'] = (int) DB::table('ch_tiktok_orders')
                ->whereIn('status', ['AWAITING_SHIPMENT', 'AWAITING_COLLECTION'])
                ->count();
        }


        $data += $this->perStoreDashboardFigures();

        return $data;
    }

    private function perStoreDashboardFigures(): array
    {
        $pending = [];
        $statuses = [];
        if (! Schema::hasTable('ch_tiktok_stores')) {
            return ['channelPending' => $pending, 'channelSyncStatuses' => $statuses];
        }

        foreach (TikTokStore::query()->orderBy('id')->get() as $store) {
            $key = \App\Support\StoreKey::of('tiktok', (int) $store->id);
            if (Schema::hasTable('ch_tiktok_orders')) {
                $pending[$key] = (int) DB::table('ch_tiktok_orders')
                    ->where('store_id', $store->id)
                    ->whereIn('status', ['AWAITING_SHIPMENT', 'AWAITING_COLLECTION'])
                    ->count();
            }
            $flags = null;
            $attention = 0;
            $previous = app()->bound('tiktok.route-store') ? app('tiktok.route-store') : null;
            try {
                app()->instance('tiktok.route-store', $store);
                $sum = app(\Extensions\TikTok\Services\TikTok\TikTokListingStates::class)->summary();
                $attention = (int) $sum['attention'];
                $flags = \App\Channels\Listings\ListingTrouble::figures($sum, fn (string $bucket) => route('ext.tiktok.products.index', ['store' => $store->id, 'state' => $bucket]));
            } catch (\Throwable) {
            } finally {
                if ($previous !== null) {
                    app()->instance('tiktok.route-store', $previous);
                } else {
                    app()->forgetInstance('tiktok.route-store');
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

    public function renderOrderRef(string $orderChannel, string $channelOrderId): ?array
    {
        if ($orderChannel !== 'tiktok') {
            return null;
        }
        $row = \Extensions\TikTok\Models\TikTokOrder::query()->withoutGlobalScope('tiktokStore')->where('order_id', $channelOrderId)->first(['id', 'store_id']);

        return ['display' => $channelOrderId, 'url' => $row && $row->store_id ? route('ext.tiktok.orders.show', ['store' => $row->store_id, 'id' => $row->id]) : null];
    }

    public function saleLinesForOrder(int $coreOrderId, float $itemsSubtotal, float $shipping): ?array
    {
        $order = \Extensions\TikTok\Models\TikTokOrder::query()->withoutGlobalScope('tiktokStore')->where('sales_order_id', $coreOrderId)->first();
        if (! $order) {
            return null;
        }
        $raw = is_array($order->raw) ? $order->raw : [];

        return \Extensions\TikTok\Services\TikTokSaleLines::lines(is_array($raw['payment'] ?? null) ? $raw['payment'] : [], $itemsSubtotal, $shipping);
    }

    public function feeBucketsForOrder(int $coreOrderId): ?array
    {
        if (! Schema::hasTable('ch_tiktok_orders')) {
            return null;
        }

        $row = \Extensions\TikTok\Models\TikTokOrder::query()->withoutGlobalScope('tiktokStore')
            ->where('sales_order_id', $coreOrderId)->first();
        if (! $row) {
            return null;
        }

        $payload = \App\Channels\Orders\FeePayload::decode($row->fees);
        if (\App\Channels\Orders\FeePayload::isEmpty($payload)) {
            return null;
        }

        $payment = is_array($row->raw['payment'] ?? null) ? $row->raw['payment'] : [];
        $sellerDiscount = 0.0;
        foreach (\Extensions\TikTok\Services\TikTokSaleLines::lines($payment, 0, 0) as $line) {
            if ($line['code'] === \App\Services\Orders\SaleLines\AbstractSaleLines::SELLER_DISCOUNT) {
                $sellerDiscount = abs($line['value']);
            }
        }

        return [
            'commission' => \App\Channels\Orders\FeePayload::amount($payload, 'commission'),
            'payment' => 0.0,
            'shipping' => \App\Channels\Orders\FeePayload::amount($payload, 'shipping_fee'),
            'other' => \App\Channels\Orders\FeePayload::amount($payload, 'transaction_fee'),
            'voucher' => $sellerDiscount,
        ];
    }

    public function feesForOrder(Order $order): ?array
    {
        if ((string) $order->channel !== 'tiktok') {
            return null;
        }

        $mktOrderId = (string) $order->channel_order_id;
        if ($mktOrderId === '' || !Schema::hasTable('ch_tiktok_orders')) {
            return null;
        }

        $ttOrder = TikTokOrder::where('order_id', $mktOrderId)->first();
        if (!$ttOrder || empty($ttOrder->fees)) {
            return ['total' => 0, 'items' => [], 'source' => 'tiktok'];
        }

        $fees = is_array($ttOrder->fees) ? $ttOrder->fees : [];
        $items = [];
        $total = 0;

        $commission  = abs((float) ($fees['commission'] ?? 0));
        $txnFee      = abs((float) ($fees['transaction_fee'] ?? 0));
        $shippingFee = abs((float) ($fees['shipping_fee'] ?? 0));

        if ($commission > 0)  { $items[] = ['label' => 'Commission',       'amount' => $commission];  $total += $commission; }
        if ($txnFee > 0)      { $items[] = ['label' => 'Transaction Fee', 'amount' => $txnFee];      $total += $txnFee; }
        if ($shippingFee > 0) { $items[] = ['label' => 'Shipping Fee',    'amount' => $shippingFee]; $total += $shippingFee; }

        return ['total' => round($total, 2), 'items' => $items, 'source' => 'tiktok'];
    }

    public function mobileChannelSlug(): string
    {
        return 'tiktok';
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
        $scope = fn ($q) => $q->when($storeId !== null, fn ($q) => $q->where('store_id', $storeId))
            ->when($storeId === null && is_array($allowed), fn ($q) => $q->whereIn('store_id', $allowed));
        $base = $scope(TikTokOrder::query());
        $query = $scope(TikTokOrder::query());
        $storeNames = TikTokStore::query()->pluck('store_name', 'id');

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
                $q->where('order_id', 'like', $like)->orWhere('customer_name', 'like', $like);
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
                'customer_name'   => $order->customer_name ?? '',
                'buyer_name'      => $order->customer_name ?? '',
                'total_amount'    => isset($raw['payment']['total_amount']) ? (float) $raw['payment']['total_amount'] : null,
                'currency'        => $raw['payment']['currency'] ?? \App\Support\Money::defaultSymbol(),
                'items_count'     => $order->products->count(),
                'product_image'   => $productImage ?: null,
                'payment_method'  => $raw['payment']['payment_method_name'] ?? null,
                'shipping_provider' => self::mobileCourier($raw),
                'tracking_number' => self::mobileTracking($raw) ?: null,
                'date'            => $order->order_created_at?->format('Y-m-d H:i'),
                'products'        => self::mobileProducts($order),
                'fulfillment'      => \Extensions\TikTok\Services\TikTokAppFulfillment::block($order),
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

    private static function mobileCourier(array $raw): string
    {
        $first = is_array($raw['line_items'][0] ?? null) ? $raw['line_items'][0] : [];

        return (string) (($raw['shipping_provider'] ?? '') ?: ($first['shipping_provider_name'] ?? ''));
    }

    private static function mobileTracking(array $raw): string
    {
        $first = is_array($raw['line_items'][0] ?? null) ? $raw['line_items'][0] : [];

        return (string) (($raw['tracking_number'] ?? '') ?: ($first['tracking_number'] ?? ''));
    }

    private static function mobileProducts(TikTokOrder $order): array
    {
        return $order->products
            ->groupBy(fn ($p) => ($p->sku ?? '') . '|' . ($p->variation ?? ''))
            ->map(function ($group) use ($order) {
                $first = $group->first();
                return [
                    'name'      => $first->name,
                    'sku'       => $first->sku ?? '',
                    'variation' => \App\Support\LineVariation::label($first->sku, $first->variation, $order->sales_order_id, $first->name),
                    'quantity'  => $group->sum('quantity'),
                    'price'     => $first->sale_price ?? $first->item_price ?? 0,
                    'image'     => \App\Support\LineImage::url($first->sku, $first->image) ?? '',
                ];
            })->values()->all();
    }

    public function mobileShowResponse(int $id): ?array
    {
        $order = TikTokOrder::with('products')->find($id);
        if (!$order) {
            return null;
        }

        $raw = $order->raw ?? [];
        $payment = $raw['payment'] ?? [];
        $addr = $raw['recipient_address'] ?? [];


        return [
            'id'                => $order->id,
            'order_id'          => (string) $order->order_id,
            'store_id'          => (int) $order->store_id,
            'store_name'        => (string) (\App\Support\OrderSnapshot::storeNames([$order->sales_order_id])[(int) $order->sales_order_id] ?? TikTokStore::query()->whereKey($order->store_id)->value('store_name')),
            'status'            => $order->status,
            'customer_name'     => $order->customer_name ?? '',
            'buyer_name'        => $order->customer_name ?? '',
            'total_amount'      => isset($payment['total_amount']) ? (float) $payment['total_amount'] : null,
            'currency'          => $payment['currency'] ?? \App\Support\Money::defaultSymbol(),
            'payment_method'    => $payment['payment_method_name'] ?? '',
            'shipping_provider' => self::mobileCourier($raw),
            'tracking_number'   => self::mobileTracking($raw),
            'shipping_name'     => $addr['name'] ?? $order->customer_name ?? '',
            'shipping_telephone' => $addr['phone_number'] ?? $addr['phone'] ?? '',
            'shipping_phone'    => $addr['phone_number'] ?? $addr['phone'] ?? '',
            'shipping_address'  => $addr['full_address']
                ?? trim(implode(', ', array_filter([
                    $addr['address_detail'] ?? '',
                    $addr['district'] ?? '',
                    $addr['city'] ?? '',
                    $addr['state'] ?? '',
                    $addr['zipcode'] ?? '',
                ]))),
            'date'              => $order->order_created_at?->format('Y-m-d H:i'),
            'products'          => self::mobileProducts($order),
            'fulfillment'        => \Extensions\TikTok\Services\TikTokAppFulfillment::block($order),
        ];
    }

    public function mobileFulfillmentActions(): array
    {
        return \Extensions\TikTok\Services\TikTokAppFulfillment::ACTIONS;
    }

    public function mobileFulfillmentAction(string $action, int $id, Request $request): \Symfony\Component\HttpFoundation\Response
    {
        return app(\Extensions\TikTok\Services\TikTokAppFulfillment::class)->handle($action, $id, $request);
    }

    public function layoutBanners(): array
    {
        return [];
    }

    public function resolveSourceLabel(string $source): ?string
    {
        return $source === 'tiktok' ? 'TikTok' : null;
    }

    public function availableStoreOptions(): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ch_tiktok_stores')) {
            return [];
        }

        return \Extensions\TikTok\Models\TikTokStore::query()->orderBy('id')->get(['id', 'store_name'])->map(fn ($s) => [
            'key'        => \App\Support\StoreKey::of('tiktok', (int) $s->id),
            'label'      => $s->store_name ?: ('Store #' . $s->id),
            'channel'    => 'TikTok',
            'source'     => 'tiktok',
            'store_id'   => (int) $s->id,
            'permission' => 'view_tiktok/order',
        ])->all();
    }

    public function availableSourceOptions(): array
    {
        return [[
            'value'       => 'tiktok',
            'label'       => 'TikTok',
            'channel'     => 'TikTok',
            'badge_class' => 'badge-dark',
            'chart_color' => '#1e1e1e',
        ]];
    }

    use RevealsCredentials;

    public function revealableCredentials(): array
    {
        return [
            'app_secret' => 'App secret',
            'access_token' => 'Access token',
            'refresh_token' => 'Refresh token',
            'sandbox_app_secret' => 'Sandbox app secret',
            'sandbox_access_token' => 'Sandbox access token',
            'sandbox_refresh_token' => 'Sandbox refresh token',
        ];
    }

    protected function credentialSettingsModel(): string
    {
        return \Extensions\TikTok\Models\TikTokStore::class;
    }

    public function credentialManagePermission(): string
    {
        return 'manage_tiktok/settings';
    }

    public function listingStates(array $productIds): array
    {
        return app(\Extensions\TikTok\Services\TikTok\TikTokListingStates::class)->forProducts($productIds);
    }


    public function listedProductIds(): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ch_tiktok_listings')) {
            return [];
        }

        return \Extensions\TikTok\Models\TikTokListing::query()
            ->whereNotNull('tiktok_product_id')->pluck('product_id')
            ->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    public function listingUrls(array $productIds): array
    {
        $out = [];
        foreach ($productIds as $pid) {
            $out[(int) $pid] = route('ext.tiktok.listings.edit', (int) $pid);
        }

        return $out;
    }

    public function webhookChannel(): string
    {
        return 'tiktok';
    }

    // TikTok Shop signs each push HMAC-SHA256(app_secret, app_key + body) into the Authorization header.
    public function verifyWebhook(\Illuminate\Http\Request $request): bool
    {
        $received = strtolower(trim((string) $request->header('Authorization', '')));
        if ($received === '') {
            return false;
        }

        $body = (string) $request->getContent();
        $tried = [];
        foreach (TikTokStore::query()->orderBy('id')->get() as $store) {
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

    private const ORDER_PUSH_TYPES = ['order_status', 'order_package', 'order_cancellation', 'return_update'];

    private function webhookStore(array $payload): ?TikTokStore
    {
        $shopId = trim((string) ($payload['shop_id'] ?? ''));
        if ($shopId === '') {
            return null;
        }

        return TikTokStore::query()
            ->where('shop_id', $shopId)
            ->orWhere('sandbox_shop_id', $shopId)
            ->orderBy('id')->first();
    }

    public function webhookEventType(array $payload): ?string
    {
        $data = (array) ($payload['data'] ?? []);
        $type = isset($payload['type']) && is_numeric($payload['type']) ? (int) $payload['type'] : null;

        if (isset($data['product_id']) && (isset($data['status']) || isset($data['product_status']))) {
            return 'product_status';
        }

        return match (true) {
            $type === 4 && is_array($data['package_list'] ?? null) => 'order_package',
            $type === 11 && isset($data['order_id']) => 'order_cancellation',
            $type === 12 && isset($data['order_id']) => 'return_update',
            isset($data['order_id']) => 'order_status',
            $type !== null => 'type_' . $type,
            default => null,
        };
    }

    public function handleWebhookEvent(\App\Models\ChannelWebhookEvent $event): string
    {
        $data = (array) ($event->payload['data'] ?? []);

        if ($event->event_type === 'product_status') {
            $productId = (string) $data['product_id'];
            $status = strtoupper(trim((string) ($data['status'] ?? $data['product_status'] ?? '')));
            if ($status === '') {
                return 'product push without a status; nothing applied';
            }
            $n = \Extensions\TikTok\Models\TikTokListing::query()
                ->where('tiktok_product_id', $productId)
                ->update(['live_status' => $status, 'live_checked_at' => now()]);

            return $n > 0
                ? "product {$productId} mirror -> {$status}"
                : "product {$productId} is not linked here; nothing to refresh";
        }

        if (in_array($event->event_type, self::ORDER_PUSH_TYPES, true)) {
            return $this->applyOrderPush($event, $data);
        }

        return 'stored; no handler for ' . ($event->event_type ?? 'this shape') . ' yet';
    }

    private function applyOrderPush(\App\Models\ChannelWebhookEvent $event, array $data): string
    {
        $orderIds = [];
        if ($event->event_type === 'order_package') {
            foreach ((array) ($data['package_list'] ?? []) as $package) {
                foreach ((array) ($package['order_id_list'] ?? []) as $id) {
                    $orderIds[] = trim((string) $id);
                }
            }
        } else {
            $orderIds[] = trim((string) ($data['order_id'] ?? ''));
        }
        $orderIds = array_slice(array_values(array_unique(array_filter($orderIds, fn ($id) => preg_match('/^[0-9]+$/', $id) === 1))), 0, 50);

        $status = trim((string) ($data['order_status'] ?? $data['cancel_status'] ?? $data['return_status'] ?? ''));
        $said = $event->event_type === 'order_package' ? 'a package update' : ($status !== '' ? $status : 'an update');
        $what = count($orderIds) === 1 ? 'order ' . $orderIds[0] : count($orderIds) . ' orders';
        $later = "{$what} moved to {$said} on TikTok Shop; the next order sync applies it (stock rides that path)";

        if ($orderIds === []) {
            return 'order push without an order number; nothing applied';
        }

        $store = $this->webhookStore((array) $event->payload);
        if (! $store) {
            return $later . '. No store here has shop ' . trim((string) ($event->payload['shop_id'] ?? '')) . ' yet';
        }
        if (! $store->apply_order_pushes) {
            return $later;
        }

        $sandbox = $store->mode === 'sandbox';
        $setting = $store->decrypted();
        if (! ($sandbox ? ($setting->sandbox_app_key ?? '') : ($setting->app_key ?? ''))
            || ! ($sandbox ? ($setting->sandbox_app_secret ?? '') : ($setting->app_secret ?? ''))
            || ! ($sandbox ? ($setting->sandbox_access_token ?? '') : ($setting->access_token ?? ''))) {
            return "{$what}: the store is not connected to TikTok Shop; the next sync applies it";
        }
        $expiresAt = $sandbox ? $store->sandbox_expires_at : $store->expires_at;
        if ($expiresAt && $expiresAt->isPast()) {
            return "{$what}: the store's TikTok Shop access has expired; the next sync applies it";
        }

        $lock = \Illuminate\Support\Facades\Cache::lock('tiktok_push_order:' . $store->id . ':' . md5(implode(',', $orderIds)), 120);
        if (! $lock->get()) {
            return "{$what} ({$said}) was being written by another push; left to it";
        }

        try {
            $r = app(\Extensions\TikTok\Commands\TikTokSyncOrders::class)->ingestOrders($store, $orderIds);
        } finally {
            $lock->release();
        }

        if ($r['error'] !== null) {
            return 'failed: ' . $r['error'];
        }
        if ($r['created'] + $r['updated'] === 0) {
            return "failed: TikTok Shop did not return {$what}";
        }

        $tail = $event->event_type === 'return_update' ? '; the return itself arrives with the next return sync' : '';

        return $r['created'] > 0
            ? "{$what} ({$said}) brought in from TikTok Shop{$tail}"
            : "{$what} ({$said}) updated from TikTok Shop{$tail}";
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
            \Illuminate\Support\Facades\Log::warning('TikTok push could not be applied on arrival; webhooks:process will', ['event' => $eventId, 'error' => $e->getMessage()]);
        }
    }

    public function productPresence(array $productIds): array
    {
        return app(\Extensions\TikTok\Services\TikTok\TikTokProductRemover::class)->presence($productIds);
    }

    public function removeProduct(int $productId): array
    {
        return app(\Extensions\TikTok\Services\TikTok\TikTokProductRemover::class)->remove($productId);
    }

    public function strandedProductIds(): array
    {
        return app(\Extensions\TikTok\Services\TikTok\TikTokProductRemover::class)->stranded();
    }

    public function automations(): array
    {
        return [
            ['tiktok:sync-orders', 'Sync Orders', 15, 'minute', ['no_returns' => true]],
            ['tiktok:sync-orders', 'Sync Returns', 30, 'minute', ['returns' => true]],
            ['tiktok:sync-payouts', 'Sync Payouts', 1, 'hour', ['days' => \App\Support\PayoutStatus::DEFAULT_LOOKBACK_DAYS]],
            ['tiktok:push-stock', 'Push Stock', 30, 'minute'],
            ['tiktok:push-price', 'Push Price', 30, 'minute'],
            ['tiktok:refresh-token', 'Refresh Access Token', 12, 'hour'],
            ['tiktok:refresh-listing-status', 'Refresh Listing Status', 30, 'minute'],
        ];
    }
}
