<?php

namespace App\Support;

/**
 * Hides secrets before a channel's answer is shown on a page, flashed into the session or
 * written to an API log: every value under a key that names a token, secret, password or
 * signature becomes "[hidden]", at any depth.
 */
final class SecretMask
{
    public const HIDDEN = '[hidden]';

    private const KEY = '/token|secret|password|^sign$|^signature$/i';

    public static function redact(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = is_string($key) && preg_match(self::KEY, $key) === 1 && $item !== null && $item !== ''
                ? self::HIDDEN
                : self::redact($item);
        }

        return $out;
    }

    public static function code(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        return mb_substr($code, 0, 4).'…';
    }
}
