<?php

namespace App\Support\Media\Contracts;

/** A place that stores library paths, so the library can count its use and follow a move. */
interface MediaReferenceSource
{
    /** What the place is called in the "in use" message, in the plural: "products". */
    public function label(): string;

    /** False for a place that only mirrors a path (a cache, a channel copy), so it never blocks a delete. */
    public function countsAsUse(): bool;

    /**
     * @param  array<int, string>  $paths
     * @return array<string, array<int, string>> path => keys of the things that hold it
     */
    public function owners(array $paths): array;

    /**
     * Rewrite every stored value that equals a key, or sits inside a key as a folder.
     * The caller owns the transaction.
     *
     * @param  array<string, string>  $moves  from => to
     * @return int rows changed
     */
    public function repointMany(array $moves): int;
}
