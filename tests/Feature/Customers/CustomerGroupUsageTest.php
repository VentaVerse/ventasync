<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\CustomerGroups;
use App\Support\Customers\CustomerGroupUsage;
use App\Support\Customers\Customers;
use App\Support\Customers\Usage\ColumnUsage;
use App\Support\Customers\Usage\JsonUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\TestCase;

/** The usage counter: the shared kinds, column and JSON sources, and the counts a list shows. */
class CustomerGroupUsageTest extends TestCase
{
    use RefreshDatabase;

    private function usage(): CustomerGroupUsage
    {
        return app(CustomerGroupUsage::class);
    }

    public function test_the_shared_kinds_are_registered_in_listing_order(): void
    {
        $kinds = array_keys($this->usage()->kinds());

        $positions = array_map(fn (string $kind) => array_search($kind, $kinds, true), ['discounts', 'visibility', 'customers', 'orders']);
        $this->assertNotContains(false, $positions, 'every shared kind is registered');
        $this->assertSame($positions, array_values(array_unique($positions)));
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'discounts, visibility, customers, then orders');

        $this->assertSame(['discount', 'discounts'], $this->usage()->kinds()['discounts']);
        $this->assertSame(['customer', 'customers'], $this->usage()->kinds()['customers']);
        $this->assertSame(['order', 'orders'], $this->usage()->kinds()['orders']);
    }

    public function test_counts_give_every_kind_for_every_group_asked(): void
    {
        $resellers = CustomerRows::group('Resellers');
        $retail = CustomerRows::group('Retail');
        CustomerRows::discount($resellers);
        CustomerRows::discount($resellers);
        CustomerRows::visibility($retail);
        $customer = CustomerRows::customer(['customer_group_id' => $resellers]);
        CustomerRows::order($customer, $resellers, '100.00', '2026-03-01 10:00:00');

        $counts = $this->usage()->counts([$resellers, $retail, 999999]);

        $this->assertSame([$resellers, $retail, 999999], array_keys($counts));
        $this->assertSame(array_keys($this->usage()->kinds()), array_keys($counts[$resellers]));
        $this->assertSame([2, 0, 1, 1], [$counts[$resellers]['discounts'], $counts[$resellers]['visibility'], $counts[$resellers]['customers'], $counts[$resellers]['orders']]);
        $this->assertSame(1, $counts[$retail]['visibility']);
        $this->assertSame(0, array_sum($counts[999999]));
        $this->assertSame([], $this->usage()->counts([]));
    }

    public function test_a_source_on_a_missing_table_counts_nothing(): void
    {
        $usage = new CustomerGroupUsage;
        $usage->register(ColumnUsage::table('ghosts', 'ghost', 'ghosts', 'no_such_table'));
        $usage->register(JsonUsage::table('ghost_rules', 'ghost rule', 'ghost rules', 'no_such_table', ['group_ids']));

        $this->assertSame([5 => ['ghosts' => 0, 'ghost_rules' => 0]], $usage->counts([5]));
    }

    // These two tests point their sources at the shared tables instead of creating a table:
    // creating a table commits the test's transaction on MySQL, and a JSON column there
    // refuses the malformed list this test needs. Text columns hold the lists instead.

    public function test_a_json_source_counts_each_row_once_across_its_columns_and_reads_numbers_and_strings(): void
    {
        $customer = CustomerRows::customer();
        $row = fn (?string $one, ?string $two, string $kind = 'rule'): array => [
            'customer_id' => $customer, 'company' => $kind, 'address_1' => $one, 'address_2' => $two,
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('customer_addresses')->insert([
            $row(json_encode([3, 4]), json_encode(['3'])),
            $row(json_encode(['4']), null),
            $row(null, json_encode([3])),
            $row('not json', json_encode(['x', 3.5, '30'])),
            $row(json_encode([3]), null, 'other'),
        ]);

        $usage = (new CustomerGroupUsage)
            ->register(JsonUsage::table('rules', 'rule', 'rules', 'customer_addresses', ['address_1', 'address_2'], ['company' => 'rule']));

        $this->assertSame([3 => ['rules' => 2], 4 => ['rules' => 2], 30 => ['rules' => 1], 7 => ['rules' => 0]], $usage->counts([3, 4, 30, 7]));
    }

    public function test_phrases_and_the_refusal(): void
    {
        $usage = (new CustomerGroupUsage)
            ->register(ColumnUsage::table('discounts', 'discount', 'discounts', 'no_such_table'))
            ->register(ColumnUsage::table('customers', 'customer', 'customers', 'no_such_table'))
            ->register(ColumnUsage::table('orders', 'order', 'orders', 'no_such_table'));

        $this->assertSame(['2 discounts', '1 customer'], $usage->phrases(['customers' => 1, 'discounts' => 2, 'orders' => 0]));
        $this->assertSame('Resellers is used by 2 discounts and 1 customer.', $usage->refusal('Resellers', ['discounts' => 2, 'customers' => 1]));
        $this->assertSame('Resellers is used by 1 discount, 3 customers and 4 orders.', $usage->refusal('Resellers', ['discounts' => 1, 'customers' => 3, 'orders' => 4]));
        $this->assertNull($usage->refusal('Resellers', ['discounts' => 0]));
        $this->assertSame('a', CustomerGroupUsage::serial(['a']));
        $this->assertSame('a and b', CustomerGroupUsage::serial(['a', 'b']));
    }

    public function test_a_registered_source_blocks_the_delete_and_its_kind_replaces_one_of_the_same_name(): void
    {
        if (app(CustomerGroups::class)->defaultId() === null) {
            CustomerRows::group('Default', true);
        }
        $resellers = CustomerRows::group('Resellers');
        $members = [
            CustomerRows::customer(['customer_group_id' => $resellers]),
            CustomerRows::customer(['customer_group_id' => $resellers]),
        ];

        // A second source on the members' group column: the later registration under one
        // kind replaces the earlier, so the refusal names demo links once, beside customers.
        $this->usage()->register(ColumnUsage::table('links', 'link', 'links', 'customers', 'customer_group_id'));
        $this->usage()->register(ColumnUsage::table('links', 'demo link', 'demo links', 'customers', 'customer_group_id'));

        $group = Customers::model('customer_group')::query()->findOrFail($resellers);
        try {
            app(CustomerGroups::class)->delete($group);
            $this->fail('The delete was not refused.');
        } catch (ValidationException $e) {
            $this->assertSame('Resellers is used by 2 customers and 2 demo links.', $e->errors()['group'][0]);
        }

        DB::table('customers')->whereIn('id', $members)->delete();
        app(CustomerGroups::class)->delete($group);
        $this->assertFalse(Customers::model('customer_group')::query()->whereKey($resellers)->exists());
    }
}
