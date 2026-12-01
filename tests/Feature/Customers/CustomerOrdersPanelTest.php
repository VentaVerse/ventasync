<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\Contracts\CustomerOrders;
use App\Support\Customers\CustomerOrderRow;
use App\Support\Customers\Customers;
use App\Support\Customers\NoCustomerOrders;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Carbon;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\Feature\Customers\Fixtures\CustomerUser;
use Tests\TestCase;

/**
 * The orders panel on the customer page, drawn from whatever the app's CustomerOrders gives: the
 * latest ten, "10 of N" when there are more, each with its status and total and a link when the
 * app has one. A reader the app does not let see orders gets no panel.
 */
class CustomerOrdersPanelTest extends TestCase
{
    use RefreshDatabase;

    /** Orders that only this test hands out: $count orders, numbered down from $count. */
    private function bindOrders(int $count, bool $visible = true, bool $links = true): void
    {
        $this->app->instance(CustomerOrders::class, new class($count, $visible, $links) implements CustomerOrders
        {
            public ?int $askedFor = null;

            public function __construct(private int $count, private bool $visible, private bool $links) {}

            public function visibleTo(?Authenticatable $user): bool
            {
                return $this->visible && $user !== null;
            }

            public function forCustomer(Model $customer, int $perPage, int $page = 1): LengthAwarePaginator
            {
                $this->askedFor = (int) $customer->getKey();
                $rows = [];
                for ($n = $this->count; $n > max(0, $this->count - $perPage); $n--) {
                    $rows[] = new CustomerOrderRow(
                        id: $n, number: 'DEMO-'.$n, placedAt: Carbon::parse('2026-01-01')->addDays($n),
                        status: $n % 2 === 0 ? 'Complete' : 'Pending', tone: $n % 2 === 0 ? 'good' : 'warn',
                        total: 'PHP '.$n.'00.00', url: $this->links ? 'https://example.test/orders/'.$n : null,
                    );
                }

                return new Paginator($rows, $this->count, $perPage, $page);
            }
        });
    }

    public function test_the_panel_lists_the_latest_ten_of_many(): void
    {
        $id = CustomerRows::customer();
        $this->bindOrders(12);

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.edit', $id))->assertOk()->getContent();

        $this->assertSame($id, app(CustomerOrders::class)->askedFor);
        $this->assertMatchesRegularExpression('/data-order-count>\s*10 of 12/', $html);
        $this->assertSame(10, substr_count($html, 'data-order="'));
        $this->assertMatchesRegularExpression('/data-order="12".*?href="https:\/\/example\.test\/orders\/12">#DEMO-12<.*?2026-01-13.*?badge--good[^>]*>Complete<.*?PHP 1200\.00/s', $html);
        $this->assertStringNotContainsString('data-order="2"', $html);
    }

    public function test_a_few_orders_are_counted_and_a_missing_link_is_plain_text(): void
    {
        $id = CustomerRows::customer();
        $this->bindOrders(1, links: false);

        $html = $this->actingAs(CustomerUser::make())->get(Customers::url('customers.edit', $id))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-order-count>\s*1 order</', $html);
        $this->assertMatchesRegularExpression('/<span class="mono">#DEMO-1<\/span>/', $html);
    }

    public function test_no_orders_says_so(): void
    {
        $id = CustomerRows::customer();
        $this->bindOrders(0);

        $this->actingAs(CustomerUser::make())->get(Customers::url('customers.edit', $id))->assertOk()
            ->assertSee('data-orders', false)->assertSee('No orders');
    }

    public function test_a_reader_who_may_not_see_orders_gets_no_panel(): void
    {
        $id = CustomerRows::customer();

        $this->bindOrders(3, visible: false);
        $this->actingAs(CustomerUser::make())->get(Customers::url('customers.edit', $id))->assertOk()
            ->assertDontSee('data-orders', false);

        $this->app->instance(CustomerOrders::class, new NoCustomerOrders);
        $this->get(Customers::url('customers.edit', $id))->assertOk()->assertDontSee('data-orders', false);
    }
}
