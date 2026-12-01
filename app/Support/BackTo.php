<?php

namespace App\Support;

final class BackTo
{
    public static function capture(): string
    {
        return (string) preg_replace('#^https?://[^/]+#', '', url()->previous());
    }

    public static function safe(?string $candidate, string $fallbackUrl): string
    {
        return self::isLocalPath($candidate) ? $candidate : $fallbackUrl;
    }

    public static function follow(?string $candidate, string $fallbackRoute)
    {
        return self::isLocalPath($candidate) ? redirect($candidate) : redirect()->route($fallbackRoute);
    }

    private static function isLocalPath(?string $candidate): bool
    {
        if (! is_string($candidate) || $candidate === '' || $candidate[0] !== '/') {
            return false;
        }

        if (preg_match('/[\x00-\x20\x7f\\\\]/', $candidate)) {
            return false;
        }

        if (str_starts_with($candidate, '//')) {
            return false;
        }

        $parts = parse_url($candidate);

        return $parts !== false && ! isset($parts['scheme']) && ! isset($parts['host']);
    }
}
