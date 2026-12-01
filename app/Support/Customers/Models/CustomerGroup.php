<?php

namespace App\Support\Customers\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A customer group's shared columns. An app whose groups are split by something of its own (a
 * store, say) overrides siblings(), and the writer then keeps names unique and one default
 * within that set instead of across the whole table.
 */
class CustomerGroup extends Model
{
    protected $table = 'customer_groups';

    protected $fillable = ['name', 'description', 'is_default'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    /**
     * The groups this one shares its name space and its default with, itself included. Global
     * scopes are left off, so a scope an app adds for reading never hides a clash.
     */
    public function siblings(): Builder
    {
        return static::query()->withoutGlobalScopes();
    }
}
