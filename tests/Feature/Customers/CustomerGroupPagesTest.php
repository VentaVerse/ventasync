<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\CustomerGroups;
use App\Support\Customers\CustomerGroupUsage;
use App\Support\Customers\Customers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Customers\Fixtures\BuildsCustomerAccess;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\Feature\Customers\Fixtures\CustomerUser;
use Tests\TestCase;

/** The customer group list, the group page and the group doors, as an admin uses them. */
class CustomerGroupPagesTest extends TestCase
{
    use BuildsCustomerAccess;
    use RefreshDatabase;

    private function defaultId(): int
    {
        return app(CustomerGroups::class)->defaultId() ?? CustomerRows::group('Retail', true);
    }

    private function groupName(int $id): ?string
    {
        return Customers::model('customer_group')::query()->withoutGlobalScopes()->whereKey($id)->value('name');
    }

    private function isDefault(int $id): bool
    {
        return (bool) Customers::model('customer_group')::query()->withoutGlobalScopes()->whereKey($id)->value('is_default');
    }

    private function phrase(string $kind, int $n): string
    {
        [$one, $many] = app(CustomerGroupUsage::class)->kinds()[$kind];

        return $n.' '.($n === 1 ? $one : $many);
    }

    public function test_the_list_shows_each_group_with_its_default_badge_description_and_uses(): void
    {
        $default = $this->defaultId();
        $resellers = CustomerRows::group('Resellers');
        Customers::model('customer_group')::query()->withoutGlobalScopes()->whereKey($resellers)->update(['description' => 'Shops that buy to sell again.']);
        CustomerRows::customer(['customer_group_id' => $resellers]);
        CustomerRows::discount($resellers);

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customer-groups.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-group="'.$default.'".*?data-default/s', $html);
        $this->assertStringContainsString('Shops that buy to sell again.', $html);
        $this->assertMatchesRegularExpression('/data-group="'.$resellers.'".*?data-use="customers">1</s', $html);
        $this->assertMatchesRegularExpression('/data-group="'.$resellers.'".*?data-use="discounts">1</s', $html);
        // A kind nothing on the page uses draws no column.
        $this->assertStringNotContainsString('data-use-head="orders"', $html);
        $this->assertStringContainsString('New customer group', $html);
        $this->assertStringContainsString('action="'.Customers::url('customer-groups.destroy', $resellers).'"', $html);
        $this->assertStringContainsString('action="'.Customers::url('customer-groups.default', $resellers).'"', $html);
        $this->assertStringNotContainsString('action="'.Customers::url('customer-groups.destroy', $default).'"', $html);
    }

    public function test_the_search_narrows_the_list_and_an_empty_search_says_so(): void
    {
        $this->defaultId();
        CustomerRows::group('Resellers');
        CustomerRows::group('Wholesale');
        $this->actingAs(CustomerUser::make());

        $this->get(Customers::url('customer-groups.index', ['q' => 'resell']))->assertOk()
            ->assertSee('Resellers')->assertDontSee('Wholesale');

        $this->get(Customers::url('customer-groups.index', ['q' => '100%']))->assertOk()
            ->assertSee('No customer groups match this search');
    }

    public function test_a_store_with_no_groups_offers_the_first_one(): void
    {
        Customers::model('customer_group')::query()->withoutGlobalScopes()->delete();

        $this->actingAs(CustomerUser::make())->get(Customers::url('customer-groups.index'))->assertOk()
            ->assertSee('No customer groups yet')
            ->assertSee(Customers::url('customer-groups.create'), false);
    }

    public function test_a_reader_sees_every_group_control_and_each_change_is_refused(): void
    {
        $default = $this->defaultId();
        $resellers = CustomerRows::group('Resellers');
        $this->actingAs($this->customerUser(['customer-groups.view']));

        $list = $this->get(Customers::url('customer-groups.index'))->assertOk()->getContent();
        $this->assertStringContainsString('New customer group', $list);
        $this->assertStringContainsString('action="'.Customers::url('customer-groups.destroy', $resellers).'"', $list);
        $this->assertStringContainsString('action="'.Customers::url('customer-groups.default', $resellers).'"', $list);

        $page = $this->get(Customers::url('customer-groups.edit', $resellers))->assertOk()->getContent();
        $this->assertStringContainsString('<form id="group-form"', $page);
        $this->assertStringContainsString('Resellers', $page);

        $this->get(Customers::url('customer-groups.create'))->assertOk();
        $this->assertRefused($this->post(Customers::url('customer-groups.store'), ['name' => 'Wholesale']));
        $this->assertRefused($this->patch(Customers::url('customer-groups.update', $resellers), ['name' => 'Renamed']));
        $this->assertRefused($this->post(Customers::url('customer-groups.default', $resellers)));
        $this->assertRefused($this->delete(Customers::url('customer-groups.destroy', $resellers)));

        $this->assertSame('Resellers', $this->groupName($resellers));
        $this->assertTrue($this->isDefault($default));
    }

    public function test_without_the_view_ability_the_pages_are_refused(): void
    {
        $resellers = CustomerRows::group('Resellers');
        $this->actingAs($this->customerUser(['customers.view']));

        $this->get(Customers::url('customer-groups.index'))->assertForbidden();
        $this->get(Customers::url('customer-groups.edit', $resellers))->assertForbidden();
    }

    public function test_the_page_says_what_uses_the_group(): void
    {
        $this->defaultId();
        $resellers = CustomerRows::group('Resellers');
        $unused = CustomerRows::group('Wholesale');
        CustomerRows::customer(['customer_group_id' => $resellers]);
        CustomerRows::discount($resellers);
        CustomerRows::discount($resellers);
        $this->actingAs(CustomerUser::make());

        $this->get(Customers::url('customer-groups.edit', $resellers))->assertOk()
            ->assertSee('Used by '.$this->phrase('discounts', 2).' and '.$this->phrase('customers', 1).'.');
        $this->get(Customers::url('customer-groups.edit', $unused))->assertOk()->assertSee('Not used yet.');
        $this->get(Customers::url('customer-groups.edit', 999999))->assertNotFound();
    }

    public function test_the_default_group_offers_neither_make_default_nor_delete(): void
    {
        $default = $this->defaultId();
        $this->actingAs(CustomerUser::make());

        $html = $this->get(Customers::url('customer-groups.edit', $default))->assertOk()->getContent();

        // The update form posts to the same address, so the delete is looked for by its method.
        $this->assertStringNotContainsString('value="DELETE"', $html);
        $this->assertStringNotContainsString('action="'.Customers::url('customer-groups.default', $default).'"', $html);
        $this->assertStringNotContainsString('name="is_default"', $html);
    }

    public function test_a_new_group_is_created_and_opened(): void
    {
        $this->defaultId();
        $this->actingAs(CustomerUser::make());

        $response = $this->post(Customers::url('customer-groups.store'), ['name' => '  Resellers ', 'description' => 'Shops.', 'is_default' => '0']);

        $id = (int) Customers::model('customer_group')::query()->withoutGlobalScopes()->where('name', 'Resellers')->value('id');
        $this->assertGreaterThan(0, $id);
        $response->assertRedirect(Customers::url('customer-groups.edit', $id))->assertSessionHas('status');
        $this->assertFalse($this->isDefault($id));
    }

    public function test_the_writer_refusals_come_back_under_their_fields(): void
    {
        $this->defaultId();
        CustomerRows::group('Resellers');
        $this->actingAs(CustomerUser::make());

        $this->from(Customers::url('customer-groups.create'))
            ->post(Customers::url('customer-groups.store'), ['name' => 'RESELLERS'])
            ->assertRedirect(Customers::url('customer-groups.create'))
            ->assertSessionHasErrors(['name' => 'A customer group named RESELLERS already exists.']);

        $this->post(Customers::url('customer-groups.store'), ['name' => str_repeat('a', CustomerGroups::NAME_MAX + 1)])
            ->assertSessionHasErrors('name');
    }

    public function test_a_group_is_renamed_and_an_unticked_default_changes_nothing(): void
    {
        $default = $this->defaultId();
        $resellers = CustomerRows::group('Resellers');
        $this->actingAs(CustomerUser::make());

        $this->patch(Customers::url('customer-groups.update', $resellers), ['name' => 'Trade', 'description' => ''])
            ->assertRedirect(Customers::url('customer-groups.edit', $resellers));
        $this->assertSame('Trade', $this->groupName($resellers));

        // The form cannot switch the default off: an absent or unticked box leaves it.
        $this->put(Customers::url('customer-groups.update', $default), ['name' => $this->groupName($default), 'is_default' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->isDefault($default));

        $this->patch(Customers::url('customer-groups.update', 999999), ['name' => 'Gone'])->assertNotFound();
    }

    public function test_make_default_moves_the_default(): void
    {
        $default = $this->defaultId();
        $resellers = CustomerRows::group('Resellers');
        $this->actingAs(CustomerUser::make());

        $this->from(Customers::url('customer-groups.index'))
            ->post(Customers::url('customer-groups.default', $resellers))
            ->assertRedirect(Customers::url('customer-groups.index'))
            ->assertSessionHas('status');

        $this->assertTrue($this->isDefault($resellers));
        $this->assertFalse($this->isDefault($default));
    }

    public function test_a_delete_refused_by_the_writer_shows_as_a_banner_on_the_list(): void
    {
        $default = $this->defaultId();
        $resellers = CustomerRows::group('Resellers');
        CustomerRows::customer(['customer_group_id' => $resellers]);
        $list = Customers::url('customer-groups.index');
        $this->actingAs(CustomerUser::make());

        $refused = 'Resellers is used by '.$this->phrase('customers', 1).'.';
        $this->from($list)->delete(Customers::url('customer-groups.destroy', $resellers))
            ->assertRedirect($list)
            ->assertSessionHasErrors(['group' => $refused]);
        $this->get($list)->assertOk()->assertSee('data-refusal', false)->assertSee($refused);

        $this->from($list)->delete(Customers::url('customer-groups.destroy', $default))
            ->assertSessionHasErrors('group');

        $this->assertSame('Resellers', $this->groupName($resellers));
        $this->assertNotNull($this->groupName($default));
    }

    public function test_an_unused_group_is_deleted(): void
    {
        $this->defaultId();
        $unused = CustomerRows::group('Wholesale');
        $this->actingAs(CustomerUser::make());

        $this->delete(Customers::url('customer-groups.destroy', $unused))
            ->assertRedirect(Customers::url('customer-groups.index'))
            ->assertSessionHas('status');

        $this->assertNull($this->groupName($unused));
    }
}
