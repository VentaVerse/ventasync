<?php

namespace Extensions\OpenCart\Services\OpenCart;

use Extensions\OpenCart\Models\OpenCartStore;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Log;

class OpenCartClient
{
    private OpenCartStore $store;

    public function __construct(OpenCartStore $store)
    {
        $this->store = $store;
    }

    private function http(bool $retry = true): PendingRequest
    {
        return \App\Support\Net\StoreRequest::to((string) $this->store->base_url)->timeout(30)->connectTimeout(5)
            ->retry($retry ? 2 : 1, 300)
            ->withHeaders([
                'X-ERP-API-Key' => $this->store->api_key,
                'Accept'        => 'application/json',
            ]);
    }

    public static function errorText(mixed $error, string $fallback): string
    {
        if (is_array($error)) {
            $first = null;
            array_walk_recursive($error, function ($v) use (&$first) {
                if ($first === null && is_scalar($v) && trim((string) $v) !== '') {
                    $first = (string) $v;
                }
            });
            $error = $first ?? ($error === [] ? null : json_encode($error));
        }

        return is_scalar($error) && trim((string) $error) !== '' ? trim((string) $error) : $fallback;
    }

    private function url(string $route, array $params = []): string
    {
        $base = rtrim($this->store->base_url, '/');

        $params['route'] = $route;

        return $base . '/index.php?' . http_build_query($params);
    }

    public function get(string $route, array $params = []): array
    {
        try {
            $resp = $this->http()->get($this->url($route, $params));

            return [
                'status' => $resp->status(),
                'ok'     => $resp->ok(),
                'body'   => $resp->json() ?? [],
            ];
        } catch (\Throwable $e) {
            Log::error('OpenCart API GET failed', [
                'route' => $route,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 0,
                'ok'     => false,
                'body'   => ['error' => $e->getMessage()],
            ];
        }
    }

    public function post(string $route, array $data = [], array $queryParams = [], bool $retry = true): array
    {
        try {
            $resp = $this->http($retry)->asJson()->post($this->url($route, $queryParams), $data);

            return [
                'status' => $resp->status(),
                'ok'     => $resp->ok(),
                'body'   => $resp->json() ?? [],
            ];
        } catch (\Throwable $e) {
            Log::error('OpenCart API POST failed', [
                'route' => $route,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 0,
                'ok'     => false,
                'body'   => ['error' => $e->getMessage()],
            ];
        }
    }

    public function ping(): array
    {
        return $this->get('api/erp/ping');
    }

    public function getProducts(int $page = 1, int $limit = 100, ?string $modifiedSince = null, ?int $productId = null): array
    {
        $params = ['page' => $page, 'limit' => $limit];
        if ($modifiedSince) {
            $params['modified_since'] = $modifiedSince;
        }
        if ($productId) {
            $params['product_id'] = $productId;
        }
        return $this->get('api/erp/products', $params);
    }

    public function getOrders(int $page = 1, int $limit = 100, ?string $modifiedSince = null, ?string $modifiedBefore = null): array
    {
        $params = ['page' => $page, 'limit' => $limit];
        if ($modifiedSince) {
            $params['modified_since'] = $modifiedSince;
        }
        if ($modifiedBefore) {
            $params['modified_before'] = $modifiedBefore;
        }
        return $this->get('api/erp/orders', $params);
    }

    public function getCategories(bool $activeOnly = false): array
    {
        return $this->get('api/erp/categories', $activeOnly ? ['active_only' => 1] : []);
    }

    public function createProduct(array $data): array
    {
        return $this->post('api/erp/product_create', $data, [], false);
    }

    public function updateProduct(int $productId, array $data): array
    {
        $data['product_id'] = $productId;
        return $this->post('api/erp/product_update', $data);
    }

    public function bulkUpdateProducts(array $products): array
    {
        return $this->post('api/erp/product_bulk_update', ['products' => $products]);
    }

    public function getOrderStatuses(): array
    {
        return $this->get('api/erp/order_statuses');
    }

    public function createReview(array $data): array
    {
        return $this->post('api/erp/review_create', $data);
    }
}
