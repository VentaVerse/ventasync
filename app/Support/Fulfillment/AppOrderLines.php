<?php

namespace App\Support\Fulfillment;

use App\Support\CatalogVariations;
use App\Support\LineImage;
use App\Support\OrderSnapshot;

final class AppOrderLines
{
    public static function rows(iterable $orders, callable $row): array
    {
        self::warm($orders);
        try {
            $rows = [];
            foreach ($orders as $order) {
                $rows[] = $row($order);
            }

            return $rows;
        } finally {
            LineImage::forget();
        }
    }

    private static function warm(iterable $orders): void
    {
        $skus = [];
        $salesOrders = [];
        foreach ($orders as $order) {
            $salesOrders[] = (int) ($order->sales_order_id ?? 0);
            foreach ($order->products as $line) {
                $skus[] = (string) ($line->sku ?? '');
            }
        }

        LineImage::forget();
        LineImage::warm($skus);
        CatalogVariations::forSkus($skus);
        OrderSnapshot::warm($salesOrders);
    }
}
