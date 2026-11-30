<?php

namespace App\Support\Media\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Pictures or folders were renamed or moved. A recovered move fires with the reversed map and no user. */
class MediaMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param array<string, string> $moves from => to */
    public function __construct(
        public readonly array $moves,
        public readonly ?int $userId,
        public readonly ?string $userName,
    ) {}
}
