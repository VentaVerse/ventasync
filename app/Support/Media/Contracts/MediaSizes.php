<?php

namespace App\Support\Media\Contracts;

/** The live side and optional byte cap of each copy size, by kind. */
interface MediaSizes
{
    public function side(string $kind): int;

    /** Null for a size without a byte cap. */
    public function maxBytes(string $kind): ?int;
}
