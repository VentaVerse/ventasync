<?php

namespace App\Support\Customers\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * One customer group row was created, updated or deleted. Fires once per changed row, after
 * commit. `$change` is created, updated or deleted; `$before` and `$after` hold name,
 * description and is_default, and are empty on the side that has no row. `$by` is the user who
 * made the change, or null for code that has no user.
 */
class CustomerGroupsChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function __construct(
        public readonly int $groupId,
        public readonly string $change,
        public readonly array $before,
        public readonly array $after,
        public readonly ?Authenticatable $by = null,
    ) {}
}
