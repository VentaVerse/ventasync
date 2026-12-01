<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\Contracts\CustomerAppFields;
use App\Support\Customers\CustomerWriter;
use App\Support\Customers\Customers;
use App\Support\Customers\Events\CustomerDeleted;
use App\Support\Customers\Events\CustomerSaved;
use App\Support\Customers\Models\Customer;
use App\Support\Customers\NoAppFields;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PDOException;
use RuntimeException;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\TestCase;

/**
 * The shared writer on its own: the app's fields are switched off, so only the shared columns
 * are written and checked.
 */
class CustomerWriterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(CustomerAppFields::class, NoAppFields::class);
    }

    private function customers(): CustomerWriter
    {
        return app(CustomerWriter::class);
    }

    /** @return array<string, mixed> */
    private function address(string $city, bool $default = false): array
    {
        return ['first_name' => 'Maria', 'last_name' => 'Santos', 'address_1' => '1 Demo Street', 'city' => $city, 'is_default' => $default];
    }

    /** @return list<string> */
    private function defaults(Customer $customer): array
    {
        return DB::table('customer_addresses')->where('customer_id', $customer->id)->where('is_default', true)->orderBy('id')->pluck('city')->all();
    }

    private function customerWithAddresses(string ...$cities): Customer
    {
        $customer = $this->customers()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        foreach ($cities as $city) {
            $this->customers()->saveAddress($customer, null, $this->address($city));
        }

        return $customer;
    }

    /** @return list<int> */
    private function addressIds(Customer $customer): array
    {
        return DB::table('customer_addresses')->where('customer_id', $customer->id)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function errorsOf(callable $call): array
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation error.');
    }

    public function test_the_writer_gives_the_mapped_class_and_fills_the_shared_columns(): void
    {
        $group = CustomerRows::group('Resellers');

        $customer = $this->customers()->create([
            'customer_group_id' => $group, 'first_name' => 'Maria', 'last_name' => 'Santos',
            'email' => 'maria@example.test', 'telephone' => '09171234567',
        ]);

        $this->assertInstanceOf(Customers::model('customer'), $customer);
        $row = DB::table('customers')->find($customer->id);
        $this->assertSame([$group, 'Maria', 'Santos', 'maria@example.test', '09171234567'], [
            (int) $row->customer_group_id, $row->first_name, $row->last_name, $row->email, $row->telephone,
        ]);
        $this->assertTrue((bool) $row->enabled, 'a new customer is enabled');
    }

    public function test_keys_outside_the_shared_columns_are_refused(): void
    {
        foreach (['id' => 5, 'created_at' => '2000-01-01', 'password' => 'secret123', 'remember_token' => 'x'] as $key => $value) {
            $errors = $this->errorsOf(fn () => $this->customers()->create(['first_name' => 'Maria', 'last_name' => 'Santos', $key => $value]));
            $this->assertSame(['Not allowed.'], $errors[$key], $key);
        }

        $this->assertSame(0, CustomerRows::customerCount());
    }

    public function test_one_default_address(): void
    {
        $customer = $this->customers()->create([
            'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test',
            'addresses' => [$this->address('Manila'), $this->address('Cebu')],
        ]);

        $this->assertSame(['Manila'], $this->defaults($customer));
        $this->assertSame(['Manila', 'Cebu'], $customer->addresses()->orderBy('id')->pluck('city')->all());

        $customer = $this->customers()->update($customer, ['addresses' => [$this->address('Davao'), $this->address('Iloilo', true)]]);
        $this->assertSame(['Iloilo'], $this->defaults($customer));
        $this->assertSame(2, DB::table('customer_addresses')->where('customer_id', $customer->id)->count());

        // Left out, the list stays; sent empty, it goes.
        $customer = $this->customers()->update($customer, ['first_name' => 'Ana']);
        $this->assertSame(2, DB::table('customer_addresses')->count());
        $this->customers()->update($customer, ['addresses' => []]);
        $this->assertSame(0, DB::table('customer_addresses')->count());
    }

    public function test_save_address_keeps_ids_and_fills_only_the_keys_sent(): void
    {
        $customer = $this->customerWithAddresses('Manila', 'Cebu');
        [$first, $second] = $this->addressIds($customer);

        $this->customers()->saveAddress($customer, $second, ['city' => 'Davao']);

        $this->assertSame([$first, $second], $this->addressIds($customer));
        $row = DB::table('customer_addresses')->find($second);
        $this->assertSame(['Davao', '1 Demo Street', 'Maria'], [$row->city, $row->address_1, $row->first_name]);
    }

    public function test_the_first_address_is_the_default_and_a_new_default_clears_the_old(): void
    {
        $customer = $this->customerWithAddresses('Manila', 'Cebu');
        $this->assertSame(['Manila'], $this->defaults($customer));

        $this->customers()->saveAddress($customer, null, $this->address('Davao', true));
        $this->assertSame(['Davao'], $this->defaults($customer));

        [$first] = $this->addressIds($customer);
        $this->customers()->makeDefaultAddress($customer, $first);
        $this->assertSame(['Manila'], $this->defaults($customer));
    }

    public function test_the_only_default_cannot_be_unmarked(): void
    {
        $customer = $this->customerWithAddresses('Manila');
        [$only] = $this->addressIds($customer);

        $this->customers()->saveAddress($customer, $only, ['is_default' => false]);

        $this->assertSame(['Manila'], $this->defaults($customer));
    }

    public function test_deleting_the_default_promotes_the_lowest_remaining_id(): void
    {
        $customer = $this->customerWithAddresses('Manila', 'Cebu', 'Davao');
        [$first, $second, $third] = $this->addressIds($customer);
        $this->customers()->makeDefaultAddress($customer, $third);

        $this->customers()->deleteAddress($customer, $third);

        $this->assertSame([$first, $second], $this->addressIds($customer));
        $this->assertSame(['Manila'], $this->defaults($customer));

        // Deleting a non-default leaves the default alone.
        $this->customers()->deleteAddress($customer, $second);
        $this->assertSame(['Manila'], $this->defaults($customer));
    }

    public function test_another_customers_address_is_refused_and_untouched(): void
    {
        $mine = $this->customerWithAddresses('Manila');
        $other = $this->customerWithAddresses('Cebu');
        [$foreign] = $this->addressIds($other);

        foreach ([
            fn () => $this->customers()->saveAddress($mine, $foreign, ['city' => 'Davao']),
            fn () => $this->customers()->deleteAddress($mine, $foreign),
            fn () => $this->customers()->makeDefaultAddress($mine, $foreign),
        ] as $call) {
            $this->assertSame(['address' => ['Address not found.']], $this->errorsOf($call));
        }

        $row = DB::table('customer_addresses')->find($foreign);
        $this->assertSame(['Cebu', $other->id], [$row->city, (int) $row->customer_id]);
    }

    public function test_unknown_address_keys_are_refused(): void
    {
        $customer = $this->customerWithAddresses('Manila');
        [$id] = $this->addressIds($customer);
        $other = $this->customerWithAddresses('Cebu');

        foreach (['id' => 99, 'customer_id' => $other->id, 'created_at' => '2000-01-01', 'password' => 'x'] as $key => $value) {
            $this->assertArrayHasKey($key, $this->errorsOf(fn () => $this->customers()->saveAddress($customer, $id, ['city' => 'Davao', $key => $value])), $key);
        }

        $row = DB::table('customer_addresses')->find($id);
        $this->assertSame(['Manila', $customer->id], [$row->city, (int) $row->customer_id]);
    }

    public function test_an_empty_new_address_and_an_update_that_blanks_every_field_are_refused(): void
    {
        $customer = $this->customerWithAddresses('Manila');
        [$id] = $this->addressIds($customer);

        $this->assertSame(['address_1' => ['Enter a detail.']], $this->errorsOf(fn () => $this->customers()->saveAddress($customer, null, ['is_default' => true])));

        $blank = array_fill_keys(['first_name', 'last_name', 'address_1', 'city'], null);
        $this->assertSame(['address_1' => ['Enter a detail.']], $this->errorsOf(fn () => $this->customers()->saveAddress($customer, $id, $blank)));
        $this->assertSame('Manila', DB::table('customer_addresses')->where('id', $id)->value('city'));
    }

    public function test_address_writes_fire_customer_saved_with_before_and_after(): void
    {
        $customer = $this->customerWithAddresses('Manila');
        [$first] = $this->addressIds($customer);
        $saved = [];
        Event::listen(CustomerSaved::class, function (CustomerSaved $event) use (&$saved): void {
            $saved[] = $event;
        });

        $this->customers()->saveAddress($customer, null, $this->address('Cebu'));
        $this->customers()->makeDefaultAddress($customer, $this->addressIds($customer)[1]);
        $this->customers()->deleteAddress($customer, $first);

        $this->assertCount(3, $saved);
        [$added, $made, $deleted] = $saved;
        $this->assertFalse($added->created);
        $this->assertSame($customer->id, $added->id);
        $this->assertSame(['Manila'], array_column($added->changes['addresses'][0], 'city'));
        $this->assertSame(['Manila', 'Cebu'], array_column($added->changes['addresses'][1], 'city'));
        $this->assertSame([false, true], array_column($made->changes['addresses'][1], 'is_default'));
        $this->assertSame(['Cebu'], array_column($deleted->changes['addresses'][1], 'city'));

        // A write that changes nothing fires nothing.
        $saved = [];
        $this->customers()->saveAddress($customer, $this->addressIds($customer)[0], ['city' => 'Cebu']);
        $this->assertSame([], $saved);
    }

    public function test_two_defaults_are_refused(): void
    {
        $customer = $this->customers()->create([
            'first_name' => 'Maria', 'last_name' => 'Santos', 'addresses' => [$this->address('Manila')],
        ]);

        $this->assertSame(
            ['addresses' => ['Only one address can be the default.']],
            $this->errorsOf(fn () => $this->customers()->update($customer, ['addresses' => [$this->address('Cebu', true), $this->address('Davao', true)]])),
        );

        $this->assertSame(['Manila'], $this->defaults($customer));
        $this->assertSame(1, DB::table('customer_addresses')->count());
    }

    public function test_an_address_that_is_not_a_list_of_fields_is_refused(): void
    {
        $this->assertArrayHasKey('addresses.0', $this->errorsOf(fn () => $this->customers()->create(['first_name' => 'Maria', 'last_name' => 'Santos', 'addresses' => ['x']])));
        $this->assertArrayHasKey('addresses.0.id', $this->errorsOf(fn () => $this->customers()->create(['first_name' => 'Maria', 'last_name' => 'Santos', 'addresses' => [['id' => 4, 'city' => 'Manila']]])));

        $this->assertSame(0, CustomerRows::customerCount());
    }

    public function test_deleting_a_customer_keeps_its_orders_with_no_customer(): void
    {
        $customer = $this->customers()->create([
            'first_name' => 'Maria', 'last_name' => 'Santos', 'addresses' => [$this->address('Manila')],
        ]);
        $order = CustomerRows::order($customer->id, null, '1000.00', '2026-01-05 10:00:00');

        $this->customers()->delete($customer);

        $this->assertSame(0, CustomerRows::customerCount());
        $this->assertSame(0, DB::table('customer_addresses')->count());
        $this->assertNull(DB::table('orders')->where('id', $order)->value('customer_id'));
    }

    public function test_a_delete_that_loses_a_deadlock_gives_a_clean_refusal(): void
    {
        $customer = $this->customers()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        $armed = true;
        DB::beforeExecuting(function (string $query) use (&$armed): void {
            if ($armed && preg_match('/from [`"]customers[`"]/', $query)) {
                throw new QueryException('testing', $query, [], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'));
            }
        });

        $this->assertSame(['customer' => ['Try again.']], $this->errorsOf(fn () => $this->customers()->delete($customer)));

        $armed = false;
        $this->assertSame(1, CustomerRows::customerCount(), 'nothing was deleted');
    }

    public function test_events_fire_after_commit_only(): void
    {
        $saved = [];
        $deleted = [];
        Event::listen(CustomerSaved::class, function (CustomerSaved $event) use (&$saved): void {
            $saved[] = $event;
        });
        Event::listen(CustomerDeleted::class, function (CustomerDeleted $event) use (&$deleted): void {
            $deleted[] = $event;
        });

        $customer = DB::transaction(function () use (&$saved) {
            $customer = $this->customers()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
            $this->assertSame([], $saved);

            return $customer;
        });

        $this->assertCount(1, $saved);
        $this->assertSame([$customer->id, true], [$saved[0]->id, $saved[0]->created]);
        $this->assertSame([null, 'Maria'], $saved[0]->changes['first_name']);

        $this->customers()->update($customer, ['last_name' => 'Reyes']);
        $this->assertCount(2, $saved);
        $this->assertFalse($saved[1]->created);
        $this->assertSame(['last_name' => ['Santos', 'Reyes']], $saved[1]->changes);

        // Nothing changed, nothing announced.
        $this->customers()->update($customer, ['last_name' => 'Reyes']);
        $this->assertCount(2, $saved);

        try {
            DB::transaction(function () use ($customer): void {
                $this->customers()->update($customer, ['first_name' => 'Ana']);
                $this->customers()->delete($customer);
                throw new RuntimeException('Rolled back.');
            });
        } catch (RuntimeException) {
        }

        $this->assertCount(2, $saved);
        $this->assertSame([], $deleted);

        DB::transaction(function () use ($customer, &$deleted): void {
            $this->customers()->delete($customer);
            $this->assertSame([], $deleted);
        });

        $this->assertCount(1, $deleted);
        $this->assertSame($customer->id, $deleted[0]->id);
    }

    public function test_every_address_change_moves_the_customers_updated_at(): void
    {
        $customer = $this->customerWithAddresses('Manila', 'Cebu');
        [$first, $second] = $this->addressIds($customer);
        $stale = '2026-01-01 00:00:00';
        $moved = function (callable $write) use ($customer, $stale): bool {
            DB::table('customers')->where('id', $customer->id)->update(['updated_at' => $stale]);
            $write();

            return DB::table('customers')->where('id', $customer->id)->value('updated_at') !== $stale;
        };

        $this->assertTrue($moved(fn () => $this->customers()->saveAddress($customer, $first, ['city' => 'Davao'])));
        $this->assertTrue($moved(fn () => $this->customers()->makeDefaultAddress($customer, $second)));
        $this->assertTrue($moved(fn () => $this->customers()->deleteAddress($customer, $first)));
        $this->assertTrue($moved(fn () => $this->customers()->update($customer, ['addresses' => [$this->address('Iloilo')]])));
        // An address write that changes nothing leaves it.
        $this->assertFalse($moved(fn () => $this->customers()->makeDefaultAddress($customer, $this->addressIds($customer)[0])));
    }
}
