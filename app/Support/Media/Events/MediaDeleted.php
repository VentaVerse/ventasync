<?php

namespace App\Support\Media\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Pictures and empty folders were removed from the library. Only paths actually deleted are listed. */
class MediaDeleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<string> $paths */
    public function __construct(
        public readonly array $paths,
        public readonly ?int $userId,
        public readonly ?string $userName,
    ) {}
}
