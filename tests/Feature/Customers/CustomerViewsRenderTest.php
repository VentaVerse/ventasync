<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\Contracts\CustomerAppFields;
use App\Support\Customers\Contracts\CustomerOrders;
use App\Support\Customers\Customers;
use App\Support\Customers\NoAppFields;
use App\Support\Customers\NoCustomerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\Feature\Customers\Fixtures\CustomerUser;
use Tests\TestCase;

/**
 * Every shared page renders with none of the app's own parts: no partials, no app fields and no
 * orders. A sparse record (no email, no group, an address with one detail) renders too.
 */
class CustomerViewsRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['customers.views' => ['address_fields' => null, 'details_extra' => null, 'record_panels' => null, 'record_actions' => null]]);
        $this->app->bind(CustomerAppFields::class, NoAppFields::class);
        $this->app->instance(CustomerOrders::class, new NoCustomerOrders);
    }

    public function test_every_page_renders_with_only_the_shared_parts(): void
    {
        $group = CustomerRows::group('Resellers');
        $customer = CustomerRows::customer(['email' => null, 'telephone' => null, 'customer_group_id' => null]);
        $address = DB::table(Customers::table('customer_address'))->insertGetId([
            'customer_id' => $customer, 'city' => 'Manila', 'is_default' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(CustomerUser::make());

        foreach ([
            Customers::url('customers.index'),
            Customers::url('customers.create'),
            Customers::url('customers.edit', $customer),
            Customers::url('customers.addresses.create', $customer),
            Customers::url('customers.addresses.edit', [$customer, $address]),
            Customers::url('customer-groups.index'),
            Customers::url('customer-groups.create'),
            Customers::url('customer-groups.edit', $group),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_shared_address_fields_draw_every_shared_column(): void
    {
        $customer = CustomerRows::customer(['first_name' => 'Maria', 'last_name' => 'Santos']);

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.addresses.create', $customer))->assertOk()->getContent();

        foreach (['first_name', 'last_name', 'company', 'address_1', 'address_2', 'barangay', 'district', 'city', 'state', 'postcode', 'country', 'country_code', 'telephone', 'is_default'] as $field) {
            $this->assertStringContainsString('name="'.$field.'"', $html);
        }
        // A new address starts with the customer's name.
        $this->assertStringContainsString('value="Maria"', $html);
    }

    public function test_the_shared_address_page_round_trips(): void
    {
        $customer = CustomerRows::customer();
        $this->actingAs(CustomerUser::make());

        $this->post(Customers::url('customers.addresses.store', $customer), [
            '_form' => 'address-form', 'first_name' => 'Maria', 'last_name' => 'Santos', 'company' => 'Demo Store',
            'address_1' => '1 Demo Street', 'address_2' => 'Unit 2', 'barangay' => '', 'district' => '', 'city' => 'Manila',
            'state' => 'Metro Manila', 'postcode' => '1000', 'country' => 'Philippines', 'country_code' => 'PH',
            'telephone' => '9171234567', 'is_default' => '0',
        ])->assertSessionHasNoErrors();

        $row = DB::table(Customers::table('customer_address'))->where('customer_id', $customer)->first();
        $this->assertSame('Demo Store', $row->company);
        $this->assertSame('Unit 2', $row->address_2);
        $this->assertTrue((bool) $row->is_default);
    }
}
