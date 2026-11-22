<?php

namespace Extensions\Magento\Services\Magento;

use App\Services\Orders\SaleLines\AbstractSaleLines;

final class MagentoSaleLines extends AbstractSaleLines
{
    private const FEE = 'magento_fee';

    protected function isComplete(): bool
    {
        return $this->has('total');
    }

    protected function subtotalTitle(): string
    {
        return 'Items Subtotal';
    }

    protected function subtotal(float $itemsSubtotal): float
    {
        $items = is_array($this->data['line_items'] ?? null) ? $this->data['line_items'] : [];
        if ($items === []) {
            return $itemsSubtotal;
        }

        return round(array_sum(array_map(fn ($item) => (float) (is_array($item) ? ($item['subtotal'] ?? 0) : 0), $items)), 2);
    }

    protected function definitions(): array
    {
        return [
            self::SELLER_VOUCHER => ['title' => $this->couponTitle(), 'field' => 'discount_total', 'sign' => -1],
            self::SHIPPING => ['title' => 'Shipping', 'field' => 'shipping_total', 'sign' => 1, 'standard' => true],
            self::TAX => ['title' => 'Tax', 'field' => 'total_tax', 'sign' => 1],
        ];
    }

    private function couponTitle(): string
    {
        $codes = array_filter(array_map(
            fn ($coupon) => is_array($coupon) ? trim((string) ($coupon['code'] ?? '')) : '',
            is_array($this->data['coupon_lines'] ?? null) ? $this->data['coupon_lines'] : [],
        ));

        return $codes === [] ? 'Coupon(s)' : 'Coupon(s): ' . implode(', ', $codes);
    }

    protected function extraLines(): array
    {
        $lines = [];
        foreach (is_array($this->data['fee_lines'] ?? null) ? $this->data['fee_lines'] : [] as $fee) {
            $amount = is_array($fee) ? round((float) ($fee['total'] ?? 0), 2) : 0.0;
            if ($amount != 0.0) {
                $lines[] = ['code' => self::FEE, 'title' => (string) ($fee['name'] ?? 'Fee'), 'value' => $amount];
            }
        }

        return $lines;
    }

    protected function total(float $sumOfLines): float
    {
        return $this->amount('total');
    }
}
