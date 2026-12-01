<?php

namespace Tests\Feature\Customers;

use App\Support\Customers\Contracts\CustomerAppFields;
use App\Support\Customers\CustomerRules;
use App\Support\Customers\CustomerWriter;
use App\Support\Customers\NoAppFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\TestCase;

/** The shared limits, and how an app's own fields join them. */
class CustomerRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(CustomerAppFields::class, NoAppFields::class);
    }

    private function rules(): CustomerRules
    {
        return app(CustomerRules::class);
    }

    private function errorsOf(callable $call): array
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation error.');
    }

    public function test_each_shared_column_holds_its_limit_and_no_more(): void
    {
        $fits = [
            'first_name' => str_repeat('a', 128), 'last_name' => str_repeat('b', 128),
            'email' => str_repeat('c', 242).'@example.test', 'telephone' => str_repeat('9', 32),
        ];
        $this->assertEquals($fits, $this->rules()->validate($fits));

        foreach (['first_name' => 129, 'last_name' => 129, 'telephone' => 33] as $key => $length) {
            $this->assertArrayHasKey($key, $this->errorsOf(fn () => $this->rules()->validate(array_merge($fits, [$key => str_repeat('a', $length)]))), $key);
        }
        $this->assertArrayHasKey('email', $this->errorsOf(fn () => $this->rules()->validate(array_merge($fits, ['email' => 'not an email']))));
    }

    public function test_names_are_required_on_create_only(): void
    {
        $this->assertSame(['first_name', 'last_name'], array_keys($this->errorsOf(fn () => $this->rules()->validate([]))));

        $customer = app(CustomerWriter::class)->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        $this->assertSame(['telephone' => '0917'], $this->rules()->validate(['telephone' => '0917'], $customer));
        $this->assertArrayHasKey('first_name', $this->errorsOf(fn () => $this->rules()->validate(['first_name' => ''], $customer)));
    }

    public function test_a_group_that_does_not_exist_is_refused_and_null_clears_it(): void
    {
        $this->assertSame(
            ['customer_group_id' => ['That customer group does not exist.']],
            $this->errorsOf(fn () => $this->rules()->validate(['first_name' => 'Maria', 'last_name' => 'Santos', 'customer_group_id' => 999999])),
        );

        $group = CustomerRows::group('Resellers');
        $this->assertSame($group, $this->rules()->validate(['first_name' => 'Maria', 'last_name' => 'Santos', 'customer_group_id' => $group])['customer_group_id']);
        $this->assertNull($this->rules()->validate(['first_name' => 'Maria', 'last_name' => 'Santos', 'customer_group_id' => null])['customer_group_id']);
        $this->assertArrayHasKey('first_name', $this->errorsOf(fn () => $this->rules()->validate(['first_name' => ['Maria'], 'last_name' => 'Santos'])));
    }

    public function test_address_limits(): void
    {
        $fits = ['postcode' => str_repeat('1', 16), 'telephone' => str_repeat('9', 32), 'country' => str_repeat('P', 128), 'country_code' => 'PH', 'city' => 'Manila'];
        $this->assertEquals($fits, $this->rules()->validateAddress($fits, null));

        foreach (['postcode' => 17, 'telephone' => 33, 'country' => 129, 'country_code' => 3] as $key => $length) {
            $this->assertArrayHasKey($key, $this->errorsOf(fn () => $this->rules()->validateAddress(array_merge($fits, [$key => str_repeat('1', $length)]), null)), $key);
        }
    }

    public function test_an_apps_fields_join_the_shared_rules(): void
    {
        $this->app->bind(CustomerAppFields::class, fn () => new class extends NoAppFields
        {
            public function customerRules(?Model $customer): array
            {
                return ['email' => ['required'], 'loyalty_code' => ['nullable', 'string', 'max:8']];
            }

            public function addressRules(?Model $address): array
            {
                return ['delivery_note' => ['nullable', 'string', 'max:20']];
            }
        });

        // The app's rule for a shared key is added: the shared email check still applies.
        $this->assertArrayHasKey('email', $this->errorsOf(fn () => $this->rules()->validate(['first_name' => 'Maria', 'last_name' => 'Santos'])));
        $this->assertArrayHasKey('email', $this->errorsOf(fn () => $this->rules()->validate(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'nope'])));

        $valid = $this->rules()->validate(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test', 'loyalty_code' => 'ABC']);
        $this->assertSame('ABC', $valid['loyalty_code']);
        $this->assertArrayHasKey('loyalty_code', $this->errorsOf(fn () => $this->rules()->validate(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test', 'loyalty_code' => str_repeat('A', 9)])));

        $this->assertEquals(['city' => 'Manila', 'delivery_note' => 'Gate 2'], $this->rules()->validateAddress(['city' => 'Manila', 'delivery_note' => 'Gate 2'], null));
        $this->assertSame(['Not allowed.'], $this->errorsOf(fn () => $this->rules()->validateAddress(['city' => 'Manila', 'gate' => '2'], null))['gate']);
    }

    public function test_an_apps_fields_reach_the_row_in_the_same_write(): void
    {
        $filled = new \ArrayObject;
        $this->app->bind(CustomerAppFields::class, fn () => new class($filled) extends NoAppFields
        {
            public function __construct(private \ArrayObject $filled) {}

            public function customerRules(?Model $customer): array
            {
                return ['newsletter' => ['sometimes', 'boolean']];
            }

            public function fillCustomer(Model $customer, array $values, bool $creating): void
            {
                $this->filled[] = [$values, $creating, $customer->exists];
            }
        });

        $customer = app(CustomerWriter::class)->create(['first_name' => 'Maria', 'last_name' => 'Santos', 'newsletter' => true]);
        app(CustomerWriter::class)->update($customer, ['last_name' => 'Reyes']);

        $this->assertSame([[['newsletter' => true], true, false], [[], false, true]], $filled->getArrayCopy());
        $this->assertSame('Reyes', DB::table('customers')->where('id', $customer->id)->value('last_name'));
    }
}
