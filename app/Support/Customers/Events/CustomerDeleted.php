<?php

namespace App\Support\Customers\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A customer was deleted, fired after commit; its orders stay and no longer name it. */
class CustomerDeleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $id,
    ) {}
}
