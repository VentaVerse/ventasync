<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoApiLog;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;

class MagentoClient
{
    public const PAGE_SIZE = 100;

    public const ALL = 'all';

    public const STOCK_ITEM_ID = 1;

    private static $fake = null;

    private ?int $storeViewId = null;

    private ?string $storeViewsRefusal = null;

    public function __construct(protected MagentoStore $store) {}

    public static function forStore(MagentoStore $store): static
    {
        return self::$fake ? (self::$fake)($store) : new static($store);
    }

    public static function fake(?callable $factory): void
    {
        self::$fake = $factory;
    }

    public function store(): MagentoStore
    {
        return $this->store;
    }

    public function url(string $path, ?string $scope = null): string
    {
        $scope = $scope ?? ((string) $this->store->store_code !== '' ? (string) $this->store->store_code : 'default');

        return rtrim((string) $this->store->base_url, '/') . '/rest/' . rawurlencode($scope) . '/V1/' . ltrim($path, '/');
    }

    private function http(): PendingRequest
    {
        return \App\Support\Net\StoreRequest::to((string) $this->store->base_url)->timeout(30)->connectTimeout(8)
            ->retry(2, 300, fn ($e) => $e instanceof ConnectionException || ($e instanceof RequestException && $e->response->status() >= 500), throw: false)
            ->acceptJson()->withHeaders(['User-Agent' => 'VentaSync/1.0 (+magento)']);
    }

    public function request(string $method, string $path, array $query = [], array $body = [], ?string $scope = null): array
    {
        $method = strtoupper($method);
        $url = $this->url($path, $scope);
        $qs = MagentoOAuth::queryString($query);
        $full = $url . ($qs !== '' ? '?' . $qs : '');
        $started = microtime(true);
        try {
            $req = $this->http();
            if ($this->store->isConnected()) {
                $req = $req->withHeaders(['Authorization' => MagentoOAuth::header(
                    $method, $url, $query,
                    (string) $this->store->consumer_key, (string) $this->store->consumer_secret,
                    (string) $this->store->access_token, (string) $this->store->access_token_secret,
                )]);
            }
            $resp = match ($method) {
                'GET' => $req->get($full),
                'DELETE' => $req->delete($full),
                'PUT' => $req->asJson()->put($full, $body),
                default => $req->asJson()->post($full, $body),
            };
            $json = $resp->json();
            $result = ['ok' => $resp->successful(), 'status' => $resp->status(), 'body' => $json ?? $resp->body(), 'headers' => $resp->headers()];
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'status' => 0, 'body' => ['code' => 'transport', 'message' => \App\Support\TransportError::plain($e, 'Magento')], 'headers' => []];
        }
        MagentoApiLog::safeCreate([
            'store_id' => $this->store->id,
            'method' => $method,
            'endpoint' => mb_substr(($scope ? $scope . ':' : '') . $path . ($qs !== '' ? '?' . rawurldecode($qs) : ''), 0, 500),
            'status_code' => (int) $result['status'],
            'response_time_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_body' => ['body' => self::withoutPictures($body)],
            'response_body' => is_array($result['body']) ? self::trimTrace($result['body']) : ['raw' => mb_substr((string) $result['body'], 0, 2000)],
            'ok' => $result['ok'],
        ]);

        return $result;
    }

    public function get(string $path, array $query = [], ?string $scope = null): array
    {
        return $this->request('GET', $path, $query, [], $scope);
    }

    public function post(string $path, array $body = [], ?string $scope = null): array
    {
        return $this->request('POST', $path, [], $body, $scope);
    }

    public function put(string $path, array $body = [], ?string $scope = null): array
    {
        return $this->request('PUT', $path, [], $body, $scope);
    }

    public function delete(string $path, ?string $scope = null): array
    {
        return $this->request('DELETE', $path, [], [], $scope);
    }

    public static function search(array $filters = [], int $page = 1, int $pageSize = self::PAGE_SIZE, array $sort = []): array
    {
        $criteria = ['pageSize' => max(1, min(300, $pageSize)), 'currentPage' => max(1, $page)];
        foreach (array_values($filters) as $i => [$field, $value, $condition]) {
            $criteria['filter_groups'][$i]['filters'][0] = ['field' => $field, 'value' => $value, 'condition_type' => $condition];
        }
        foreach (array_values($sort) as $i => [$field, $direction]) {
            $criteria['sortOrders'][$i] = ['field' => $field, 'direction' => strtoupper($direction)];
        }

        return ['searchCriteria' => $criteria];
    }

    public function totalPages(array $result, int $pageSize = self::PAGE_SIZE): int
    {
        $total = (int) (is_array($result['body'] ?? null) ? ($result['body']['total_count'] ?? 0) : 0);

        return max(1, (int) ceil($total / max(1, $pageSize)));
    }

    public static function sku(string $sku): string
    {
        return rawurlencode($sku);
    }

    public function ping(): array
    {
        $none = ['magento_version' => null, 'currency' => null, 'website_id' => null];
        if (! $this->store->isConnected()) {
            return ['ok' => false, 'message' => 'No keys saved. Create an Integration in Magento under System > Integrations, activate it, and save its four values here.'] + $none;
        }
        $r = $this->get('store/storeConfigs');
        if ($r['ok'] && is_array($r['body'])) {
            $code = (string) $this->store->store_code ?: 'default';
            $view = collect($r['body'])->firstWhere('code', $code) ?? ($r['body'][0] ?? null);
            if (! is_array($view)) {
                return ['ok' => false, 'message' => 'The store answers but has no store view called "' . $code . '".'] + $none;
            }
            $version = $this->version();

            return [
                'ok' => true,
                'message' => trim(($version ?: 'Magento') . ', store view ' . ($view['code'] ?? $code) . ', currency ' . ($view['base_currency_code'] ?? '?') . '.'),
                'magento_version' => $version,
                'currency' => $view['base_currency_code'] ?? null,
                'website_id' => isset($view['website_id']) ? (int) $view['website_id'] : null,
            ];
        }
        if (in_array((int) $r['status'], [401, 403], true)) {
            return ['ok' => false, 'message' => 'The store answers but refuses the keys: ' . MagentoAnswer::text($r) . ' Check the Integration is active and allowed these resources.'] + $none;
        }

        return ['ok' => false, 'message' => 'No Magento REST API answered at ' . $this->store->host() . '. Check the store URL.'] + $none;
    }

    private function version(): ?string
    {
        try {
            $resp = $this->http()->get(rtrim((string) $this->store->base_url, '/') . '/magento_version');
            $text = trim((string) $resp->body());

            return $resp->successful() && str_starts_with($text, 'Magento/') ? mb_substr($text, 0, 64) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function listCategories(int $page = 1): array
    {
        return $this->get('categories/list', self::search([], $page, 300, [['entity_id', 'ASC']]));
    }

    public function storeViewId(): ?int
    {
        if ($this->storeViewId !== null) {
            return $this->storeViewId;
        }
        $r = $this->get('store/storeViews');
        $this->storeViewsRefusal = $r['ok'] ? null : MagentoAnswer::text($r);
        if (! $r['ok'] || ! is_array($r['body'])) {
            return null;
        }
        $code = (string) $this->store->store_code ?: 'default';
        $view = collect($r['body'])->first(fn ($v) => is_array($v) && (string) ($v['code'] ?? '') === $code && isset($v['id']));

        return $view ? $this->storeViewId = (int) $view['id'] : null;
    }

    public function storeViewsRefusal(): ?string
    {
        return $this->storeViewsRefusal;
    }

    public function rootCategoryId(): ?int
    {
        $views = $this->get('store/storeViews');
        $groups = $this->get('store/storeGroups');
        if (! $views['ok'] || ! $groups['ok'] || ! is_array($views['body']) || ! is_array($groups['body'])) {
            return null;
        }
        $code = (string) $this->store->store_code ?: 'default';
        $view = collect($views['body'])->firstWhere('code', $code);
        $group = $view ? collect($groups['body'])->firstWhere('id', (int) ($view['store_group_id'] ?? 0)) : null;

        return $group ? (int) ($group['root_category_id'] ?? 0) ?: null : null;
    }

    private static function withoutPictures(array $body): array
    {
        array_walk_recursive($body, function (&$v, $k) {
            if ($k === 'base64_encoded_data' && is_string($v)) {
                $v = '[' . strlen($v) . ' bytes]';
            }
        });

        return $body;
    }

    private static function trimTrace(array $body): array
    {
        unset($body['trace']);

        return $body;
    }
}
