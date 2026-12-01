<?php

use App\Support\Customers\Http\CustomerAddressController;
use App\Support\Customers\Http\CustomerController;
use App\Support\Customers\Http\CustomerGroupController;
use App\Support\Customers\Http\CustomerGroupPagesController;
use App\Support\Customers\Http\CustomerPagesController;
use Illuminate\Support\Facades\Route;

// The customer and customer group pages, under {routes.prefix}/customers with the middleware and
// the route name prefix config/customers.php gives. Every page and door also asks its Gate
// ability itself.
Route::prefix(trim((string) config('customers.routes.prefix'), '/').'/customers')
    ->middleware(config('customers.routes.middleware'))
    ->name((string) config('customers.routes.name'))
    ->group(function (): void {
        Route::prefix('customers')->name('customers.')->whereNumber(['customer', 'address'])->group(function (): void {
            Route::get('/', [CustomerPagesController::class, 'index'])->name('index');
            Route::get('create', [CustomerPagesController::class, 'create'])->name('create');
            Route::post('/', [CustomerController::class, 'store'])->name('store');
            Route::get('{customer}/edit', [CustomerPagesController::class, 'edit'])->name('edit');
            Route::match(['PUT', 'PATCH'], '{customer}', [CustomerController::class, 'update'])->name('update');
            Route::delete('{customer}', [CustomerController::class, 'destroy'])->name('destroy');

            Route::prefix('{customer}/addresses')->name('addresses.')->group(function (): void {
                Route::get('create', [CustomerAddressController::class, 'create'])->name('create');
                Route::post('/', [CustomerAddressController::class, 'store'])->name('store');
                Route::get('{address}/edit', [CustomerAddressController::class, 'edit'])->name('edit');
                Route::match(['PUT', 'PATCH'], '{address}', [CustomerAddressController::class, 'update'])->name('update');
                Route::delete('{address}', [CustomerAddressController::class, 'destroy'])->name('destroy');
                Route::post('{address}/default', [CustomerAddressController::class, 'makeDefault'])->name('default');
            });
        });

        Route::prefix('groups')->name('customer-groups.')->whereNumber('group')->group(function (): void {
            Route::get('/', [CustomerGroupPagesController::class, 'index'])->name('index');
            Route::get('create', [CustomerGroupPagesController::class, 'create'])->name('create');
            Route::post('/', [CustomerGroupController::class, 'store'])->name('store');
            Route::get('{group}/edit', [CustomerGroupPagesController::class, 'edit'])->name('edit');
            Route::match(['PUT', 'PATCH'], '{group}', [CustomerGroupController::class, 'update'])->name('update');
            Route::delete('{group}', [CustomerGroupController::class, 'destroy'])->name('destroy');
            Route::post('{group}/default', [CustomerGroupController::class, 'makeDefault'])->name('default');
        });
    });
