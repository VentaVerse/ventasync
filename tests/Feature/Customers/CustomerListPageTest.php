<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\Customers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Customers\Fixtures\BuildsCustomerAccess;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\Feature\Customers\Fixtures\CustomerUser;
use Tests\TestCase;

/** The customer list: its search, filters, counts, empty states and who sees which controls. */
class CustomerListPageTest extends TestCase
{
    use BuildsCustomerAccess;
    use RefreshDatabase;

    /** @param  array<string, string>  $query */
    private function rows(array $query = []): array
    {
        $html = $this->get(Customers::url('customers.index', $query))->assertOk()->getContent();
        preg_match_all('/data-customer="(\d+)"/', $html, $found);

        return array_map('intval', $found[1]);
    }

    public function test_the_search_finds_every_word_of_a_name_and_a_whole_email_or_telephone(): void
    {
        $maria = CustomerRows::customer(['first_name' => 'Maria Clara', 'last_name' => 'Santos', 'email' => 'maria@example.test', 'telephone' => '9171234567']);
        $juan = CustomerRows::customer(['first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test']);
        $this->actingAs(CustomerUser::make());

        $this->assertSame([$maria], $this->rows(['q' => 'Maria Santos']));
        $this->assertSame([$maria], $this->rows(['q' => 'santos maria']));
        $this->assertSame([$juan], $this->rows(['q' => 'juan@example.test']));
        $this->assertSame([$maria], $this->rows(['q' => '917123']));
        $this->assertSame([], $this->rows(['q' => 'Maria Cruz']));
        // A typed wildcard is a character, not "anything".
        $this->assertSame([], $this->rows(['q' => '%']));
    }

    public function test_the_group_and_enabled_filters(): void
    {
        $resellers = CustomerRows::group('Resellers');
        $inGroup = CustomerRows::customer(['customer_group_id' => $resellers]);
        $noGroup = CustomerRows::customer(['customer_group_id' => null]);
        $disabled = CustomerRows::customer(['customer_group_id' => null, 'enabled' => false]);
        $this->actingAs(CustomerUser::make());

        $this->assertSame([$inGroup], $this->rows(['group' => (string) $resellers]));
        $this->assertSame([$disabled, $noGroup], $this->rows(['group' => 'none']));
        $this->assertSame([$disabled], $this->rows(['enabled' => '0']));
        $this->assertSame([$noGroup, $inGroup], $this->rows(['enabled' => '1']));
        $this->assertSame([$noGroup], $this->rows(['group' => 'none', 'enabled' => '1']));
        // A group that is not there filters nothing.
        $this->assertSame([$disabled, $noGroup, $inGroup], $this->rows(['group' => '999999']));
    }

    public function test_each_row_shows_its_name_email_group_orders_and_disabled_badge(): void
    {
        $resellers = CustomerRows::group('Resellers');
        $id = CustomerRows::customer(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test', 'customer_group_id' => $resellers, 'enabled' => false]);
        CustomerRows::order($id, $resellers, '100.00', '2026-01-02 10:00:00');
        CustomerRows::order($id, $resellers, '200.00', '2026-01-03 10:00:00');

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-customer="'.$id.'".*?Maria Santos.*?data-disabled.*?maria@example\.test.*?Resellers.*?<span class="mono">2<\/span>/s', $html);
        $this->assertStringContainsString(Customers::url('customers.edit', $id), $html);
    }

    public function test_the_list_is_paged_newest_first(): void
    {
        $ids = [];
        for ($i = 0; $i < (int) config('customers.per_page.customers') + 1; $i++) {
            $ids[] = CustomerRows::customer();
        }
        $this->actingAs(CustomerUser::make());

        $first = $this->rows();
        $this->assertCount((int) config('customers.per_page.customers'), $first);
        $this->assertSame(max($ids), $first[0]);
        $this->assertSame([min($ids)], $this->rows(['page' => '2']));
    }

    public function test_the_empty_states(): void
    {
        $this->actingAs(CustomerUser::make());

        $this->get(Customers::url('customers.index'))->assertOk()
            ->assertSee('No customers')
            ->assertSee(Customers::url('customers.create'), false);

        CustomerRows::customer(['first_name' => 'Juan']);
        $this->get(Customers::url('customers.index', ['q' => 'Nobody']))->assertOk()
            ->assertSee('No matches')
            ->assertSee('Clear filters');
    }

    public function test_a_reader_sees_every_write_control(): void
    {
        $id = CustomerRows::customer();
        $this->actingAs($this->customerUser(['customers.view']));

        $html = $this->get(Customers::url('customers.index'))->assertOk()->getContent();

        $this->assertStringContainsString('New customer', $html);
        $this->assertStringContainsString('value="DELETE"', $html);
        $this->assertStringContainsString(Customers::url('customers.edit', $id), $html);
        $this->assertRefused($this->delete(Customers::url('customers.destroy', $id)));
    }

    public function test_an_editor_gets_new_and_delete(): void
    {
        $id = CustomerRows::customer();
        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.index'))->assertOk()->getContent();

        $this->assertStringContainsString('New customer', $html);
        $this->assertStringContainsString('action="'.Customers::url('customers.destroy', $id).'"', $html);
    }

    public function test_without_the_view_ability_the_list_is_refused(): void
    {
        $this->actingAs($this->customerUser(['customer-groups.view']));

        $this->get(Customers::url('customers.index'))->assertForbidden();
    }
}
