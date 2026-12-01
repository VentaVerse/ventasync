<?php

namespace App\Support;

class SettingsNav
{
    public static function groups(): array
    {
        $groups = [];

        foreach (config('settings-nav', []) as $group) {
            $items = array_values(array_filter($group['items'], fn (array $item) => Navigation::allows($item['route'])));

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    public static function find(?string $key): ?array
    {
        foreach (config('settings-nav', []) as $group) {
            foreach ($group['items'] as $item) {
                if ($item['key'] === $key) {
                    return $item + ['group' => $group['label']];
                }
            }
        }

        return null;
    }

    public static function url(array $item): string
    {
        return route($item['route']);
    }

    public static function shellGroups(?string $currentKey): array
    {
        return array_map(fn (array $group) => [
            'label' => $group['label'],
            'items' => array_map(fn (array $item) => [
                'key' => $item['key'],
                'label' => $item['label'],
                'line' => $item['line'],
                'icon' => $item['icon'],
                'keywords' => $item['keywords'] ?? [],
                'url' => static::url($item),
                'current' => $currentKey !== null && $item['key'] === $currentKey,
            ], $group['items']),
        ], static::groups());
    }

    public static function trail(string $path): array
    {
        $best = null;

        foreach (config('settings-nav', []) as $group) {
            foreach ($group['items'] as $item) {
                $itemPath = Navigation::pathFor(['route' => $item['route']]);

                if ($itemPath === null || $itemPath === $path || ! str_starts_with($path, rtrim($itemPath, '/').'/')) {
                    continue;
                }

                if ($best === null || strlen($itemPath) > strlen($best['path'])) {
                    $best = ['path' => $itemPath, 'label' => $item['label'], 'url' => Navigation::urlFor(['route' => $item['route']])];
                }
            }
        }

        return $best === null ? [] : [['label' => $best['label'], 'url' => $best['url']]];
    }
}
