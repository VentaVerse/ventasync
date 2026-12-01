<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\Contracts\CustomerOrders;
use App\Support\Customers\Contracts\CustomerRecordTabs;
use App\Support\Customers\Customers;
use App\Support\Customers\NoCustomerOrders;
use App\Support\Customers\NoRecordTabs;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\Feature\Customers\Fixtures\CustomerUser;
use Tests\TestCase;

/**
 * The tabs of a saved customer's page: Details, Addresses with its count, Orders while the app
 * lets the reader see orders, then the app's own; the open one named in the address.
 */
class CustomerRecordTabsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        View::addNamespace('customer-tabs-demo', __DIR__.'/Fixtures/views');
        $this->withoutVite();
    }

    private function bindOrders(int $count): void
    {
        $this->app->instance(CustomerOrders::class, new class($count) implements CustomerOrders
        {
            public function __construct(private int $count) {}

            public function visibleTo(?Authenticatable $user): bool
            {
                return $user !== null;
            }

            public function forCustomer(Model $customer, int $perPage, int $page = 1): LengthAwarePaginator
            {
                return new Paginator([], $this->count, $perPage, $page);
            }
        });
    }

    private function bindTabs(array $tabs): void
    {
        $this->app->instance(CustomerRecordTabs::class, new class($tabs) implements CustomerRecordTabs
        {
            public function __construct(private array $tabs) {}

            public function tabs(Model $customer, bool $mayEdit): array
            {
                return $this->tabs;
            }
        });
    }

    /** @return list<string> the tab keys in the order the page draws them */
    private function tabKeys(string $html): array
    {
        preg_match_all('/role="tab"[^>]*data-tab="([^"]+)"/', $html, $m);

        return $m[1];
    }

    private function address(int $customer): void
    {
        DB::table('customer_addresses')->insert([
            'customer_id' => $customer, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'address_1' => '1 Demo Street', 'city' => 'Demo City', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_shared_tabs_come_first_with_their_counts_then_the_apps_own(): void
    {
        $id = CustomerRows::customer();
        $this->address($id);
        $this->address($id);
        $this->bindOrders(14);
        $this->bindTabs([
            'notes' => ['label' => 'Notes', 'view' => 'customer-tabs-demo::demo-tab', 'count' => 3],
            'orders' => ['label' => 'Not the orders', 'view' => 'customer-tabs-demo::demo-tab'],
        ]);

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.edit', $id))->assertOk()->getContent();

        $this->assertSame(['details', 'addresses', 'orders', 'notes'], $this->tabKeys($html));
        $this->assertMatchesRegularExpression('/data-tab="addresses"[^>]*>\s*Addresses\s*<span class="tab__count">2<\/span>/', $html);
        $this->assertMatchesRegularExpression('/data-tab="orders"[^>]*>\s*Orders\s*<span class="tab__count">14<\/span>/', $html);
        $this->assertMatchesRegularExpression('/data-tab="notes"[^>]*>\s*Notes\s*<span class="tab__count">3<\/span>/', $html);
        $this->assertStringNotContainsString('Not the orders', $html);
        $this->assertStringContainsString('data-demo-tab>Notes for Juan, editable', $html);

        // Details opens unless the address names another tab; the others start hidden.
        $this->assertMatchesRegularExpression('/id="customer-panel-details"[^>]*tabindex="0"\s*>/', $html);
        $this->assertMatchesRegularExpression('/id="customer-panel-addresses"[^>]*hidden/', $html);
    }

    public function test_the_address_picks_the_open_tab_and_an_unknown_one_opens_details(): void
    {
        $id = CustomerRows::customer();
        $this->actingAs(CustomerUser::make());

        $html = $this->get(Customers::url('customers.edit', [$id, 'tab' => 'addresses']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-tab="addresses"\s+aria-selected="true"/', $html);
        $this->assertMatchesRegularExpression('/id="customer-panel-details"[^>]*hidden/', $html);

        $html = $this->get(Customers::url('customers.edit', [$id, 'tab' => 'nowhere']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-tab="details"\s+aria-selected="true"/', $html);
    }

    public function test_an_app_without_orders_has_no_orders_tab_and_no_tabs_of_its_own(): void
    {
        $id = CustomerRows::customer();
        $this->app->instance(CustomerOrders::class, new NoCustomerOrders);
        $this->app->instance(CustomerRecordTabs::class, new NoRecordTabs);

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.edit', $id))->assertOk()->getContent();

        $this->assertSame(['details', 'addresses'], $this->tabKeys($html));
    }

    public function test_a_failed_save_opens_details_whatever_the_address_says(): void
    {
        $id = CustomerRows::customer();
        $edit = Customers::url('customers.edit', [$id, 'tab' => 'addresses']);

        $this->actingAs(CustomerUser::make())->from($edit)
            ->patch(Customers::url('customers.update', $id), ['first_name' => ''])
            ->assertRedirect($edit);

        $html = $this->get($edit)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-tab="details"\s+aria-selected="true"[^>]*data-tab-start/', $html);
    }

    public function test_a_new_customer_has_no_tabs(): void
    {
        $this->actingAs(CustomerUser::make())->get(Customers::url('customers.create'))->assertOk()
            ->assertDontSee('role="tablist"', false);
    }
}
