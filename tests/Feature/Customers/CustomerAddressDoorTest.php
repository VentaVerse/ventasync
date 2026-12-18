<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\Contracts\CustomerAppFields;
use App\Support\Customers\Customers;
use App\Support\Customers\NoAppFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Customers\Fixtures\BuildsCustomerAccess;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\Feature\Customers\Fixtures\CustomerUser;
use Tests\TestCase;

/**
 * The address page and doors of a customer, with only the shared address columns: add, change,
 * make default and delete, each one only under its own customer.
 */
class CustomerAddressDoorTest extends TestCase
{
    use BuildsCustomerAccess;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(CustomerAppFields::class, NoAppFields::class);
    }

    /** @return list<array{id: int, city: ?string, is_default: bool}> */
    private function addresses(int $customer): array
    {
        return DB::table(Customers::table('customer_address'))->where('customer_id', $customer)->orderBy('id')->get()
            ->map(fn ($row): array => ['id' => (int) $row->id, 'city' => $row->city, 'is_default' => (bool) $row->is_default])
            ->all();
    }

    private function add(int $customer, string $city, bool $default = false): int
    {
        $this->post(Customers::url('customers.addresses.store', $customer), [
            '_form' => 'address-form', 'first_name' => 'Maria', 'last_name' => 'Santos', 'address_1' => '1 Demo Street',
            'city' => $city, 'is_default' => $default ? '1' : '0',
        ])->assertRedirect(Customers::url('customers.edit', [$customer, 'tab' => 'addresses']))->assertSessionHasNoErrors();

        return (int) DB::table(Customers::table('customer_address'))->where('customer_id', $customer)->max('id');
    }

    public function test_the_first_address_is_the_default_and_a_new_default_moves_it(): void
    {
        $customer = CustomerRows::customer();
        $this->actingAs(CustomerUser::make());

        $this->get(Customers::url('customers.addresses.create', $customer))->assertOk();

        $first = $this->add($customer, 'Manila');
        $second = $this->add($customer, 'Quezon City');
        $this->assertSame([
            ['id' => $first, 'city' => 'Manila', 'is_default' => true],
            ['id' => $second, 'city' => 'Quezon City', 'is_default' => false],
        ], $this->addresses($customer));

        $third = $this->add($customer, 'Makati', true);
        $this->assertSame([false, false, true], array_column($this->addresses($customer), 'is_default'));
        $this->assertSame($third, $this->addresses($customer)[2]['id']);
    }

    public function test_a_change_keeps_the_id_and_fills_only_what_is_posted(): void
    {
        $customer = CustomerRows::customer();
        $this->actingAs(CustomerUser::make());
        $id = $this->add($customer, 'Manila');

        $this->get(Customers::url('customers.addresses.edit', [$customer, $id]))->assertOk()->assertSee('Manila');

        $this->patch(Customers::url('customers.addresses.update', [$customer, $id]), ['city' => 'Pasig'])
            ->assertRedirect(Customers::url('customers.edit', [$customer, 'tab' => 'addresses']))
            ->assertSessionHas('status');

        $row = DB::table(Customers::table('customer_address'))->where('id', $id)->first();
        $this->assertSame('Pasig', $row->city);
        $this->assertSame('1 Demo Street', $row->address_1);
    }

    public function test_make_default_and_delete_keep_exactly_one_default(): void
    {
        $customer = CustomerRows::customer();
        $this->actingAs(CustomerUser::make());
        $first = $this->add($customer, 'Manila');
        $second = $this->add($customer, 'Quezon City');
        $third = $this->add($customer, 'Makati');

        $this->post(Customers::url('customers.addresses.default', [$customer, $third]))->assertRedirect(Customers::url('customers.edit', [$customer, 'tab' => 'addresses']));
        $this->assertSame([false, false, true], array_column($this->addresses($customer), 'is_default'));

        // Deleting the default makes the lowest remaining id the default.
        $this->delete(Customers::url('customers.addresses.destroy', [$customer, $third]))->assertRedirect(Customers::url('customers.edit', [$customer, 'tab' => 'addresses']));
        $this->assertSame([
            ['id' => $first, 'city' => 'Manila', 'is_default' => true],
            ['id' => $second, 'city' => 'Quezon City', 'is_default' => false],
        ], $this->addresses($customer));
    }

    public function test_another_customers_address_is_not_found(): void
    {
        $owner = CustomerRows::customer();
        $other = CustomerRows::customer();
        $this->actingAs(CustomerUser::make());
        $id = $this->add($owner, 'Manila');

        $this->get(Customers::url('customers.addresses.edit', [$other, $id]))->assertNotFound();
        $this->patch(Customers::url('customers.addresses.update', [$other, $id]), ['city' => 'Pasig'])->assertNotFound();
        $this->post(Customers::url('customers.addresses.default', [$other, $id]))->assertNotFound();
        $this->delete(Customers::url('customers.addresses.destroy', [$other, $id]))->assertNotFound();
        $this->get(Customers::url('customers.addresses.create', 999999))->assertNotFound();

        $this->assertSame('Manila', $this->addresses($owner)[0]['city']);
    }

    public function test_a_blank_address_and_a_foreign_key_are_refused(): void
    {
        $customer = CustomerRows::customer();
        $other = CustomerRows::customer();
        $this->actingAs(CustomerUser::make());

        $this->postJson(Customers::url('customers.addresses.store', $customer), ['city' => '', 'is_default' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors(['address_1' => 'Enter a detail.']);
        $this->postJson(Customers::url('customers.addresses.store', $customer), ['city' => 'Manila', 'customer_id' => $other])
            ->assertUnprocessable()->assertJsonValidationErrors(['customer_id' => 'Not allowed.']);
        $this->postJson(Customers::url('customers.addresses.store', $customer), ['city' => 'Manila', 'postcode' => str_repeat('1', 17)])
            ->assertUnprocessable()->assertJsonValidationErrors('postcode');

        $this->assertSame([], $this->addresses($customer));
        $this->assertSame([], $this->addresses($other));
    }

    public function test_a_reader_opens_the_address_forms_but_cannot_use_the_address_doors(): void
    {
        $customer = CustomerRows::customer();
        $this->actingAs(CustomerUser::make());
        $id = $this->add($customer, 'Manila');

        $this->actingAs($this->customerUser(['customers.view']));
        $this->get(Customers::url('customers.addresses.create', $customer))->assertOk();
        $this->get(Customers::url('customers.addresses.edit', [$customer, $id]))->assertOk();
        $this->assertRefused($this->post(Customers::url('customers.addresses.store', $customer), ['city' => 'Pasig']));
        $this->assertRefused($this->patch(Customers::url('customers.addresses.update', [$customer, $id]), ['city' => 'Pasig']));
        $this->assertRefused($this->post(Customers::url('customers.addresses.default', [$customer, $id])));
        $this->assertRefused($this->delete(Customers::url('customers.addresses.destroy', [$customer, $id])));

        $this->assertSame([['id' => $id, 'city' => 'Manila', 'is_default' => true]], $this->addresses($customer));
    }
}
