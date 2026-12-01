<?php

namespace App\Support\Customers;

use Carbon\CarbonInterface;

/**
 * One order as the customer pages list it. The app fills every value: the shown number, the
 * total already formatted in its currency, the status and its badge tone (good, warn, info,
 * bad or neutral), and the link to the order, when it has an order page.
 */
final class CustomerOrderRow
{
    public function __construct(
        public readonly int $id,
        public readonly string $number,
        public readonly ?CarbonInterface $placedAt,
        public readonly ?string $status,
        public readonly string $tone,
        public readonly string $total,
        public readonly ?string $url = null,
    ) {}
}
