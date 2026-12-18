<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;

class AdminShell
{
    public const THEME_KEY = 'ventasync-theme';

    private const ICONS = [
        'monitor' => 'dashboard',
        'receipt' => 'receipt',
        'globe' => 'truck',
        'plug' => 'plug',
        'package' => 'box',
        'truck' => 'cart',
        'archive' => 'layers',
        'warehouse' => 'layers',
        'coins' => 'chart',
        'pie-chart' => 'chart',
        'wallet' => 'wallet',
        'users' => 'users',
        'shopping-bag' => 'bag',
        'activity' => 'activity',
        'sparkles' => 'activity',
        'shield' => 'settings',
    ];

    private const BADGE_LABELS = [
        'channels.fulfillment' => 'to pack',
    ];

    public static function props(?Authenticatable $user): array
    {
        return [
            'nav' => $user === null ? [] : self::nav(Navigation::groups(), self::badges($user)),
            'home' => Route::has('dashboard') ? route('dashboard') : url('/'),
            'brand' => 'VentaSync',
            'logo' => self::logo(),
            'user' => $user,
            'accountUrl' => null,
            'passwordUrl' => $user !== null && Route::has('password.update') && method_exists($user, 'hasPermission') && $user->hasPermission('manage_account/password') ? route('password.update') : null,
            'logoutUrl' => Route::has('logout') ? route('logout') : null,
            'theme' => 'light',
            'themeKey' => self::THEME_KEY,
            'styles' => [],
            'search' => $user === null ? null : ['label' => 'Search products, orders, SKUs', 'hint' => str_contains((string) request()->userAgent(), 'Mac') ? '⌘K' : 'Ctrl K'],
        ];
    }

    public static function logo(): ?array
    {
        try {
            $uploaded = \App\Models\Setting::singleton()->logo_path ?? null;
        } catch (\Throwable) {
            $uploaded = null;
        }

        return filled($uploaded) || \App\Services\Media\LogoImage::hasShipped()
            ? \App\Services\Media\LogoImage::show($uploaded, \App\Services\Media\LogoImage::NAV)
            : null;
    }

    public static function appStyles(): array
    {
        return ['resources/css/app.css', 'resources/js/app.js'];
    }

    public static function badges(Authenticatable $user): array
    {
        return ['channels.fulfillment' => FulfillmentBadge::pending($user)];
    }

    private static function nav(array $entries, array $badges, string $prefix = 'nav'): array
    {
        $match = Navigation::matchPath(Navigation::currentPath());
        $current = request()->route()?->getName();

        return self::entries($entries, $badges, $prefix, $match['item'] ?? null, $current);
    }

    private static function entries(array $entries, array $badges, string $prefix, ?array $match, ?string $current): array
    {
        $out = [];

        foreach (array_values($entries) as $i => $entry) {
            $key = $prefix.'.'.$i;
            $children = self::entries($entry['items'] ?? $entry['children'] ?? [], $badges, $key, $match, $current);
            $url = isset($entry['route']) ? Navigation::urlFor($entry) : null;

            if ($url === null && $children === []) {
                continue;
            }

            $active = $url !== null && $match !== null && Navigation::pathFor($entry) === Navigation::pathFor($match);
            $badge = $badges[$entry['route'] ?? ''] ?? 0;

            $out[] = [
                'key' => $key,
                'label' => (string) ($entry['label'] ?? ''),
                'url' => $url,
                'icon' => self::ICONS[$entry['icon'] ?? ''] ?? null,
                'active' => $active,
                'route' => $active ? $current : null,
                'params' => [],
                'badge' => $badge > 0 ? $badge : null,
                'badgeLabel' => self::BADGE_LABELS[$entry['route'] ?? ''] ?? null,
                'children' => $children,
            ];
        }

        return $out;
    }
}
