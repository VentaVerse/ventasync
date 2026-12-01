<?php

namespace Tests\Feature;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AppDashboardPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync-catalog');
    }

    private function tokenFor(array $keys, string $username): string
    {
        $group = UserGroup::create(['name' => 'App ' . $username]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());
        User::factory()->create(['username' => $username, 'password' => Hash::make('secret-pass'), 'user_group_id' => $group->id]);

        return (string) $this->postJson('/api/login', ['username' => $username, 'password' => 'secret-pass'])->assertOk()->json('token');
    }

    private function as(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']);
    }

    public function test_the_app_dashboard_needs_the_orders_view_grant(): void
    {
        $stranger = $this->tokenFor(['view_catalog/product'], 'stranger');

        $this->as($stranger)->getJson('/api/dashboard')->assertForbidden();
        $this->as($stranger)->getJson('/api/dashboard/chart-data')->assertForbidden();

        $reader = $this->tokenFor(['view_sales/order'], 'reader');

        $this->as($reader)->getJson('/api/dashboard')->assertOk()->assertJsonStructure(['stats', 'chart', 'recent_orders']);
        $this->as($reader)->getJson('/api/dashboard/chart-data')->assertOk()->assertJsonStructure(['labels', 'revenue', 'orders']);
    }
}
