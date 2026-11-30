<?php

namespace Tests\Feature\Media\Fixtures;

use App\Support\Media\Contracts\MediaReferenceSource;
use RuntimeException;

/** A counting source whose repoint always fails, to prove a caller's transaction rolls back. */
class ThrowingSource implements MediaReferenceSource
{
    public function label(): string
    {
        return 'throwing';
    }

    public function countsAsUse(): bool
    {
        return true;
    }

    public function owners(array $paths): array
    {
        return [];
    }

    public function repointMany(array $moves): int
    {
        throw new RuntimeException('repoint failed');
    }
}
