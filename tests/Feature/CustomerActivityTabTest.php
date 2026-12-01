<?php

namespace Tests\Feature;

use App\Support\Customers\Customers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Customers\Fixtures\CustomerUser;
use Tests\TestCase;

class CustomerActivityTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_and_address_saves_show_on_the_activity_tab_newest_first(): void
    {
        $this->withoutVite();
        $this->actingAs(CustomerUser::make('Ana Cruz'));

        $this->post(Customers::url('customers.store'), ['first_name' => 'Maria', 'last_name' => 'Santos'])->assertSessionHasNoErrors();
        $id = (int) \App\Models\Customer::query()->value('id');
        $this->patch(Customers::url('customers.update', $id), ['email' => 'maria@example.test'])->assertSessionHasNoErrors();
        $this->post(Customers::url('customers.addresses.store', $id), ['city' => 'Pasig'])->assertSessionHasNoErrors();

        $html = $this->get(Customers::url('customers.edit', $id).'?tab=activity')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-tab="activity"/', $html);
        $this->assertMatchesRegularExpression('/Changed addresses.*?by Ana Cruz.*?Changed email.*?Created/s', $html);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'Customer', 'subject_id' => $id, 'action' => 'created', 'subject_label' => 'Maria Santos']);
    }

    public function test_another_customers_entries_stay_off_the_tab(): void
    {
        $this->withoutVite();
        $this->actingAs(CustomerUser::make());

        $this->post(Customers::url('customers.store'), ['first_name' => 'Maria', 'last_name' => 'Santos']);
        $this->post(Customers::url('customers.store'), ['first_name' => 'Pedro', 'last_name' => 'Reyes']);
        $first = (int) \App\Models\Customer::query()->orderBy('id')->value('id');

        $html = $this->get(Customers::url('customers.edit', $first).'?tab=activity')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'class="hist__item"'));
    }
}
