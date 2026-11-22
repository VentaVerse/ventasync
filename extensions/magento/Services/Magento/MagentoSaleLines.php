<?php

namespace Extensions\Magento\Services\Magento;

use App\Services\Orders\SaleLines\AbstractSaleLines;

final class MagentoSaleLines extends AbstractSaleLines
{
    protected function isComplete(): bool
    {
        return $this->has('base_grand_total');
    }

    protected function subtotalTitle(): string
    {
        return 'Items Subtotal';
    }

    protected function subtotal(float $itemsSubtotal): float
    {
        $items = MagentoOrderSync::topLevelItems($this->data);
        if ($items === []) {
            return $itemsSubtotal;
        }

        return round(array_sum(array_map(fn (array $item) => (float) ($item['base_row_total'] ?? 0), $items)), 2);
    }

    protected function definitions(): array
    {
        return [
            self::SELLER_VOUCHER => ['title' => $this->couponTitle(), 'field' => 'base_discount_amount', 'sign' => -1],
            self::SHIPPING => ['title' => 'Shipping', 'field' => 'base_shipping_amount', 'sign' => 1, 'standard' => true],
            self::TAX => ['title' => 'Tax', 'field' => 'base_tax_amount', 'sign' => 1],
        ];
    }

    private function couponTitle(): string
    {
        $code = is_scalar($this->data['coupon_code'] ?? null) ? trim((string) $this->data['coupon_code']) : '';

        return $code === '' ? 'Coupon(s)' : 'Coupon(s): ' . $code;
    }

    protected function total(float $sumOfLines): float
    {
        return $this->amount('base_grand_total');
    }
}
