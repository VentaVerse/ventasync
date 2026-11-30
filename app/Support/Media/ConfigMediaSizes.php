<?php

namespace App\Support\Media;

use App\Support\Media\Contracts\MediaSizes;
use InvalidArgumentException;

/** Sizes read from media.sizes on every call, so a config change applies at once. */
class ConfigMediaSizes implements MediaSizes
{
    public function side(string $kind): int
    {
        return (int) $this->size($kind)['side'];
    }

    public function maxBytes(string $kind): ?int
    {
        $max = $this->size($kind)['max_bytes'] ?? null;

        return $max === null ? null : (int) $max;
    }

    /**
     * @return array{side: int, max_bytes?: int|null}
     *
     * @throws InvalidArgumentException
     */
    protected function size(string $kind): array
    {
        // Read the list whole so a kind with a dot in it cannot reach into a nested key.
        $size = ((array) config('media.sizes', []))[$kind] ?? null;

        if (! is_array($size) || ! isset($size['side'])) {
            throw new InvalidArgumentException("Unknown media size [{$kind}].");
        }
        if ((int) $size['side'] < 1) {
            throw new InvalidArgumentException("Media size [{$kind}] needs a side of at least 1.");
        }

        return $size;
    }
}
