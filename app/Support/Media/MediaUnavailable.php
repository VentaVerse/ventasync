<?php

namespace App\Support\Media;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * The media table is not there yet, between a deploy and its migration. Writes stop
 * before the disk is touched, so no file is left without its row.
 */
class MediaUnavailable extends RuntimeException
{
    public const MESSAGE = 'The media library is being updated.';

    public function __construct()
    {
        parent::__construct(static::MESSAGE);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => static::MESSAGE], 503);
    }
}
