<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;

class AdminShell
{
    private const ICONS = [
        'monitor' => 'dashboard',
        'receipt' => 'receipt',
        'globe' => 'truck',
        'plug' => 'plug',
        'package' => 'box',
        'truck' => 'cart',
        'archive' => 'layers',
        'coins' => 'chart',
        'wallet' => 'wallet',
        'sparkles' => 'activity',
        'shield' => 'settings',
    ];

    public static function props(?Authenticatable $user): array
    {
        return [
            'nav' => $user === null ? [] : self::nav(Navigation::groups()),
            'home' => Route::has('dashboard') ? route('dashboard') : url('/'),
            'brand' => 'VentaSync',
            'user' => $user,
            'accountUrl' => null,
            'passwordUrl' => null,
            'logoutUrl' => Route::has('logout') ? route('logout') : null,
            'theme' => 'light',
            'themeKey' => 'ventasync-theme',
        ];
    }

    private static function nav(array $entries, string $prefix = 'nav'): array
    {
        $out = [];

        foreach (array_values($entries) as $i => $entry) {
            $key = $prefix.'.'.$i;
            $children = self::nav($entry['items'] ?? $entry['children'] ?? [], $key);
            $url = isset($entry['route']) ? Navigation::urlFor($entry) : null;

            if ($url === null && $children === []) {
                continue;
            }

            $out[] = [
                'key' => $key,
                'label' => (string) ($entry['label'] ?? ''),
                'url' => $url,
                'icon' => self::ICONS[$entry['icon'] ?? ''] ?? null,
                'route' => $entry['route'] ?? null,
                'params' => $entry['params'] ?? [],
                'children' => $children,
            ];
        }

        return $out;
    }
}
