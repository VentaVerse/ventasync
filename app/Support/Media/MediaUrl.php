<?php

namespace App\Support\Media;

/**
 * The one place a public file URL is built. Each segment is encoded on its own and
 * the path is never decoded first, so an encoded dot stays literal in the address.
 */
final class MediaUrl
{
    public static function for(?string $path): ?string
    {
        $path = MediaPath::readable($path);

        if ($path === null) {
            return null;
        }

        $base = config('media.url');

        if (! is_string($base) || $base === '') {
            $base = config('filesystems.disks.'.config('media.disk', 'public').'.url');
        }

        return rtrim(is_string($base) ? $base : '', '/').'/'.implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
