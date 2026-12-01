<?php

namespace App\Support;

use App\Models\User;

class Landing
{
    public static function url(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if ($user->hasPermission('view_dashboard')) {
            return route('dashboard');
        }

        $previous = auth()->user();

        if ($previous?->getAuthIdentifier() !== $user->getAuthIdentifier()) {
            auth()->setUser($user);
        }

        try {
            foreach (Navigation::groups() as $entry) {
                $url = self::first($entry);

                if ($url !== null) {
                    return $url;
                }
            }
        } finally {
            if ($previous && $previous->getAuthIdentifier() !== $user->getAuthIdentifier()) {
                auth()->setUser($previous);
            }
        }

        return null;
    }

    public static function urlOrNone(?User $user): string
    {
        return self::url($user) ?? route('landing.none');
    }

    private static function first(array $entry): ?string
    {
        if (isset($entry['route'])) {
            return Navigation::urlFor($entry);
        }

        foreach ($entry['items'] ?? [] as $item) {
            if (isset($item['route'])) {
                if ($url = Navigation::urlFor($item)) {
                    return $url;
                }
                continue;
            }

            foreach ($item['children'] ?? [] as $child) {
                if ($url = Navigation::urlFor($child)) {
                    return $url;
                }
            }
        }

        return null;
    }
}
