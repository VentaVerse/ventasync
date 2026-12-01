<?php

namespace Tests\Feature\Customers;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The shared customers files are copied byte for byte between apps, so they may name nothing
 * that belongs to one app: no app class, no admin route, no permission lookup, role or
 * permission table, no store column and no app table. They authorize only with the four Gate
 * abilities of the module. The shared views and stylesheet reach pages through the Customers
 * route helper and the app's partials through config('customers.views.*') only.
 */
class CustomersParityTest extends TestCase
{
    /** The abilities the shared code may ask. */
    private const ABILITIES = ['customers.view', 'customers.edit', 'customer-groups.view', 'customer-groups.edit'];

    /** Names of app code or app data no shared file may contain, matched without case. */
    private const FORBIDDEN = [
        'hasPermission', 'hasRole', 'isSuperAdmin', 'super-admin', 'store-manager', 'role_id',
        'App\\Models', 'App\\Http', 'App\\Services', 'App\\Providers',
        "'admin.", '"admin.', 'store_id', 'store_money',
        "'permissions'", "'roles'", "'permission_role'", "'role_permission'",
        "'stores'", "'countries'", "'settings'", "'products'", "'product_discounts'", "'product_specials'",
        "'customer_group_product'", "'coupons'", "'carts'", "'users'",
        'customer_tin', "'tin'",
    ];

    /** @return list<string> the shared source files, relative to the app root */
    public static function sharedFiles(): array
    {
        $files = collect(File::allFiles(app_path('Support/Customers')))
            ->map(fn ($file) => 'app/Support/Customers/'.str_replace('\\', '/', $file->getRelativePathname()))
            ->push('app/Support/NameSearch.php')
            ->sort()
            ->values()
            ->all();

        return $files;
    }

    /** Names that belong to one app's own pages and partials, matched without case. */
    private const APP_PAGE_NAMES = [
        'customers::app', 'admin.customers.app', 'customers/app', 'details-extra', 'record-panels', 'record-actions',
        'store_id', 'store-credit', 'store_money', 'impersonat', 'sign in as', 'newsletter', 'password', 'country_id',
        'x-admin.', 'v-admin', 'admin.page',
    ];

    /** @return list<string> the shared views and stylesheet, relative to the app root */
    public static function sharedPageFiles(): array
    {
        return collect(['customers', 'customer-groups'])
            ->flatMap(fn (string $dir) => collect(File::allFiles(resource_path('views/admin/customers/'.$dir)))
                ->map(fn ($file) => "resources/views/admin/customers/{$dir}/".str_replace('\\', '/', $file->getRelativePathname())))
            ->push('resources/css/pages/customers.css')
            ->sort()
            ->values()
            ->all();
    }

    public function test_the_shared_set_is_present(): void
    {
        $files = self::sharedFiles();

        foreach ([
            'app/Support/Customers/Customers.php',
            'app/Support/Customers/CustomersServiceProvider.php',
            'app/Support/Customers/CustomerRules.php',
            'app/Support/Customers/CustomerWriter.php',
            'app/Support/Customers/CustomerGroups.php',
            'app/Support/Customers/CustomerGroupUsage.php',
            'app/Support/Customers/Usage/ColumnUsage.php',
            'app/Support/Customers/Usage/JsonUsage.php',
            'app/Support/Customers/Contracts/GroupUsageSource.php',
            'app/Support/Customers/Contracts/CustomerAppFields.php',
            'app/Support/Customers/Contracts/CustomerOrders.php',
            'app/Support/Customers/NoAppFields.php',
            'app/Support/Customers/NoCustomerOrders.php',
            'app/Support/Customers/Events/CustomerSaved.php',
            'app/Support/Customers/Events/CustomerDeleted.php',
            'app/Support/Customers/Events/CustomerGroupsChanged.php',
            'app/Support/Customers/Models/Customer.php',
            'app/Support/Customers/Models/CustomerAddress.php',
            'app/Support/Customers/Models/CustomerGroup.php',
            'app/Support/NameSearch.php',
            'app/Support/Customers/Http/routes.php',
            'app/Support/Customers/Http/CustomerPagesController.php',
            'app/Support/Customers/Http/CustomerController.php',
            'app/Support/Customers/Http/CustomerAddressController.php',
            'app/Support/Customers/Http/CustomerGroupPagesController.php',
            'app/Support/Customers/Http/CustomerGroupController.php',
        ] as $expected) {
            $this->assertContains($expected, $files);
        }

        $pages = self::sharedPageFiles();
        foreach (['index', 'edit', 'form', 'addresses', 'address', 'address-fields', 'orders'] as $view) {
            $this->assertContains("resources/views/admin/customers/customers/{$view}.blade.php", $pages);
        }
        foreach (['index', 'edit'] as $view) {
            $this->assertContains("resources/views/admin/customers/customer-groups/{$view}.blade.php", $pages);
        }
        $this->assertContains('resources/css/pages/customers.css', $pages);
    }

    public function test_the_shared_views_and_stylesheet_name_nothing_of_one_app(): void
    {
        foreach (self::sharedPageFiles() as $path) {
            $source = File::get(base_path($path));

            // Pages are reached through Customers::url(), never an app's route names.
            $this->assertDoesNotMatchRegularExpression('/(?<![>:\w$])route\(/', $source, "{$path} calls route().");
            $this->assertDoesNotMatchRegularExpression('/[\'"]admin\./', $source, "{$path} names an admin route or view.");

            // No app class: only the module's own.
            preg_match_all('/App\\\\[A-Za-z\\\\]+/', $source, $classes);
            foreach ($classes[0] as $class) {
                $this->assertTrue(
                    str_starts_with($class, 'App\\Support\\Customers\\') || $class === 'App\\Support\\Customers',
                    "{$path} names {$class}.",
                );
            }

            foreach (self::APP_PAGE_NAMES as $name) {
                $this->assertFalse(stripos($source, $name) !== false, "{$path} names {$name}.");
            }

            // Who sees what is decided by the controllers' abilities, handed in as $mayEdit.
            $this->assertStringNotContainsString('@can', $source, "{$path} asks the Gate itself.");
            $this->assertStringNotContainsString('Gate::', $source, "{$path} asks the Gate itself.");
        }
    }

    public function test_the_app_partials_are_drawn_only_through_the_config(): void
    {
        foreach (self::sharedPageFiles() as $path) {
            if (! str_ends_with($path, '.blade.php')) {
                continue;
            }
            $source = File::get(base_path($path));

            // Every include names a shared view or a views.* key of config/customers.php.
            preg_match_all('/@include\(([^,)]+)/', $source, $includes);
            foreach ($includes[1] as $target) {
                $target = trim($target);
                $this->assertTrue(
                    str_starts_with($target, "'customers::customers.") || str_starts_with($target, "'customers::customer-groups.")
                        || str_starts_with($target, "config('customers.views.") || str_starts_with($target, '$'),
                    "{$path} includes {$target}.",
                );
            }
        }

        // The app's partials are views of its own, outside the shared folders.
        foreach ((array) config('customers.views') as $key => $view) {
            $this->assertContains($key, ['address_fields', 'details_extra', 'record_panels', 'record_actions']);
        }
    }

    public function test_the_config_keeps_the_shared_shape(): void
    {
        $config = require config_path('customers.php');

        $this->assertSame(['models', 'routes', 'guard', 'layout', 'views', 'per_page'], array_keys($config));
        $this->assertSame(['customer', 'customer_address', 'customer_group', 'order'], array_keys($config['models']));
        $this->assertSame(['enabled', 'prefix', 'middleware', 'name'], array_keys($config['routes']));
        $this->assertSame(['address_fields', 'details_extra', 'record_panels', 'record_actions'], array_keys($config['views']));
        $this->assertSame(['customers', 'groups'], array_keys($config['per_page']));
    }

    public function test_no_shared_file_names_app_code_or_app_data(): void
    {
        foreach (self::sharedFiles() as $path) {
            $source = File::get(base_path($path));

            foreach (self::FORBIDDEN as $name) {
                $this->assertFalse(stripos($source, $name) !== false, "{$path} names {$name}.");
            }

            // Only the shared set's own classes are imported from the app.
            preg_match_all('/^use (App\\\\[^;]+);/m', $source, $imports);
            foreach ($imports[1] as $import) {
                $this->assertTrue(
                    str_starts_with($import, 'App\\Support\\Customers\\') || $import === 'App\\Support\\NameSearch',
                    "{$path} imports {$import}.",
                );
            }

            // The route() helper would tie the file to an app's route names.
            $this->assertDoesNotMatchRegularExpression('/(?<![>:\w$])route\(/', $source, "{$path} calls route().");
        }
    }

    public function test_the_shared_files_ask_only_the_four_abilities(): void
    {
        foreach (self::sharedFiles() as $path) {
            $source = File::get(base_path($path));

            // Any quoted name shaped like an ability (area.action).
            preg_match_all("/['\"]([a-z][a-z_-]*\\.(?:view|edit|create|delete|impersonate|manage|update))['\"]/", $source, $found);
            foreach ($found[1] as $ability) {
                $this->assertContains($ability, self::ABILITIES, "{$path} asks {$ability}.");
            }
        }
    }
}
