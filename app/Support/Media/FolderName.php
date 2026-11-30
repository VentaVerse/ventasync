<?php

namespace App\Support\Media;

class FolderName
{
    /** Callers store the normalized name. */
    public static function normalize(string $name): string
    {
        return trim($name);
    }

    /** The error for a folder name, or null when it is fine. Checks the trimmed name. */
    public static function check(string $name): ?string
    {
        $name = static::normalize($name);
        $length = mb_check_encoding($name, 'UTF-8') ? mb_strlen($name) : 0;

        if ($length < 1 || $length > MediaRules::FOLDER_NAME_MAX) {
            return 'A folder name must be 1 to '.MediaRules::FOLDER_NAME_MAX.' characters.';
        }
        // A leading dot or dash would hide the folder or read as an option, and the
        // character set keeps slashes, colons and escapes out of a path segment.
        if (preg_match('/^[\pL\pN][\pL\pN ._,()&\'-]*$/u', $name) !== 1 || str_ends_with($name, '.')) {
            return 'A folder name starts with a letter or number, uses only letters, numbers, spaces and . _ , ( ) & \' -, and does not end with a dot.';
        }

        return null;
    }
}
