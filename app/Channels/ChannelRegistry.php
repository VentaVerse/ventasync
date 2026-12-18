<?php

namespace App\Channels;

use App\Extensions\ExtensionManager;
use App\Models\User;

class ChannelRegistry
{
    protected array $providers = [];

    public function register(ChannelProvider $provider): void
    {
        $this->providers[$provider->getId()] = $provider;
    }

    public function all(): array
    {
        return $this->providers;
    }

    public function visibleCards(?User $user): array
    {
        $cards = [];

        foreach ($this->providers as $id => $provider) {
            if (!$this->passesGates($id, $user)) {
                continue;
            }

            foreach ($provider->channelCards() as $card) {
                if (!$card instanceof ChannelCard) {
                    continue;
                }
                if ($card->permission && (!$user || !$user->hasPermission($card->permission))) {
                    continue;
                }
                $cards[] = $card;
            }
        }

        return $this->sortByDisplayOrder($cards);
    }

    public function cardsForAuthorisedRequest(?User $user): array
    {
        $cards = [];

        foreach ($this->providers as $id => $provider) {
            if (!$this->passesGates($id, $user)) {
                continue;
            }

            foreach ($provider->channelCards() as $card) {
                if (!$card instanceof ChannelCard) {
                    continue;
                }
                $cards[] = $card;
            }
        }

        return $this->sortByDisplayOrder($cards);
    }

    protected function sortByDisplayOrder(array $cards): array
    {
        $priority = [
            'lazada'    => 1,
            'shopee'    => 2,
            'tiktok'    => 3,
            'shopify'   => 4,
            'ventacart'     => 5,
            'opencart'  => 6,
            'pedallion' => 7,
            'magento'   => 8,
        ];
        $rankFor = function ($id) use ($priority) {
            $base = str_contains((string) $id, ':') ? strstr((string) $id, ':', true) : (string) $id;
            return $priority[$base] ?? 999;
        };

        $indexed = [];
        foreach ($cards as $i => $card) {
            $indexed[] = [$rankFor($card->id), $i, $card];
        }
        usort($indexed, function ($a, $b) {
            return $a[0] === $b[0] ? $a[1] <=> $b[1] : $a[0] <=> $b[0];
        });
        return array_map(fn($t) => $t[2], $indexed);
    }

    public function skuResolvers(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\SkuResolver::class);
    }

    public function skuSyncContributors(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\SkuSyncContributor::class);
    }

    public function credentialRevealer(string $channelId): ?\App\Channels\Contracts\CredentialRevealer
    {
        $provider = $this->providers[$channelId] ?? null;

        return $provider instanceof \App\Channels\Contracts\CredentialRevealer
            ? $provider
            : null;
    }

    public function dashboardContributors(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\DashboardContributor::class);
    }

    public function orderImagesContributors(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\OrderImagesContributor::class);
    }

    public function orderFeesContributors(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\OrderFeesContributor::class);
    }

    public function channelFeeSources(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\ChannelFeeSource::class);
    }

    public function saleLinesSources(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\SaleLinesSource::class);
    }

    public function mobileProviderFor(string $channel): ?\App\Channels\Contracts\MobileMarketplaceProvider
    {
        foreach ($this->providersImplementing(\App\Channels\Contracts\MobileMarketplaceProvider::class) as $provider) {
            if ($provider->mobileChannelSlug() === $channel) {
                return $provider;
            }
        }
        return null;
    }

    public function layoutBannerContributors(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\LayoutBannerContributor::class);
    }

    public function layoutBannerContributorsById(): array
    {
        $out = [];

        foreach ($this->providers as $id => $provider) {
            if ($provider instanceof \App\Channels\Contracts\LayoutBannerContributor
                && $this->passesGates($id, null)) {
                $out[$id] = $provider;
            }
        }

        return $out;
    }

    public function productStockDetailContributors(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\ProductStockDetailContributor::class);
    }

    public function resolveRootRouteResponse(\Illuminate\Http\Request $request): mixed
    {
        foreach ($this->providersImplementing(\App\Channels\Contracts\RootRouteHandler::class) as $handler) {
            $response = $handler->handleRootRoute($request);
            if ($response !== null) {
                return $response;
            }
        }
        return null;
    }

    public function availableChannelOptions(): array
    {
        $options = [];
        foreach ($this->providersImplementing(\App\Channels\Contracts\ChannelOptionsProvider::class) as $provider) {
            foreach ($provider->availableSourceOptions() as $opt) {
                if (is_array($opt) && isset($opt['value'], $opt['label'])) {
                    $options[] = $opt;
                }
            }
        }
        return $options;
    }

    public function productActions(int $productId): array
    {
        $actions = [];
        foreach ($this->providersImplementing(\App\Channels\Contracts\ProductActionContributor::class) as $provider) {
            foreach ($provider->productActions($productId) as $action) {
                if (is_array($action) && isset($action['label'], $action['url'])) {
                    $actions[] = $action;
                }
            }
        }
        return $actions;
    }

    public function resolveChannelLabel(string $source): ?string
    {
        foreach ($this->providersImplementing(\App\Channels\Contracts\ChannelLabelResolver::class) as $resolver) {
            $label = $resolver->resolveSourceLabel($source);
            if ($label !== null) {
                return $label;
            }
        }
        return null;
    }

    public function resolveOrderRef(string $orderChannel, string $channelOrderId): ?array
    {
        if ($orderChannel === '' || $channelOrderId === '') {
            return null;
        }
        foreach ($this->providersImplementing(\App\Channels\Contracts\ChannelOrderRefRenderer::class) as $renderer) {
            $ref = $renderer->renderOrderRef($orderChannel, $channelOrderId);
            if ($ref !== null) {
                return $ref;
            }
        }
        return null;
    }

    protected function providersImplementing(string $contract): array
    {
        $matches = [];

        foreach ($this->providers as $id => $provider) {
            if (!$provider instanceof $contract) {
                continue;
            }
            if (!$this->passesGates($id, null)) {
                continue;
            }
            $matches[] = $provider;
        }

        return $matches;
    }

    public function visibleOrderTabs(?User $user): array
    {
        $tabs = [];
        $catalog = app(\App\Services\PermissionCatalog::class);

        foreach ($this->providers as $id => $provider) {
            if (!$this->passesGates($id, null)) {
                continue;
            }

            $baseId = str_contains($id, ':') ? strstr($id, ':', true) : $id;
            $isChannel = ! str_starts_with($id, 'core:') && $catalog->isChannel($baseId);

            if (! $isChannel && ! $this->passesGates($id, $user)) {
                continue;
            }

            foreach ($provider->orderTabs() as $tab) {
                if (!$tab instanceof OrderTab) {
                    continue;
                }
                if ($isChannel && $user) {
                    $storeId = $this->storeIdOfTab($tab);
                    if (! \App\Support\Fulfillment\FulfillmentAccess::allows($user, $baseId, $storeId, false)) {
                        continue;
                    }
                    $tabs[] = $tab;
                    continue;
                }
                if ($tab->permission && (!$user || !$user->hasPermission($tab->permission))) {
                    continue;
                }
                $tabs[] = $tab;
            }
        }

        return $this->sortByDisplayOrder($tabs);
    }

    public function fulfillmentStores(): array
    {
        $catalog = app(\App\Services\PermissionCatalog::class);
        $out = [];

        foreach ($this->providers as $id => $provider) {
            if (str_contains($id, ':') || ! $catalog->isChannel($id) || ! $this->passesGates($id, null)) {
                continue;
            }

            foreach ($provider->orderTabs() as $tab) {
                $storeId = $tab instanceof OrderTab ? $this->storeIdOfTab($tab) : null;
                if ($storeId === null) {
                    continue;
                }
                $out[$id][$storeId] = [
                    'channel' => $id,
                    'store_id' => $storeId,
                    'label' => $tab->label,
                ];
            }
        }

        $order = array_flip($catalog->channelIds());
        uksort($out, fn ($a, $b) => [$order[$a] ?? 999, $a] <=> [$order[$b] ?? 999, $b]);

        return array_map(fn (array $stores) => array_values($stores), $out);
    }

    private function storeIdOfTab(OrderTab $tab): ?int
    {
        $suffix = str_contains($tab->id, ':') ? substr($tab->id, strpos($tab->id, ':') + 1) : '';

        return $suffix !== '' && ctype_digit($suffix) && (int) $suffix > 0 ? (int) $suffix : null;
    }

    public function storeOptions(): array
    {
        $out = [['key' => \App\Support\StoreKey::MANUAL, 'label' => 'Manual orders', 'channel' => 'VentaSync', 'source' => '', 'store_id' => null]];

        foreach ($this->providers as $id => $provider) {
            if (! $provider instanceof \App\Channels\Contracts\StoreOptionsProvider || ! $this->passesGates($id, null)) {
                continue;
            }
            foreach ($provider->availableStoreOptions() as $opt) {
                unset($opt['permission']);
                $out[] = $opt;
            }
        }

        return $out;
    }

    public function unlistedStoreOptions(?User $user, ?string $from = null, ?string $to = null): array
    {
        $live = [];
        $channels = [];
        foreach ($this->storeOptions() as $opt) {
            $live[$opt['key']] = true;
            if ($opt['source'] !== '') {
                $channels[strstr($opt['source'], ':', true) ?: $opt['source']] ??= $opt['channel'];
            }
        }

        $query = \Illuminate\Support\Facades\DB::table('orders')
            ->where('channel', '<>', '')
            ->whereNotNull('channel')
            ->groupByRaw("channel, store_id, DATE_FORMAT(date_added, '%Y-%m')")
            ->selectRaw("channel, store_id, DATE_FORMAT(date_added, '%Y-%m') AS month, MAX(order_id) AS latest");
        if ($from) {
            $query->where('date_added', '>=', $from . ' 00:00:00');
        }
        if ($to) {
            $query->where('date_added', '<=', $to . ' 23:59:59');
        }

        $rows = [];
        foreach ($query->get() as $r) {
            $id = $r->channel . '|' . $r->store_id;
            $rows[$id] ??= (object) ['channel' => $r->channel, 'store_id' => $r->store_id, 'latest' => 0, 'months' => []];
            $rows[$id]->latest = max($rows[$id]->latest, (int) $r->latest);
            $rows[$id]->months[] = (string) $r->month;
        }
        $rows = collect(array_values($rows));

        $names = $rows->isEmpty() ? collect() : \Illuminate\Support\Facades\DB::table('orders')
            ->whereIn('order_id', $rows->pluck('latest'))->pluck('store_name', 'order_id');

        $extensions = app(ExtensionManager::class);
        $out = [];
        foreach ($rows as $row) {
            $source = (string) $row->channel;
            $channelId = strstr($source, ':', true) ?: $source;
            $storeId = str_contains($source, ':') ? null : (int) $row->store_id;
            if ($storeId === 0) {
                continue;
            }
            $key = \App\Support\StoreKey::of($source, (int) $row->store_id);
            if (isset($live[$key]) || isset($out[$key])) {
                continue;
            }

            $provider = $this->providers[$channelId] ?? null;
            $on = $provider instanceof \App\Channels\Contracts\StoreOptionsProvider && $extensions->isEnabled($channelId);
            if ($on) {
                $channel = $channels[$channelId] ?? (string) ($extensions->getManifest($channelId)['name'] ?? \Illuminate\Support\Str::headline($channelId));
            } else {
                $manifest = $extensions->getManifest($channelId);
                if ($manifest === null) {
                    continue;
                }
                $channel = (string) ($manifest['name'] ?? \Illuminate\Support\Str::headline($channelId));
            }
            if ($user && ! $user->hasPermission($on ? 'view_' . $channelId . '/order' : 'view_sales/order')) {
                continue;
            }

            $name = trim((string) ($names[$row->latest] ?? ''));
            if (str_starts_with(mb_strtolower($name), mb_strtolower($channel) . ':')) {
                $name = trim(mb_substr($name, mb_strlen($channel) + 1));
            }

            $out[$key] = [
                'key' => $key,
                'label' => $name !== '' ? $name : 'Store #' . ($storeId ?? substr($source, strlen($channelId) + 1)),
                'channel' => $channel,
                'source' => $source,
                'store_id' => $storeId,
                'deleted' => $on,
                'channel_off' => ! $on,
                'months' => array_values(array_unique($row->months)),
            ];
        }

        $out = array_values($out);
        usort($out, fn ($a, $b) => [$a['channel'], mb_strtolower($a['label'])] <=> [$b['channel'], mb_strtolower($b['label'])]);

        return $out;
    }

    public function reportStoreOptions(?User $user, ?string $from = null, ?string $to = null, array $selected = []): array
    {
        $fromMonth = $from ? substr($from, 0, 7) : null;
        $toMonth = $to ? substr($to, 0, 7) : null;
        $selected = array_map('strval', $selected);

        $unlisted = array_map(function (array $opt) use ($fromMonth, $toMonth, $selected) {
            $sold = array_filter($opt['months'], fn (string $m) => ($fromMonth === null || $m >= $fromMonth) && ($toMonth === null || $m <= $toMonth));
            $opt['in_period'] = $sold !== [] || in_array($opt['key'], $selected, true);

            return $opt;
        }, $this->unlistedStoreOptions($user));

        return array_merge($this->visibleStoreOptions($user), $unlisted);
    }

    public function visibleStoreOptions(?User $user): array
    {
        $out = [];

        if ($user && ($user->hasPermission('view_sales/order') || $user->hasPermission('manage_sales/order'))) {
            $out[] = ['key' => \App\Support\StoreKey::MANUAL, 'label' => 'Manual orders', 'channel' => 'VentaSync', 'source' => '', 'store_id' => null];
        }

        foreach ($this->providers as $id => $provider) {
            if (! $provider instanceof \App\Channels\Contracts\StoreOptionsProvider || ! $this->passesGates($id, $user)) {
                continue;
            }

            foreach ($provider->availableStoreOptions() as $opt) {
                if (($opt['permission'] ?? '') !== '' && (! $user || ! $user->hasPermission($opt['permission']))) {
                    continue;
                }
                unset($opt['permission']);
                $out[] = $opt;
            }
        }

        return $out;
    }

    protected function passesGates(string $id, ?User $user): bool
    {
        if (str_starts_with($id, 'core:')) {
            return true;
        }

        $baseId = str_contains($id, ':') ? strstr($id, ':', true) : $id;

        if (! app(ExtensionManager::class)->isEnabled($baseId)) {
            return false;
        }

        return $user === null
            || ! app(\App\Services\PermissionCatalog::class)->isChannel($baseId)
            || $user->hasPermission('view_channel/' . $baseId);
    }

    public function listingStateSources(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\ListingStateSource::class);
    }

    public function productRemovers(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\ProductRemover::class);
    }

    public function variationForgetters(): array
    {
        return $this->providersImplementing(\App\Channels\Contracts\VariationForgetter::class);
    }

    public function variationChangeListeners(): array
    {
        return $this->installedImplementing(\App\Channels\Contracts\VariationChangeListener::class);
    }

    protected function installedImplementing(string $contract): array
    {
        $manager = app(ExtensionManager::class);
        $matches = [];

        foreach ($manager->getInstalledIds() as $id) {
            $provider = $this->providers[$id] ?? null;
            if ($provider === null) {
                $class = $manager->getProviderClass($id);
                if ($class === null || !is_subclass_of($class, $contract)) {
                    continue;
                }
                $provider = new $class(app());
            }
            if ($provider instanceof $contract) {
                $matches[$id] = $provider;
            }
        }

        return $matches;
    }

    public function webhookReceiverFor(string $segment): ?\App\Channels\Contracts\WebhookReceiver
    {
        foreach ($this->providersImplementing(\App\Channels\Contracts\WebhookReceiver::class) as $receiver) {
            if ($receiver->webhookChannel() === $segment) {
                return $receiver;
            }
        }

        return null;
    }
}
