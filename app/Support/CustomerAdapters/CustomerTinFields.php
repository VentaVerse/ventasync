<?php

namespace App\Support\CustomerAdapters;

use App\Models\Customer;
use App\Support\Customers\Contracts\CustomerAppFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * VentaSync's own customer fields: the TIN, which the orders already carry, and an email no
 * other customer holds. Customers have no login, so there is no password.
 */
class CustomerTinFields implements CustomerAppFields
{
    public const TIN_MAX = 32;

    public function customerRules(?Model $customer): array
    {
        return [
            'email' => [Rule::unique((new Customer)->getTable(), 'email')->ignore($customer?->getKey())],
            'tin' => ['sometimes', 'nullable', 'string', 'max:'.self::TIN_MAX],
        ];
    }

    public function fillCustomer(Model $customer, array $values, bool $creating): void
    {
        if (array_key_exists('tin', $values)) {
            $tin = trim((string) $values['tin']);
            $customer->tin = $tin === '' ? null : $tin;
        }
    }

    public function addressRules(?Model $address): array
    {
        return [];
    }

    public function fillAddress(Model $address, array $values): void {}
}
