<?php

namespace App\Support\Customers\Models;

use App\Support\Customers\Customers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's shared columns. An app extends this class for its own columns and relations
 * and names the subclass in config/customers.php; the shared code reaches every related
 * model through that map.
 */
class Customer extends Model
{
    protected $table = 'customers';

    protected $fillable = ['customer_group_id', 'first_name', 'last_name', 'email', 'telephone', 'enabled'];

    protected function casts(): array
    {
        return [
            'customer_group_id' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    /** Every address of the customer, in no set order; the writer orders by id where it matters. */
    public function addresses(): HasMany
    {
        return $this->hasMany(Customers::model('customer_address'), 'customer_id');
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(Customers::model('customer_group'), 'customer_group_id');
    }

    /** The orders linked to this customer, by the mapped order class. */
    public function orders(): HasMany
    {
        return $this->hasMany(Customers::model('order'), 'customer_id');
    }
}
