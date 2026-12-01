<?php

namespace App\Support\Customers\Models;

use App\Support\Customers\Customers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer address's shared columns. country holds the country's name and country_code its
 * two-letter code; an app that keeps a countries table of its own links it in its subclass.
 */
class CustomerAddress extends Model
{
    protected $table = 'customer_addresses';

    protected $fillable = [
        'customer_id', 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'barangay', 'district',
        'city', 'state', 'postcode', 'country', 'country_code', 'telephone', 'is_default',
    ];

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customers::model('customer'), 'customer_id');
    }
}
