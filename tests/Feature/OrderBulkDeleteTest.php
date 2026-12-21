<?php

namespace Tests\Feature;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\Catalog\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function person(array $keys): User
    {
        $group = UserGroup::create(['name' => 'Group ' . uniqid()]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function order(): int
    {
        $this->post(route('orders.store'), [
            'firstname' => 'Juan', 'lastname' => 'Dela Cruz', 'order_status_id' => 1,
            'products' => [['product_id' => 1, 'name' => 'Test Widget', 'sku' => 'TW-1', 'quantity' => 2, 'price' => 100, 'cost' => 40]],
        ])->assertRedirect();

        return (int) Order::max('order_id');
    }

    public function test_the_list_has_a_tick_on_every_row_and_a_delete_for_the_ticked_ones(): void
    {
        $this->actingAs($this->person(['view_sales/order', 'manage_sales/order']));
        $id = $this->order();

        $html = $this->get(route('orders.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-all-check', $html);
        $this->assertMatchesRegularExpression('/name="ids\[\]"[^>]*value="' . $id . '"|value="' . $id . '"[^>]*name="ids\[\]"/', $html);
        $this->assertStringContainsString('form="orders-bulk"', $html);
        $this->assertStringContainsString('action="' . route('orders.bulk') . '"', $html);
    }

    public function test_the_ticked_orders_are_deleted_and_the_rest_stay(): void
    {
        $this->actingAs($this->person(['view_sales/order', 'manage_sales/order']));
        $first = $this->order();
        $second = $this->order();
        $kept = $this->order();

        $this->from(route('orders.index', ['page' => 2]))
            ->post(route('orders.bulk'), ['ids' => [$first, $second]])
            ->assertRedirect(route('orders.index', ['page' => 2]))
            ->assertSessionHas('status', '2 orders deleted.');

        $this->assertSame([$kept], Order::pluck('order_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_read_access_cannot_delete_ticked_orders(): void
    {
        $this->actingAs($this->person(['view_sales/order', 'manage_sales/order']));
        $id = $this->order();

        $this->actingAs($this->person(['view_sales/order']))
            ->post(route('orders.bulk'), ['ids' => [$id]])
            ->assertSessionHas('error');

        $this->assertNotNull(Order::where('order_id', $id)->first());
    }
}
