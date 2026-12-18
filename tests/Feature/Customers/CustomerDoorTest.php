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
 * The customer doors (add, save, delete) with only the shared columns: the app's own fields are
 * switched off, so the posted shape is exactly what the shared form sends.
 */
class CustomerDoorTest extends TestCase
{
    use BuildsCustomerAccess;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(CustomerAppFields::class, NoAppFields::class);
    }

    private function row(int $id): ?object
    {
        return DB::table(Customers::table('customer'))->where('id', $id)->first();
    }

    public function test_a_new_customer_is_added_and_opened(): void
    {
        $group = CustomerRows::group('Resellers');
        $this->actingAs(CustomerUser::make());

        $response = $this->post(Customers::url('customers.store'), [
            '_form' => 'customer-form',
            'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test',
            'telephone' => '9171234567', 'customer_group_id' => (string) $group, 'enabled' => '1',
        ]);

        $id = (int) DB::table(Customers::table('customer'))->where('email', 'maria@example.test')->value('id');
        $response->assertRedirect(Customers::url('customers.edit', $id))->assertSessionHas('status');
        $row = $this->row($id);
        $this->assertSame('Santos', $row->last_name);
        $this->assertSame($group, (int) $row->customer_group_id);
        $this->assertTrue((bool) $row->enabled);
    }

    public function test_a_blank_group_and_telephone_are_stored_empty(): void
    {
        $this->actingAs(CustomerUser::make());

        $this->post(Customers::url('customers.store'), [
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => '', 'telephone' => '', 'customer_group_id' => '', 'enabled' => '0',
        ])->assertSessionHasNoErrors();

        $row = DB::table(Customers::table('customer'))->where('first_name', 'Juan')->first();
        $this->assertNull($row->customer_group_id);
        $this->assertNull($row->telephone);
        $this->assertFalse((bool) $row->enabled);
    }

    public function test_the_doors_refuse_what_the_writer_refuses(): void
    {
        $this->actingAs(CustomerUser::make());
        $before = CustomerRows::customerCount();

        $this->postJson(Customers::url('customers.store'), ['first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'id' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors(['id' => 'Not allowed.']);
        $this->postJson(Customers::url('customers.store'), ['first_name' => '', 'last_name' => 'Dela Cruz'])
            ->assertUnprocessable()->assertJsonValidationErrors('first_name');
        $this->postJson(Customers::url('customers.store'), ['first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'customer_group_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_group_id');
        $this->postJson(Customers::url('customers.store'), ['first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'telephone' => str_repeat('9', 33)])
            ->assertUnprocessable()->assertJsonValidationErrors('telephone');

        $this->assertSame($before, CustomerRows::customerCount());
    }

    public function test_a_save_changes_only_what_is_posted(): void
    {
        $id = CustomerRows::customer(['first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'telephone' => '9170000000']);
        $this->actingAs(CustomerUser::make());

        $this->patch(Customers::url('customers.update', $id), ['_form' => 'customer-form', 'last_name' => 'Santos'])
            ->assertRedirect(Customers::url('customers.edit', $id))
            ->assertSessionHas('status');

        $row = $this->row($id);
        $this->assertSame('Juan', $row->first_name);
        $this->assertSame('Santos', $row->last_name);
        $this->assertSame('9170000000', $row->telephone);

        // A blank name is refused and nothing changes.
        $this->patch(Customers::url('customers.update', $id), ['first_name' => ''])->assertSessionHasErrors('first_name');
        $this->assertSame('Juan', $this->row($id)->first_name);
    }

    public function test_a_customer_that_is_not_there_is_not_found(): void
    {
        $this->actingAs(CustomerUser::make());

        $this->patch(Customers::url('customers.update', 999999), ['first_name' => 'Juan'])->assertNotFound();
        $this->delete(Customers::url('customers.destroy', 999999))->assertNotFound();
        $this->get(Customers::url('customers.edit', 999999))->assertNotFound();
    }

    public function test_a_delete_removes_the_customer_and_addresses_and_keeps_the_orders(): void
    {
        $id = CustomerRows::customer();
        $order = CustomerRows::order($id, null, '100.00', '2026-01-02 10:00:00');
        DB::table(Customers::table('customer_address'))->insert(['customer_id' => $id, 'address_1' => '1 Demo Street', 'is_default' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(CustomerUser::make());

        $this->delete(Customers::url('customers.destroy', $id))
            ->assertRedirect(Customers::url('customers.index'))
            ->assertSessionHas('status');

        $this->assertNull($this->row($id));
        $this->assertSame(0, DB::table(Customers::table('customer_address'))->where('customer_id', $id)->count());
        $this->assertNotNull(DB::table(Customers::table('order'))->where('id', $order)->first());
    }

    public function test_a_reader_and_an_outsider_cannot_write(): void
    {
        $id = CustomerRows::customer(['first_name' => 'Juan']);

        foreach ([['customers.view'], []] as $abilities) {
            $this->actingAs($this->customerUser($abilities));

            $this->assertRefused($this->post(Customers::url('customers.store'), ['first_name' => 'Maria', 'last_name' => 'Santos']));
            $this->assertRefused($this->patch(Customers::url('customers.update', $id), ['first_name' => 'Pedro']));
            $this->assertRefused($this->delete(Customers::url('customers.destroy', $id)));
        }

        $this->actingAs($this->customerUser(['customers.view']));
        $this->get(Customers::url('customers.create'))->assertOk();
        $this->actingAs($this->customerUser([]));
        $this->get(Customers::url('customers.create'))->assertForbidden();

        $this->assertSame('Juan', $this->row($id)->first_name);
    }
}
