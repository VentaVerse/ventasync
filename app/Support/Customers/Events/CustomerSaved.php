<?php

namespace App\Support\Customers\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer was created or changed, fired after commit. `changes` maps each shared column
 * that changed to [before, after]; `addresses` holds the whole address list before and after
 * when an address changed. An app's own columns are not listed.
 */
class CustomerSaved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param  array<string, array{0: mixed, 1: mixed}>  $changes */
    public function __construct(
        public readonly int $id,
        public readonly bool $created,
        public readonly array $changes,
    ) {}
}
