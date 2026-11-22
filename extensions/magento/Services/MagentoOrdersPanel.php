<?php

namespace Extensions\Magento\Services;

use Extensions\Magento\Models\MagentoOrder;
use Extensions\Magento\Models\MagentoOrderStatusMap;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MagentoOrdersPanel
{
    private array $sortable = ['sales_order_id', 'magento_order_id', 'magento_order_number', 'customer_name', 'status', 'payment_method_title', 'total', 'tracking_number', 'order_created_at'];

    public function build(Request $request, int $storeId): array
    {
        $sort = in_array($request->input('sort'), $this->sortable, true) ? (string) $request->input('sort') : 'order_created_at';
        $dir = in_array($request->input('dir'), ['asc', 'desc'], true) ? (string) $request->input('dir') : 'desc';
        $status = strtolower(trim((string) $request->input('status', '')));
        if (! in_array($status, MagentoOrderStatusMap::STATUSES, true)) {
            $status = '';
        }

        $statusCounts = MagentoOrder::query()->where('store_id', $storeId)
            ->selectRaw('status, COUNT(*) as cnt')->groupBy('status')->pluck('cnt', 'status');
        $counts = [];
        foreach (MagentoOrderStatusMap::STATUSES as $s) {
            $counts[$s] = (int) ($statusCounts[$s] ?? 0);
        }

        $query = MagentoOrder::query()->where('store_id', $storeId)->with('products')->orderBy($sort, $dir);
        if ($sort !== 'magento_order_id') {
            $query->orderBy('magento_order_id', 'desc');
        }
        if ($status !== '') {
            $query->where('status', $status);
        }
        $q = $request->filled('q') ? (string) $request->input('q') : '';
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('customer_name', 'like', "%{$q}%")
                    ->orWhere('magento_order_id', $q)
                    ->orWhere('magento_order_number', $q)
                    ->orWhere('customer_email', 'like', "%{$q}%")
                    ->orWhere('tracking_number', 'like', "%{$q}%")
                    ->orWhereHas('products', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"));
            });
        }
        $placedFrom = trim((string) $request->input('placed_from', ''));
        $placedTo = trim((string) $request->input('placed_to', ''));
        if ($placedFrom !== '') {
            $query->whereDate('order_created_at', '>=', $placedFrom);
        }
        if ($placedTo !== '') {
            $query->whereDate('order_created_at', '<=', $placedTo);
        }
        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 10;
        }
        $orders = $query->paginate($perPage)->withQueryString();
        $storeLabel = (string) (MagentoStore::query()->where('id', $storeId)->value('store_name') ?: ('Magento #' . $storeId));

        return [
            'orders' => $orders,
            'status_counts' => $counts,
            'total_count' => (int) $statusCounts->sum(),
            'sort' => $sort,
            'dir' => $dir,
            'storeId' => $storeId,
            'storeLabel' => $storeLabel,
            'per_page' => $perPage,
            'wcImages' => $this->imagesForOrders($orders->getCollection()),
            'filters' => ['q' => $q, 'status' => $status, 'placed_from' => $placedFrom, 'placed_to' => $placedTo],
        ];
    }

    private function imagesForOrders($orders): array
    {
        $skus = [];
        foreach ($orders as $order) {
            foreach ($order->products ?? [] as $product) {
                $sku = trim((string) $product->sku);
                if ($sku !== '') {
                    $skus[$sku] = true;
                }
            }
        }
        if ($skus === []) {
            return [];
        }
        $skus = array_keys($skus);
        $resolved = \App\Support\CatalogImages::forSkus($skus);
        $linked = [];
        $linkIds = DB::table('ch_magento_listing_links')->whereIn('sku', $skus)->pluck('product_id', 'sku')->all();
        if ($linkIds !== []) {
            $images = DB::table('products')->whereIn('product_id', array_values($linkIds))
                ->where('image', '!=', '')->whereNotNull('image')->pluck('image', 'product_id')->all();
            foreach ($linkIds as $sku => $productId) {
                if (isset($images[$productId])) {
                    $linked[(string) $sku] = $images[$productId];
                }
            }
        }

        return $resolved + $linked;
    }
}
