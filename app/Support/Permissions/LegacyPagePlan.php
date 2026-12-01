<?php

namespace App\Support\Permissions;

/**
 * The per-controller permissions before pages, and the page each one became.
 * Frozen: the migration that turns them into pages reads it, so it never changes.
 * LEGACY: old base key => [the pages it maps to, whether it had a manage tier].
 * MAIN: page => the old key behind the page's menu route.
 * A page is Read/Write only when every writable old key behind it was held at manage;
 * any other grant behind it gives Read, and a part-held write is listed for the owner.
 */
class LegacyPagePlan
{
    public const LEGACY = [
        'api/catalog' => [['catalog/product'], false],
        'audit/activity_log' => [['audit/activity_log'], true],
        'catalog/brand' => [['catalog/brand'], true],
        'catalog/category' => [['catalog/category'], true],
        'catalog/product' => [['catalog/product'], true],
        'catalog/product_image' => [['catalog/media'], true],
        'catalog/product_variation' => [['catalog/product'], true],
        'catalog/product_video' => [['catalog/product'], true],
        'finance/petty_cash_ledger' => [['finance/petty_cash'], true],
        'finance/petty_cash_settings' => [['finance/petty_cash'], true],
        'lazada/api_explorer' => [['channel/lazada'], true],
        'lazada/brand' => [['channel/lazada'], true],
        'lazada/category' => [['channel/lazada'], true],
        'lazada/category_attribute' => [['channel/lazada'], true],
        'lazada/dashboard' => [['channel/lazada'], false],
        'lazada/description_template' => [['channel/lazada'], true],
        'lazada/order' => [['channel/lazada'], true],
        'lazada/product' => [['channel/lazada'], true],
        'lazada/settings' => [['channel/lazada'], true],
        'lazada/voucher' => [['channel/lazada'], true],
        'lazada/watermark_template' => [['channel/lazada'], true],
        'magento/category' => [['channel/magento'], true],
        'magento/dashboard' => [['channel/magento'], false],
        'magento/description_template' => [['channel/magento'], true],
        'magento/listing' => [['channel/magento'], true],
        'magento/order' => [['channel/magento'], true],
        'magento/settings' => [['channel/magento'], true],
        'magento/watermark_template' => [['channel/magento'], true],
        'mcp/overview' => [['mcp/ai_tools'], true],
        'mobileapp/settings' => [['settings/extension'], true],
        'opencart/category' => [['channel/opencart'], true],
        'opencart/dashboard' => [['channel/opencart'], false],
        'opencart/description_template' => [['channel/opencart'], true],
        'opencart/import' => [['channel/opencart'], true],
        'opencart/listing' => [['channel/opencart'], true],
        'opencart/order' => [['channel/opencart'], false],
        'opencart/review' => [['catalog/review'], true],
        'opencart/settings' => [['channel/opencart'], true],
        'opencart/watermark_template' => [['channel/opencart'], true],
        'pedallion/category' => [['channel/pedallion'], true],
        'pedallion/dashboard' => [['channel/pedallion'], false],
        'pedallion/description_template' => [['channel/pedallion'], true],
        'pedallion/listing' => [['channel/pedallion'], true],
        'pedallion/order' => [['channel/pedallion'], true],
        'pedallion/payout' => [['channel/pedallion'], false],
        'pedallion/return' => [['channel/pedallion'], false],
        'pedallion/settings' => [['channel/pedallion'], true],
        'pedallion/watermark_template' => [['channel/pedallion'], true],
        'purchasing/purchase_order' => [['purchasing/purchase_order'], true],
        'purchasing/reorder' => [['purchasing/reorder'], true],
        'purchasing/supplier' => [['purchasing/supplier'], true],
        'reports/report' => [['reports/orders', 'reports/products', 'reports/payouts', 'reports/categories', 'reports/fees', 'reports/stock'], false],
        'sales/order' => [['sales/order'], true],
        'sales/order_payment' => [['sales/order_payment'], true],
        'settings/api_client' => [['settings/api_client'], true],
        'settings/currency' => [['settings/currency'], true],
        'settings/error_log' => [['settings/error_log'], true],
        'settings/extension' => [['settings/extension'], true],
        'settings/fulfillment' => [['settings/fulfillment'], true],
        'settings/invoice' => [['settings/invoice'], true],
        'settings/order_status' => [['settings/order_status'], true],
        'settings/setting' => [['settings/general', 'settings/branding', 'settings/email', 'settings/scheduled_task'], true],
        'settings/tax' => [['settings/tax'], true],
        'settings/user' => [['settings/user'], true],
        'settings/user_group' => [['settings/user_group'], true],
        'shopee/api_explorer' => [['channel/shopee'], true],
        'shopee/category' => [['channel/shopee'], true],
        'shopee/category_attribute' => [['channel/shopee'], true],
        'shopee/dashboard' => [['channel/shopee'], false],
        'shopee/description_template' => [['channel/shopee'], true],
        'shopee/logistics' => [['channel/shopee'], true],
        'shopee/order' => [['channel/shopee'], true],
        'shopee/product' => [['channel/shopee'], true],
        'shopee/settings' => [['channel/shopee'], true],
        'shopee/voucher' => [['channel/shopee'], true],
        'shopee/watermark_template' => [['channel/shopee'], true],
        'shopify/dashboard' => [['channel/shopify'], false],
        'shopify/import' => [['channel/shopify'], true],
        'shopify/order' => [['channel/shopify'], true],
        'shopify/settings' => [['channel/shopify'], true],
        'tiktok/api_explorer' => [['channel/tiktok'], true],
        'tiktok/category' => [['channel/tiktok'], true],
        'tiktok/coupon' => [['channel/tiktok'], true],
        'tiktok/dashboard' => [['channel/tiktok'], false],
        'tiktok/description_template' => [['channel/tiktok'], true],
        'tiktok/listing' => [['channel/tiktok'], true],
        'tiktok/order' => [['channel/tiktok'], true],
        'tiktok/product' => [['channel/tiktok'], true],
        'tiktok/settings' => [['channel/tiktok'], true],
        'tiktok/watermark_template' => [['channel/tiktok'], true],
        'ventacart/category' => [['channel/ventacart'], true],
        'ventacart/dashboard' => [['channel/ventacart'], false],
        'ventacart/description_template' => [['channel/ventacart'], true],
        'ventacart/listing' => [['channel/ventacart'], true],
        'ventacart/order' => [['channel/ventacart'], true],
        'ventacart/review' => [['channel/ventacart'], true],
        'ventacart/settings' => [['channel/ventacart'], true],
        'ventacart/watermark_template' => [['channel/ventacart'], true],
        'warehousing/warehouse' => [['warehousing/warehouse'], true],
        'warehousing/warehouse_stock' => [['warehousing/warehouse_stock'], true],
        'warehousing/warehouse_transfer' => [['warehousing/warehouse_transfer'], true],
        'woocommerce/category' => [['channel/woocommerce'], true],
        'woocommerce/dashboard' => [['channel/woocommerce'], false],
        'woocommerce/description_template' => [['channel/woocommerce'], true],
        'woocommerce/listing' => [['channel/woocommerce'], true],
        'woocommerce/order' => [['channel/woocommerce'], true],
        'woocommerce/review' => [['channel/woocommerce'], true],
        'woocommerce/settings' => [['channel/woocommerce'], true],
        'woocommerce/watermark_template' => [['channel/woocommerce'], true],
    ];

    public const MAIN = [
        'sales/order' => 'sales/order',
        'sales/order_payment' => 'sales/order_payment',
        'catalog/product' => 'catalog/product',
        'catalog/category' => 'catalog/category',
        'catalog/brand' => 'catalog/brand',
        'catalog/media' => 'catalog/product_image',
        'catalog/review' => 'opencart/review',
        'purchasing/purchase_order' => 'purchasing/purchase_order',
        'purchasing/supplier' => 'purchasing/supplier',
        'purchasing/reorder' => 'purchasing/reorder',
        'warehousing/warehouse_transfer' => 'warehousing/warehouse_transfer',
        'warehousing/warehouse_stock' => 'warehousing/warehouse_stock',
        'warehousing/warehouse' => 'warehousing/warehouse',
        'reports/orders' => 'reports/report',
        'reports/products' => 'reports/report',
        'reports/categories' => 'reports/report',
        'reports/fees' => 'reports/report',
        'reports/payouts' => 'reports/report',
        'reports/stock' => 'reports/report',
        'finance/petty_cash' => 'finance/petty_cash_ledger',
        'audit/activity_log' => 'audit/activity_log',
        'mcp/ai_tools' => 'mcp/overview',
        'settings/general' => 'settings/setting',
        'settings/branding' => 'settings/setting',
        'settings/email' => 'settings/setting',
        'settings/currency' => 'settings/currency',
        'settings/tax' => 'settings/tax',
        'settings/order_status' => 'settings/order_status',
        'settings/fulfillment' => 'settings/fulfillment',
        'settings/invoice' => 'settings/invoice',
        'settings/user' => 'settings/user',
        'settings/user_group' => 'settings/user_group',
        'settings/api_client' => 'settings/api_client',
        'settings/scheduled_task' => 'settings/setting',
        'settings/error_log' => 'settings/error_log',
        'settings/extension' => 'settings/extension',
        'channel/lazada' => 'lazada/dashboard',
        'channel/shopee' => 'shopee/dashboard',
        'channel/tiktok' => 'tiktok/dashboard',
        'channel/ventacart' => 'ventacart/dashboard',
        'channel/opencart' => 'opencart/dashboard',
        'channel/pedallion' => 'pedallion/dashboard',
        'channel/magento' => 'magento/dashboard',
        'channel/woocommerce' => 'woocommerce/dashboard',
        'channel/shopify' => 'shopify/dashboard',
    ];

    public const CHANNELS = ['lazada', 'shopee', 'tiktok', 'ventacart', 'opencart', 'pedallion', 'magento', 'woocommerce', 'shopify'];

    public const VIEW_ONLY = ['dashboard', 'reports/orders', 'reports/products', 'reports/categories', 'reports/fees', 'reports/payouts', 'reports/stock'];

    public const IGNORED_AREAS = ['api', 'api_v1'];

    public const IGNORED = [
        'settings/settings_hub' => 'the Settings hub now opens for anyone who can read a settings page',
        'purchasing/api_purchasing_api' => 'API door, gated by API scopes, never by these rows',
        'reports/api_report_api' => 'API door, gated by API scopes, never by these rows',
        'warehousing/api_warehousing_api' => 'API door, gated by API scopes, never by these rows',
        'ventacart/api_venta_cart_order_api' => 'app door, gated by perm: middleware, never by this row',
    ];

    public static function pages(): array
    {
        $pages = ['dashboard', 'fulfillment'];

        foreach (self::MAIN as $page => $legacy) {
            $pages[] = $page;
        }

        foreach (self::CHANNELS as $id) {
            $pages[] = 'channel/' . $id;
        }

        return array_values(array_unique($pages));
    }

    public static function keys(): array
    {
        $keys = [];

        foreach (self::pages() as $page) {
            $keys[] = 'view_' . $page;

            if (! in_array($page, self::VIEW_ONLY, true)) {
                $keys[] = 'manage_' . $page;
            }
        }

        return $keys;
    }

    public static function isPageKey(string $key): bool
    {
        return in_array($key, self::keys(), true);
    }

    public static function contributors(string $legacy): array
    {
        if (isset(self::LEGACY[$legacy])) {
            return self::LEGACY[$legacy][0];
        }

        $area = strstr($legacy, '/', true);

        if ($area !== false && in_array($area, self::CHANNELS, true) && ! isset(self::IGNORED[$legacy])) {
            return ['channel/' . $area];
        }

        return [];
    }

    public static function behind(string $page): array
    {
        $keys = [];

        foreach (self::LEGACY as $base => [$pages, $hasManage]) {
            if (in_array($page, $pages, true)) {
                $keys[$base] = $hasManage;
            }
        }

        return $keys;
    }

    public static function plan(array $heldKeys): array
    {
        $held = [];
        $direct = [];
        $ignored = [];
        $unknown = [];
        $packsOrders = false;

        foreach ($heldKeys as $key) {
            if (! preg_match('/^(view|manage)_(.+)$/', $key, $m)) {
                $unknown[] = $key;
                continue;
            }

            [, $tier, $base] = $m;
            $area = strstr($base, '/', true);

            if ($tier === 'manage' && in_array($area, self::CHANNELS, true) && $base === $area . '/order') {
                $packsOrders = true;
            }

            if (isset(self::IGNORED[$base]) || in_array($area, self::IGNORED_AREAS, true)) {
                $ignored[] = $key;
                continue;
            }

            if (self::contributors($base) === []) {
                if (in_array($base, self::pages(), true)) {
                    $direct[$base] = ($direct[$base] ?? 'read') === 'rw' || $tier === 'manage' ? 'rw' : 'read';
                } else {
                    $unknown[] = $key;
                }
                continue;
            }

            $held[$base] = ($held[$base] ?? 'read') === 'rw' || $tier === 'manage' ? 'rw' : 'read';
        }

        $byPage = [];

        foreach ($held as $base => $level) {
            foreach (self::contributors($base) as $page) {
                $byPage[$page][$base] = $level;
            }
        }

        $levels = [];
        $partial = [];

        foreach ($byPage as $page => $bases) {
            $writable = array_keys(array_filter(self::behind($page)));

            foreach (array_keys($bases) as $base) {
                if (! isset(self::LEGACY[$base]) && ! in_array($base, $writable, true)) {
                    $writable[] = $base;
                }
            }

            $managed = array_keys(array_filter($bases, fn ($l) => $l === 'rw'));
            $missing = array_values(array_diff($writable, $managed));
            sort($managed);
            sort($missing);
            $full = ! in_array($page, self::VIEW_ONLY, true) && $writable !== [] && $missing === [];

            $levels[$page] = $full ? 'rw' : 'read';

            if (! $full && $managed !== []) {
                $partial[$page] = ['held' => $managed, 'missing' => $missing];
            }
        }

        foreach ($direct as $page => $level) {
            if (! isset($levels[$page]) || $level === 'rw') {
                $levels[$page] = in_array($page, self::VIEW_ONLY, true) ? 'read' : $level;
            }
        }

        $levels['dashboard'] = 'read';

        $packs = $packsOrders || ($direct['fulfillment'] ?? null) === 'rw';
        foreach ($levels as $page => $level) {
            if ($level === 'rw' && str_starts_with($page, 'channel/')) {
                $packs = true;
            }
        }
        $levels['fulfillment'] = $packs ? 'rw' : 'read';

        ksort($levels);
        ksort($partial);

        return [
            'levels' => $levels,
            'partial' => $partial,
            'ignored' => $ignored,
            'unknown' => $unknown,
        ];
    }

    public static function readableBefore(array $heldKeys): array
    {
        $pages = ['dashboard', 'fulfillment'];

        foreach ($heldKeys as $key) {
            if (! preg_match('/^(view|manage)_(.+)$/', $key, $m)) {
                continue;
            }

            $area = strstr($m[2], '/', true);

            if (isset(self::IGNORED[$m[2]]) || in_array($area, self::IGNORED_AREAS, true)) {
                continue;
            }

            foreach (self::contributors($m[2]) as $page) {
                $pages[] = $page;
            }
        }

        return array_values(array_unique($pages));
    }
}
