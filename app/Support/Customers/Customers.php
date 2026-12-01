<?php

namespace App\Support\Customers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * The model map of the customers module. The shared code never names an app's model class:
 * it asks for a kind (customer, customer_address, customer_group or order) and gets the class
 * the app set in config/customers.php under models.*.
 */
final class Customers
{
    public const KINDS = ['customer', 'customer_address', 'customer_group', 'order'];

    /** @return class-string<Model> */
    public static function model(string $kind): string
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Unknown customers model kind [{$kind}].");
        }

        $class = config("customers.models.{$kind}");

        if (! is_string($class) || ! is_subclass_of($class, Model::class)) {
            throw new InvalidArgumentException("customers.models.{$kind} must name an Eloquent model class.");
        }

        return $class;
    }

    /** A fresh instance of the mapped class. */
    public static function make(string $kind): Model
    {
        $class = self::model($kind);

        return new $class;
    }

    /** The table the mapped class reads. */
    public static function table(string $kind): string
    {
        return self::make($kind)->getTable();
    }

    /** The full route name of a customers page, such as customers.index, with the app's prefix. */
    public static function routeName(string $name): string
    {
        return (string) config('customers.routes.name', '').$name;
    }

    /** Whether that page is mounted. */
    public static function hasRoute(string $name): bool
    {
        return Route::has(self::routeName($name));
    }

    /** The address of a customers page, by its name without the app's prefix. */
    public static function url(string $name, mixed $parameters = []): string
    {
        return app('url')->route(self::routeName($name), $parameters);
    }
}
