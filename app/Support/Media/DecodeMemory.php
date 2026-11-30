<?php

namespace App\Support\Media;

/**
 * Room in PHP's memory for decoding a picture. GD holds four bytes a pixel, twice over while
 * a picture is turned or copied, and running out ends the request with a fatal error no catch
 * can handle. So the room is made before decoding, raising memory_limit when it may be raised,
 * and a caller that gets no room leaves the picture alone.
 */
final class DecodeMemory
{
    /** What is kept free besides the pictures themselves. */
    private const MARGIN = 32 * 1024 * 1024;

    /**
     * Whether a picture of this size, plus $extra bytes for what is drawn from it, fits now or
     * after raising the limit. config('media.limits.max_decode_memory') caps how far it is raised.
     */
    public static function reserve(int $width, int $height, int $extra = 0): bool
    {
        $need = memory_get_usage() + $width * $height * 8 + $extra + self::MARGIN;
        $ceiling = config('media.limits.max_decode_memory');
        if (is_numeric($ceiling) && (int) $ceiling > 0 && $need > (int) $ceiling) {
            return false;
        }

        $limit = self::bytes((string) ini_get('memory_limit'));
        if ($limit < 0 || $need <= $limit) {
            return true;
        }

        return @ini_set('memory_limit', (string) $need) !== false && self::bytes((string) ini_get('memory_limit')) >= $need;
    }

    /** A php.ini size ("256M", "1G" or bytes) in bytes; -1 for no limit. */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
