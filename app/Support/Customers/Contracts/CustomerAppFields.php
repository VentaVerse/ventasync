<?php

namespace App\Support\Customers\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * An app's own customer and address fields, written through the shared writer. The writer
 * validates the shared keys and these together, refuses any key neither side declares, fills
 * the shared columns, then hands the app its keys before the row is saved, inside the same
 * transaction. A rule given here for a shared key (email, say) is added to the shared rules
 * for that key, never in place of them.
 */
interface CustomerAppFields
{
    /**
     * The rules for the app's customer keys, by key.
     *
     * @param  Model|null  $customer  the stored row, or null when creating
     * @return array<string, list<mixed>>
     */
    public function customerRules(?Model $customer): array;

    /**
     * Puts the app's validated customer keys on the row. Called on every create and update,
     * with only the keys sent.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException to refuse the write
     */
    public function fillCustomer(Model $customer, array $values, bool $creating): void;

    /**
     * The rules for the app's address keys, by key.
     *
     * @param  Model|null  $address  the stored row, or null when adding
     * @return array<string, list<mixed>>
     */
    public function addressRules(?Model $address): array;

    /**
     * Puts the app's validated address keys on the row, after the shared keys are filled and
     * before it is saved. Called for every address written, so the app can also check the
     * shared fields it cares about (getDirty() shows what changed).
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException to refuse the write
     */
    public function fillAddress(Model $address, array $values): void;
}
