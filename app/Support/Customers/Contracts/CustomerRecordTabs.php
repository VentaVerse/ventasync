<?php

namespace App\Support\Customers\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * An app's own tabs on a saved customer's page, after Details, Addresses and Orders. Each tab's
 * view is drawn in its own panel with $customer and $mayEdit; any form in it is its own, outside
 * the page's details form, so it never saves or discards the details.
 */
interface CustomerRecordTabs
{
    /**
     * The tabs in the order they show, by key. The key is the tab's name in the page address
     * (?tab=key) and must not be details, addresses or orders. A count, when given, shows beside
     * the label.
     *
     * @return array<string, array{label: string, view: string, count?: int|null}>
     */
    public function tabs(Model $customer, bool $mayEdit): array;
}
