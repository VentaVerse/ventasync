<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\CustomerGroups;
use App\Support\Customers\Customers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Customers\Fixtures\BuildsCustomerAccess;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\Feature\Customers\Fixtures\CustomerUser;
use Tests\TestCase;

/** The customer page: the new and saved customer, its addresses, and the reader's view. */
class CustomerEditorPageTest extends TestCase
{
    use BuildsCustomerAccess;
    use RefreshDatabase;

    private function address(int $customer, string $city, bool $default): int
    {
        return DB::table(Customers::table('customer_address'))->insertGetId([
            'customer_id' => $customer, 'first_name' => 'Maria', 'last_name' => 'Santos', 'address_1' => '1 Demo Street',
            'city' => $city, 'telephone' => '9171234567', 'is_default' => $default, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_new_customer_starts_enabled_in_the_default_group(): void
    {
        $default = app(CustomerGroups::class)->defaultId() ?? CustomerRows::group('Retail', true);
        CustomerRows::group('Resellers');

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.create'))->assertOk()->getContent();

        $this->assertStringContainsString('action="'.Customers::url('customers.store').'"', $html);
        $this->assertStringContainsString('Create customer', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$default.'"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/name="enabled"[^>]*checked/', $html);
        // No addresses or orders before the customer exists.
        $this->assertStringNotContainsString('data-addresses', $html);
        $this->assertStringNotContainsString('data-orders', $html);
    }

    public function test_a_saved_customer_shows_its_details_and_addresses_default_first(): void
    {
        $group = CustomerRows::group('Resellers');
        $id = CustomerRows::customer(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test', 'telephone' => '9171234567', 'customer_group_id' => $group]);
        $other = $this->address($id, 'Quezon City', false);
        $default = $this->address($id, 'Manila', true);

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.edit', $id))->assertOk()->getContent();

        $this->assertStringContainsString('action="'.Customers::url('customers.update', $id).'"', $html);
        $this->assertStringContainsString('value="maria@example.test"', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$group.'"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/data-address="'.$default.'".*?data-default.*?data-address="'.$other.'"/s', $html);
        $this->assertStringContainsString(Customers::url('customers.addresses.create', $id), $html);
        $this->assertStringContainsString(Customers::url('customers.addresses.edit', [$id, $other]), $html);
        $this->assertStringContainsString('action="'.Customers::url('customers.addresses.default', [$id, $other]).'"', $html);
        $this->assertStringNotContainsString('action="'.Customers::url('customers.addresses.default', [$id, $default]).'"', $html);
        $this->assertStringContainsString('value="DELETE"', $html);
    }

    public function test_none_is_offered_only_when_the_customer_has_no_group(): void
    {
        CustomerRows::group('Resellers');
        $grouped = CustomerRows::customer(['customer_group_id' => CustomerRows::group('Wholesale')]);
        $none = CustomerRows::customer(['customer_group_id' => null]);
        $this->actingAs(CustomerUser::make());

        $this->assertStringNotContainsString('<option value="">None</option>', $this->get(Customers::url('customers.edit', $grouped))->getContent());
        $this->assertStringContainsString('<option value="">None</option>', $this->get(Customers::url('customers.edit', $none))->getContent());
    }

    public function test_a_reader_sees_every_control_and_the_save_is_refused(): void
    {
        $id = CustomerRows::customer(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test']);
        $address = $this->address($id, 'Manila', true);

        $html = $this->actingAs($this->customerUser(['customers.view']))->get(Customers::url('customers.edit', $id))->assertOk()->getContent();

        $this->assertStringContainsString('maria@example.test', $html);
        $this->assertStringContainsString('Manila', $html);
        $this->assertStringContainsString('<form id="customer-form"', $html);
        $this->assertStringContainsString(Customers::url('customers.addresses.create', $id), $html);
        $this->assertStringContainsString(Customers::url('customers.addresses.edit', [$id, $address]), $html);
        $this->assertStringContainsString('value="DELETE"', $html);

        $this->assertRefused($this->patch(Customers::url('customers.update', $id), ['first_name' => 'Pedro', 'last_name' => 'Santos']));
        $this->assertRefused($this->delete(Customers::url('customers.destroy', $id)));
        $this->assertStringContainsString('maria@example.test', $this->get(Customers::url('customers.edit', $id))->getContent());
    }

    public function test_without_the_view_ability_the_page_is_refused(): void
    {
        $id = CustomerRows::customer();

        $this->actingAs($this->customerUser(['customer-groups.view']))
            ->get(Customers::url('customers.edit', $id))->assertForbidden();
    }

    public function test_a_failed_save_says_nothing_was_saved_and_a_refusal_shows_as_a_banner(): void
    {
        $id = CustomerRows::customer(['first_name' => 'Maria']);
        $edit = Customers::url('customers.edit', $id);
        $this->actingAs(CustomerUser::make());

        $this->from($edit)->patch(Customers::url('customers.update', $id), ['_form' => 'customer-form', 'first_name' => ''])->assertRedirect($edit);
        $this->get($edit)->assertOk()->assertSee('data-save-failed', false)->assertSee('data-start-dirty', false);
    }
}
