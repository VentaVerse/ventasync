<?php

namespace App\Support;

use App\Channels\ChannelRegistry;
use App\Models\User;

class ApiLogLinks
{
    private const SECTIONS = ['logs' => 'API log', 'sync' => 'Sync log'];

    public static function for(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $workspace = app(ChannelWorkspace::class);
        $links = [];

        foreach (app(ChannelRegistry::class)->visibleCards($user) as $card) {
            foreach ($card->stores as $store) {
                $link = self::linkFor($workspace, $store->menu, $user);

                if ($link !== null) {
                    $links[] = $link + ['channel' => $card->name, 'store' => $store->label];
                }
            }
        }

        return $links;
    }

    private static function linkFor(ChannelWorkspace $workspace, array $menu, User $user): ?array
    {
        foreach (self::SECTIONS as $section => $label) {
            foreach ($menu as $item) {
                foreach ($item->children as $child) {
                    if (($child['section'] ?? null) !== $section) {
                        continue;
                    }
                    if (! empty($child['permission']) && ! $user->hasPermission($child['permission'])) {
                        continue;
                    }
                    if (! $workspace->allows($item, $user)) {
                        continue;
                    }

                    $url = route($item->routeName, $item->routeParams);

                    return ['what' => $label, 'url' => $url . (str_contains($url, '?') ? '&' : '?') . 'tab=' . $section];
                }
            }
        }

        return null;
    }
}
