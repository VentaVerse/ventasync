<?php

namespace App\Support\Customers;

use App\Support\Customers\Contracts\CustomerAppFields;
use App\Support\Customers\Events\CustomerDeleted;
use App\Support\Customers\Events\CustomerSaved;
use App\Support\Customers\Models\Customer;
use App\Support\Customers\Models\CustomerAddress;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one writer of customers and their addresses. It fills the shared columns and hands the
 * app's own fields to its CustomerAppFields in the same transaction; who may call it is the
 * calling page's decision. A customer with addresses always has exactly one default.
 */
class CustomerWriter
{
    public const COLUMNS = ['customer_group_id', 'first_name', 'last_name', 'email', 'telephone', 'enabled'];

    public function __construct(
        protected CustomerRules $rules,
        protected CustomerAppFields $appFields,
    ) {}

    /** @param  array<string, mixed>  $data  the shared columns, the app's fields, and `addresses` as a list of address rows */
    public function create(array $data): Customer
    {
        $data = $this->rules->validate($data);

        return DB::transaction(function () use ($data): Customer {
            $customer = $this->model();
            $customer->fill(array_merge(['enabled' => true], array_intersect_key($data, array_flip(self::COLUMNS))));
            $this->appFields->fillCustomer($customer, $this->appKeys($data), true);
            $customer->save();

            if (isset($data['addresses'])) {
                $this->replaceAddresses($customer, $data['addresses']);
            }

            $customer->refresh();

            $changes = [];
            foreach (self::COLUMNS as $column) {
                $changes[$column] = [null, $customer->getAttribute($column)];
            }
            if (isset($data['addresses'])) {
                $changes['addresses'] = [[], $this->addressRows($customer)];
            }
            CustomerSaved::dispatch((int) $customer->getKey(), true, $changes);

            return $customer;
        });
    }

    /**
     * Changes only the keys sent. A sent `addresses` list replaces the old one; left out, the
     * addresses stay.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, array $data): Customer
    {
        $data = $this->rules->validate($data, $customer);

        return DB::transaction(function () use ($customer, $data): Customer {
            $row = $this->lock($customer);
            $before = $row->only(self::COLUMNS);

            $row->fill(array_intersect_key($data, array_flip(self::COLUMNS)));
            $this->appFields->fillCustomer($row, $this->appKeys($data), false);
            $row->save();

            $changes = [];
            foreach ($row->fresh()->only(self::COLUMNS) as $column => $after) {
                if ($before[$column] !== $after) {
                    $changes[$column] = [$before[$column], $after];
                }
            }

            if (isset($data['addresses'])) {
                $old = $this->addressRows($row);
                $this->replaceAddresses($row, $data['addresses']);
                $new = $this->addressRows($row);

                if ($old !== $new) {
                    $changes['addresses'] = [$old, $new];
                    $row->touch();
                }
            }

            $row->refresh();

            if ($changes !== []) {
                CustomerSaved::dispatch((int) $row->getKey(), false, $changes);
            }

            return $row;
        });
    }

    /**
     * Adds an address (null id) or changes one of this customer's, keeping every id. Only the
     * keys sent are filled. A default clears the others; the first address is the default, and
     * a default is always left.
     *
     * @param  array<string, mixed>  $fields  the address fields, the app's address fields and is_default
     */
    public function saveAddress(Customer $customer, ?int $addressId, array $fields): CustomerAddress
    {
        // Rules that depend on the stored row (an app's, say) see it before anything is locked.
        $stored = $addressId === null ? null : $this->addressTable($customer)->whereKey($addressId)->first();
        if ($addressId !== null && $stored === null) {
            throw ValidationException::withMessages(['address' => 'Address not found.']);
        }
        $fields = $this->rules->validateAddress($fields, $stored);

        return DB::transaction(function () use ($customer, $addressId, $fields): CustomerAddress {
            $row = $this->lock($customer);
            $old = $this->addressRows($row);
            $address = $addressId === null ? $this->addressModel() : $this->addressOf($row, $addressId);

            $address->fill(array_intersect_key($fields, array_flip(CustomerRules::ADDRESS_FIELDS)));
            if (array_key_exists('is_default', $fields)) {
                $address->is_default = (bool) $fields['is_default'];
            }
            if ($addressId === null) {
                $address->customer_id = $row->getKey();
                $address->is_default = (bool) ($fields['is_default'] ?? false);
            }
            // The merged result needs a detail too: an update that blanks every field would leave an empty row.
            if (! CustomerRules::hasDetail($address->getAttributes())) {
                throw ValidationException::withMessages(['address_1' => ['Enter a detail.']]);
            }
            $this->appFields->fillAddress($address, $this->appAddressKeys($fields));
            $address->save();

            if ($address->is_default) {
                $this->addressTable($row)->whereKeyNot($address->getKey())->update(['is_default' => false]);
            }
            $this->ensureDefault($row);
            $this->recordAddresses($row, $old);

            return $address->fresh();
        });
    }

    /** Removes one of this customer's addresses; the lowest remaining id becomes the default when the default goes. */
    public function deleteAddress(Customer $customer, int $addressId): void
    {
        DB::transaction(function () use ($customer, $addressId): void {
            $row = $this->lock($customer);
            $old = $this->addressRows($row);

            $this->addressOf($row, $addressId)->delete();
            $this->ensureDefault($row);
            $this->recordAddresses($row, $old);
        });
    }

    /** Makes one of this customer's addresses the default and clears the others. */
    public function makeDefaultAddress(Customer $customer, int $addressId): void
    {
        DB::transaction(function () use ($customer, $addressId): void {
            $row = $this->lock($customer);
            $old = $this->addressRows($row);
            $address = $this->addressOf($row, $addressId);

            $this->addressTable($row)->whereKeyNot($address->getKey())->update(['is_default' => false]);
            $address->is_default = true;
            $address->save();
            $this->recordAddresses($row, $old);
        });
    }

    /**
     * Deletes the customer and its addresses; its orders stay, with no customer. A deadlock with
     * an order write is retried once; a second one is a refusal to try again.
     *
     * @throws ValidationException keyed `customer` when the delete lost a deadlock
     */
    public function delete(Customer $customer): void
    {
        try {
            DB::transaction(fn () => $this->remove($customer), 2);
        } catch (QueryException|DeadlockException $e) {
            // Inside a caller's transaction the deadlock comes back unwrapped and is not retried.
            if ($e instanceof DeadlockException || str_contains($e->getMessage(), 'Deadlock')) {
                throw ValidationException::withMessages(['customer' => 'Try again.']);
            }

            throw $e;
        }
    }

    protected function remove(Customer $customer): void
    {
        $row = $this->model()->newQuery()->whereKey($customer->getKey())->lockForUpdate()->first();

        if ($row === null) {
            return;
        }

        // Explicit, so an addresses table with no cascading key is still emptied.
        $this->addressTable($row)->delete();
        $row->delete();
        CustomerDeleted::dispatch((int) $row->getKey());
    }

    protected function lock(Customer $customer): Customer
    {
        return $this->model()->newQuery()->whereKey($customer->getKey())->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['customer' => 'Customer not found.']);
    }

    /** The address, only under this customer. */
    protected function addressOf(Customer $customer, int $addressId): CustomerAddress
    {
        return $this->addressTable($customer)->whereKey($addressId)->first()
            ?? throw ValidationException::withMessages(['address' => 'Address not found.']);
    }

    protected function addressTable(Customer $customer): Builder
    {
        return $this->addressModel()->newQuery()->where('customer_id', $customer->getKey());
    }

    /** Leaves one default when there are addresses: the lowest id if none is marked. */
    protected function ensureDefault(Customer $customer): void
    {
        if ($this->addressTable($customer)->where('is_default', true)->exists()) {
            return;
        }
        $first = $this->addressTable($customer)->orderBy('id')->first();
        $first?->forceFill(['is_default' => true])->save();
    }

    /**
     * An address change moves the customer's updated_at too, so a sync that reads customers
     * changed since a moment sees it.
     *
     * @param  list<array<string, mixed>>  $old
     */
    protected function recordAddresses(Customer $customer, array $old): void
    {
        $new = $this->addressRows($customer);

        if ($old !== $new) {
            $customer->touch();
            CustomerSaved::dispatch((int) $customer->getKey(), false, ['addresses' => [$old, $new]]);
        }
    }

    /**
     * Replaces the list. With none marked the first becomes the default; the rules have already
     * refused two. A refusal from the app's address fields is reported under `addresses.{i}`.
     *
     * @param  list<array<string, mixed>>  $addresses
     */
    protected function replaceAddresses(Customer $customer, array $addresses): void
    {
        $this->addressTable($customer)->delete();

        $hasDefault = collect($addresses)->contains(fn (array $address) => ! empty($address['is_default']));

        foreach (array_values($addresses) as $i => $fields) {
            $row = $this->addressModel();
            $row->fill(array_intersect_key($fields, array_flip(CustomerRules::ADDRESS_FIELDS)));
            $row->customer_id = $customer->getKey();
            $row->is_default = $hasDefault ? ! empty($fields['is_default']) : $i === 0;

            try {
                $this->appFields->fillAddress($row, $this->appAddressKeys($fields));
            } catch (ValidationException $e) {
                $errors = [];
                foreach ($e->errors() as $key => $messages) {
                    $errors["addresses.$i.$key"] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
            $row->save();
        }
    }

    /** @return list<array<string, mixed>> */
    protected function addressRows(Customer $customer): array
    {
        return $this->addressTable($customer)->orderBy('id')->get()
            ->map(fn ($address) => $address->only([...CustomerRules::ADDRESS_FIELDS, 'is_default']))
            ->all();
    }

    /**
     * The validated keys that are the app's: neither a shared column nor the address list.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function appKeys(array $data): array
    {
        return array_diff_key($data, array_flip([...self::COLUMNS, 'addresses']));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function appAddressKeys(array $fields): array
    {
        return array_diff_key($fields, array_flip([...CustomerRules::ADDRESS_FIELDS, 'is_default']));
    }

    protected function model(): Customer
    {
        return Customers::make('customer');
    }

    protected function addressModel(): CustomerAddress
    {
        return Customers::make('customer_address');
    }
}
