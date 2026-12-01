<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\CustomerGroups;
use App\Support\Customers\CustomerGroupUsage;
use App\Support\Customers\Customers;
use App\Support\Customers\Events\CustomerGroupsChanged;
use App\Support\Customers\Models\CustomerGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Customers\Fixtures\BuildsCustomerAccess;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\TestCase;

/** The group writer: names, the one default, the delete refusals, events and who may write. */
class CustomerGroupsTest extends TestCase
{
    use BuildsCustomerAccess;
    use RefreshDatabase;

    private function customerGroups(): CustomerGroups
    {
        return app(CustomerGroups::class);
    }

    private function table(): Builder
    {
        return Customers::model('customer_group')::query()->withoutGlobalScopes();
    }

    private function group(string $name, bool $default = false): CustomerGroup
    {
        return $this->table()->findOrFail(CustomerRows::group($name, $default));
    }

    /** The one default group, made when the database has none. */
    private function defaultGroup(): CustomerGroup
    {
        $id = $this->customerGroups()->defaultId();

        return $id === null ? $this->group('Default', true) : $this->table()->findOrFail($id);
    }

    /** "1 product limited to it", in the app's own words for the visibility kind. */
    private function visibilityPhrase(int $n): string
    {
        [$one, $many] = app(CustomerGroupUsage::class)->kinds()['visibility'];

        return $n.' '.($n === 1 ? $one : $many);
    }

    private function messageOn(callable $run, string $key): string
    {
        try {
            $run();
        } catch (ValidationException $e) {
            return $e->errors()[$key][0] ?? $this->fail("No error on {$key}: ".json_encode($e->errors()));
        }
        $this->fail('Expected a validation error.');
    }

    public function test_there_is_always_exactly_one_default(): void
    {
        $this->defaultGroup();
        $resellers = $this->group('Resellers');

        $this->customerGroups()->makeDefault($resellers);

        $this->assertSame(['Resellers'], $this->table()->where('is_default', true)->pluck('name')->all());
    }

    public function test_deleting_or_switching_off_the_default_is_refused(): void
    {
        $default = $this->defaultGroup();

        $this->assertSame(
            "{$default->name} is the default group and cannot be deleted.",
            $this->messageOn(fn () => $this->customerGroups()->delete($default), 'group'),
        );
        $this->messageOn(fn () => $this->customerGroups()->update($default, ['is_default' => false]), 'is_default');

        $this->assertTrue($this->table()->whereKey($default->id)->where('is_default', true)->exists());
    }

    public function test_a_group_in_use_is_refused_with_its_counts(): void
    {
        $this->defaultGroup();
        $resellers = $this->group('Resellers');
        CustomerRows::discount($resellers->id);
        CustomerRows::discount($resellers->id);
        CustomerRows::customer(['customer_group_id' => $resellers->id]);

        $this->assertSame(
            'Resellers is used by 2 discounts and 1 customer.',
            $this->messageOn(fn () => $this->customerGroups()->delete($resellers), 'group'),
        );
        $this->assertTrue($this->table()->whereKey($resellers->id)->exists());
    }

    public function test_the_refusal_is_a_serial_list_of_every_use_ending_with_a_period(): void
    {
        $this->defaultGroup();
        $resellers = $this->group('Resellers');
        CustomerRows::discount($resellers->id);
        CustomerRows::visibility($resellers->id);
        $customer = CustomerRows::customer(['customer_group_id' => $resellers->id]);
        CustomerRows::order($customer, $resellers->id, '500.00', '2026-02-01 09:00:00');
        CustomerRows::order($customer, $resellers->id, '700.00', '2026-02-02 09:00:00');

        $this->assertSame(
            'Resellers is used by 1 discount, '.$this->visibilityPhrase(1).', 1 customer and 2 orders.',
            $this->messageOn(fn () => $this->customerGroups()->delete($resellers), 'group'),
        );
    }

    public function test_one_use_reads_without_and(): void
    {
        $this->defaultGroup();
        $resellers = $this->group('Resellers');
        CustomerRows::order(CustomerRows::customer(), $resellers->id, '500.00', '2026-02-01 09:00:00');

        $this->assertSame('Resellers is used by 1 order.', $this->messageOn(fn () => $this->customerGroups()->delete($resellers), 'group'));
    }

    public function test_an_unused_group_is_deleted_with_its_event(): void
    {
        $this->defaultGroup();
        $resellers = $this->group('Resellers');
        Event::fake([CustomerGroupsChanged::class]);

        $this->customerGroups()->delete($resellers);

        $this->assertFalse($this->table()->whereKey($resellers->id)->exists());
        Event::assertDispatched(CustomerGroupsChanged::class, fn ($e) => $e->groupId === $resellers->id
            && $e->change === 'deleted'
            && $e->before === ['name' => 'Resellers', 'description' => null, 'is_default' => false]
            && $e->after === []);
    }

    public function test_an_integrity_violation_on_delete_becomes_a_refusal_and_other_errors_stay_errors(): void
    {
        $this->defaultGroup();
        $resellers = $this->group('Resellers');
        // What a restricting key the usage sources do not count does: the database refuses.
        $fail = function (string $state) {
            $pdo = new \PDOException('refused');
            $pdo->errorInfo = [$state, 1451, 'refused'];
            (new \ReflectionProperty(\Exception::class, 'code'))->setValue($pdo, $state);

            return new QueryException('testing', 'delete from customer_groups', [], $pdo);
        };
        $model = Customers::model('customer_group');
        $model::deleting(function () use ($fail) {
            throw $fail('23000');
        });

        $this->assertSame(
            'Resellers is still used elsewhere and cannot be deleted.',
            $this->messageOn(fn () => $this->customerGroups()->delete($resellers), 'group'),
        );
        $this->assertTrue($this->table()->whereKey($resellers->id)->exists());

        $model::flushEventListeners();
        $model::deleting(function () use ($fail) {
            throw $fail('HY000');
        });
        try {
            $this->expectException(QueryException::class);
            $this->customerGroups()->delete($resellers);
        } finally {
            $model::flushEventListeners();
        }
    }

    public function test_for_buyer_maps_null_to_the_default_and_unknown_to_null(): void
    {
        $default = $this->defaultGroup();
        $resellers = $this->group('Resellers');

        $this->assertSame($default->id, $this->customerGroups()->forBuyer(null));
        $this->assertNull($this->customerGroups()->forBuyer(999999));
        $this->assertSame($resellers->id, $this->customerGroups()->forBuyer($resellers->id));

        $this->table()->update(['is_default' => false]);
        $this->assertNull($this->customerGroups()->defaultId());
        $this->assertNull($this->customerGroups()->forBuyer(null));
    }

    public function test_names_are_unique_after_trim_and_case_fold(): void
    {
        $this->defaultGroup();
        $this->group('Resellers');

        $this->assertSame(
            'A customer group named resellers already exists.',
            $this->messageOn(fn () => $this->customerGroups()->create(['name' => '  resellers ']), 'name'),
        );

        $created = $this->customerGroups()->create(['name' => ' Wholesale ']);
        $this->assertSame('Wholesale', $created->name);

        $this->messageOn(fn () => $this->customerGroups()->update($created, ['name' => 'RESELLERS']), 'name');
        $this->assertSame('Wholesale', $this->table()->find($created->id)->name);

        // Its own name, cased differently, is not a clash.
        $this->assertSame('WHOLESALE', $this->customerGroups()->update($created, ['name' => 'WHOLESALE'])->name);
    }

    public function test_a_name_longer_than_64_characters_or_blank_is_refused(): void
    {
        $this->defaultGroup();
        $before = $this->table()->count();

        $this->messageOn(fn () => $this->customerGroups()->create(['name' => str_repeat('a', 65)]), 'name');
        $this->messageOn(fn () => $this->customerGroups()->create(['name' => '   ']), 'name');
        $this->messageOn(fn () => $this->customerGroups()->create(['name' => ['Resellers']]), 'name');

        $this->assertSame($before, $this->table()->count());
        $this->assertSame(str_repeat('a', 64), $this->customerGroups()->create(['name' => str_repeat('a', 64)])->name);
    }

    public function test_other_keys_are_refused(): void
    {
        $this->defaultGroup();

        $this->assertSame('Not allowed.', $this->messageOn(fn () => $this->customerGroups()->create(['name' => 'Retail', 'id' => 5]), 'id'));
        $this->assertFalse($this->table()->where('name', 'Retail')->exists());
    }

    public function test_update_makes_a_new_default_through_the_switch(): void
    {
        $this->defaultGroup();
        $resellers = $this->group('Resellers');

        $this->customerGroups()->update($resellers, ['name' => 'Wholesale', 'is_default' => true]);

        $this->assertSame(['Wholesale'], $this->table()->where('is_default', true)->pluck('name')->all());
    }

    public function test_create_as_default_moves_the_default_and_the_first_group_is_the_default(): void
    {
        $this->table()->delete();

        $first = $this->customerGroups()->create(['name' => 'Retail']);
        $this->assertSame($first->id, $this->customerGroups()->defaultId());

        $second = $this->customerGroups()->create(['name' => 'Resellers', 'is_default' => true]);
        $this->assertSame($second->id, $this->customerGroups()->defaultId());
        $this->assertSame(1, $this->table()->where('is_default', true)->count());
    }

    public function test_a_description_must_be_short_text_and_blank_is_cleared(): void
    {
        $this->defaultGroup();

        $this->messageOn(fn () => $this->customerGroups()->create(['name' => 'Retail', 'description' => str_repeat('a', 501)]), 'description');
        $this->messageOn(fn () => $this->customerGroups()->create(['name' => 'Retail', 'description' => ['x']]), 'description');
        $group = $this->customerGroups()->create(['name' => 'Retail', 'description' => '  Walk in  ']);
        $this->assertSame('Walk in', $group->description);

        $this->assertNull($this->customerGroups()->update($group, ['description' => '   '])->description);
    }

    public function test_groups_changed_fires_after_commit_only(): void
    {
        $this->defaultGroup();
        Event::fake([CustomerGroupsChanged::class]);

        try {
            \Illuminate\Support\Facades\DB::transaction(function () {
                $this->customerGroups()->create(['name' => 'Retail']);
                throw new \RuntimeException('roll back');
            });
        } catch (\RuntimeException) {
        }

        Event::assertNotDispatched(CustomerGroupsChanged::class);

        $created = $this->customerGroups()->create(['name' => 'Retail']);
        Event::assertDispatched(CustomerGroupsChanged::class, fn ($e) => $e->groupId === $created->id
            && $e->change === 'created' && $e->before === []
            && $e->after === ['name' => 'Retail', 'description' => null, 'is_default' => false]);
    }

    public function test_make_default_fires_one_event_per_changed_row(): void
    {
        $old = $this->defaultGroup();
        $resellers = $this->group('Resellers');
        Event::fake([CustomerGroupsChanged::class]);

        $this->customerGroups()->makeDefault($resellers);

        Event::assertDispatchedTimes(CustomerGroupsChanged::class, 2);
        Event::assertDispatched(CustomerGroupsChanged::class, fn ($e) => $e->groupId === $old->id && $e->after['is_default'] === false);
        Event::assertDispatched(CustomerGroupsChanged::class, fn ($e) => $e->groupId === $resellers->id && $e->after['is_default'] === true);
    }

    public function test_acting_as_a_user_without_the_edit_ability_is_refused(): void
    {
        $this->defaultGroup();
        $reader = $this->customerUser(['customer-groups.view', 'customers.edit']);
        $resellers = $this->group('Resellers');
        $writer = $this->customerGroups()->actingAs($reader);

        foreach ([
            fn () => $writer->create(['name' => 'Retail']),
            fn () => $writer->update($resellers, ['name' => 'Renamed']),
            fn () => $writer->makeDefault($resellers),
            fn () => $writer->delete($resellers),
        ] as $write) {
            $this->assertSame(CustomerGroups::REFUSED, $this->messageOn($write, 'group'));
        }

        $this->assertFalse($this->table()->where('name', 'Retail')->exists());
        $this->assertSame('Resellers', $this->table()->find($resellers->id)->name);
    }

    public function test_acting_as_an_editor_writes_and_the_events_name_them(): void
    {
        $this->defaultGroup();
        $editor = $this->customerUser(['customer-groups.edit'], 'Maria Santos');
        Event::fake([CustomerGroupsChanged::class]);

        $group = $this->customerGroups()->actingAs($editor)->create(['name' => 'Resellers']);
        $this->customerGroups()->actingAs($editor)->delete($group);

        Event::assertDispatched(CustomerGroupsChanged::class, fn ($e) => $e->change === 'created' && $e->by?->is($editor));
        Event::assertDispatched(CustomerGroupsChanged::class, fn ($e) => $e->change === 'deleted' && $e->by?->is($editor));
    }

    public function test_inside_a_request_with_no_user_the_writer_fails_closed_unless_marked_system(): void
    {
        $this->defaultGroup();
        Route::middleware('web')->post('/test-customer-groups-writer', function () {
            $writer = app(CustomerGroups::class);
            try {
                (request()->boolean('system') ? $writer->asSystem() : $writer)->create(['name' => 'Retail']);
            } catch (ValidationException) {
                return response('refused', 403);
            }

            return 'saved';
        });

        $this->post('/test-customer-groups-writer')->assertStatus(403);
        $this->assertFalse($this->table()->where('name', 'Retail')->exists());

        $this->actingAs($this->customerUser(['customer-groups.edit']))
            ->post('/test-customer-groups-writer')->assertOk();
        $this->assertTrue($this->table()->where('name', 'Retail')->exists());

        $this->table()->where('name', 'Retail')->delete();
        $this->app['auth']->forgetGuards();
        $this->post('/test-customer-groups-writer', ['system' => 1])->assertOk();
        $this->assertTrue($this->table()->where('name', 'Retail')->exists());
    }
}
