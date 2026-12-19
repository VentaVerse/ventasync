<?php

namespace Tests\Support;

use App\Models\Admin\Permission;
use App\Models\User;
use App\Support\Fulfillment\FulfillmentAccess;
use App\Support\FulfillmentBadge;
use Illuminate\Support\Facades\DB;

trait GrantsFulfillment
{
    private array $fulfillmentStoreModels = [
        'shopee' => \Extensions\Shopee\Models\ShopeeStore::class,
        'lazada' => \Extensions\Lazada\Models\LazadaStore::class,
        'tiktok' => \Extensions\TikTok\Models\TikTokStore::class,
        'ventacart' => \Extensions\VentaCart\Models\VentaCartStore::class,
        'magento' => \Extensions\Magento\Models\MagentoStore::class,
        'opencart' => \Extensions\OpenCart\Models\OpenCartStore::class,
        'woocommerce' => \Extensions\WooCommerce\Models\WooCommerceStore::class,
        'shopify' => \Extensions\Shopify\Models\ShopifyStore::class,
        'pedallion' => \Extensions\pedallion\Models\PedallionStore::class,
    ];

    protected function fulfillChannelRoots(User $user): User
    {
        $levels = [];

        foreach ($user->userGroup->permissions()->pluck('key') as $key) {
            if (preg_match('#^(view|manage)_channel/([a-z0-9_]+)$#', (string) $key, $m)) {
                $levels[$m[2]] = $m[1] === 'manage' || ($levels[$m[2]] ?? null) === FulfillmentAccess::PACK
                    ? FulfillmentAccess::PACK : FulfillmentAccess::ORDERS;
            }
        }

        foreach ($levels as $channel => $level) {
            $this->grantEveryStore($user, $channel, $level);
        }

        return $user;
    }

    protected function fulfillEveryChannelRoot(): void
    {
        foreach (User::query()->with('userGroup')->get() as $user) {
            if ($user->userGroup !== null && ! $user->isAdministrator()) {
                $this->fulfillChannelRoots($user);
            }
        }
    }

    protected function grantEveryStore(User $user, string $channel, string $level = FulfillmentAccess::PACK): User
    {
        $this->openFulfillment($user, $level === FulfillmentAccess::PACK ? 'manage' : 'view');
        $model = $this->fulfillmentStoreModels[$channel] ?? null;

        if ($model !== null && class_exists($model) && \Illuminate\Support\Facades\Schema::hasTable((new $model)->getTable())) {
            foreach ($model::query()->pluck('id') as $storeId) {
                $this->assignFulfillment($user, $channel, (int) $storeId, $level);
            }
        }

        return $user;
    }

    protected function openFulfillment(User $user, string $door = 'manage'): User
    {
        $keys = $door === 'manage' ? ['view_fulfillment', 'manage_fulfillment'] : ['view_fulfillment'];
        $ids = array_map(fn (string $key) => Permission::firstOrCreate(['key' => $key])->id, $keys);

        $user->userGroup->permissions()->syncWithoutDetaching($ids);
        FulfillmentAccess::forget($user);

        return $user;
    }

    protected function assignFulfillment(User $user, string $channel, int $storeId, string $level = FulfillmentAccess::PACK): User
    {
        DB::table('fulfillment_access')->upsert(
            [['user_id' => $user->id, 'channel' => $channel, 'store_id' => $storeId, 'level' => $level, 'created_at' => now(), 'updated_at' => now()]],
            ['user_id', 'channel', 'store_id'],
            ['level', 'updated_at'],
        );
        FulfillmentAccess::forget($user);
        FulfillmentBadge::forget($user);

        return $user;
    }

    protected function grantFulfillment(User $user, string $channel, int $storeId, string $level = FulfillmentAccess::PACK): User
    {
        $this->openFulfillment($user, $level === FulfillmentAccess::PACK ? 'manage' : 'view');

        return $this->assignFulfillment($user, $channel, $storeId, $level);
    }
}
