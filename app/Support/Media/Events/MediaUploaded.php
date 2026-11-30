<?php

namespace App\Support\Media\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * New pictures were stored in the library. $source is 'upload' for files sent from a
 * form or given as bytes, and 'import' for pictures fetched from an address.
 */
class MediaUploaded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<string> $paths */
    public function __construct(
        public readonly array $paths,
        public readonly ?int $userId,
        public readonly ?string $userName,
        public readonly string $source,
    ) {}
}
