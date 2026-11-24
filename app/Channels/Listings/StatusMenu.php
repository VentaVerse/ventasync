<?php

namespace App\Channels\Listings;

use App\Channels\Listings\Bulk\BulkField;

final class StatusMenu
{
    public const TREE = ['all' => 'All', 'uploaded' => 'Live on %s', 'not_uploaded' => 'Not live on %s'];

    public const VALUES = ['all', 'not_uploaded', 'uploaded'];

    public const DEFAULT = 'uploaded';

    public const EVERYTHING = 'All products';

    public const FLAG_LABELS = [
        'not_ready' => 'Not ready',
        'recent' => 'Added in last 7 days',
        'catalog_change' => 'Master Catalog change',
        'failed' => 'Send failed',
        'not_on_store' => 'Not on %s yet',
    ];

    private const FLAG_TONES = ['not_ready' => 'attn', 'catalog_change' => 'attn', 'failed' => 'bad'];

    private const DROPPED = ['page', 'group', 'gap', 'change', 'failed', 'sync_status', 'not_ready', 'recent', 'catalog_change', 'not_on_store', 'markup', 'catalog_category', 'brand'];

    public const RETIRED = [
        'ready' => 'not_uploaded',
        'not_ready' => 'not_uploaded',
        'listed_ready' => 'uploaded',
        'listed_not_ready' => 'uploaded',
    ];

    public static function stand(?string $candidate): string
    {
        $value = is_string($candidate) ? trim($candidate) : '';
        $value = self::RETIRED[$value] ?? $value;

        return in_array($value, self::VALUES, true) ? $value : self::DEFAULT;
    }

    public static function markupLabel(string $key): string
    {
        if ($key === 'none') {
            return BulkField::markup()->show(null);
        }
        [$percent, $fixed] = array_map('floatval', explode(':', $key, 2));

        return BulkField::markup()->show([$percent, $fixed]);
    }

    public static function markupOf(?object $listing): ?string
    {
        if ($listing === null) {
            return null;
        }
        $percent = $listing->markup_percent ?? null;
        $fixed = $listing->markup_fixed ?? null;

        return ProductsFilters::pair($percent === null ? null : (float) $percent, $fixed === null ? null : (float) $fixed);
    }

    public static function build(array $spec): array
    {
        $filters = $spec['filters'];
        $counts = $spec['counts'] ?? [];
        $store = trim((string) ($spec['store'] ?? '')) ?: 'the store';
        $offers = (array) ($spec['offers'] ?? ProductsFilters::FLAGS);

        $base = array_diff_key((array) ($spec['query'] ?? []), array_flip(self::DROPPED));
        $current = $filters->params();
        $to = function (array $set) use ($base, $current, $spec) {
            $params = $base + $current;
            foreach ($set as $key => $value) {
                if ($value === null) {
                    unset($params[$key]);
                } else {
                    $params[$key] = $value;
                }
            }

            return ($spec['url'])($params);
        };

        $clearRail = array_fill_keys(array_merge(ProductsFilters::FLAGS, ProductsFilters::PICKS), null);
        $everything = [
            'key' => 'all',
            'label' => self::EVERYTHING,
            'count' => (int) ($counts['store'] ?? 0),
            'active' => ! $filters->railActive(),
            'url' => $to($clearRail + ['sync_status' => null]),
        ];

        $standing = [];
        foreach (self::TREE as $key => $label) {
            $standing[] = [
                'key' => $key,
                'label' => $key === 'all' ? $label : sprintf($label, $store),
                'count' => (int) ($counts[$key] ?? 0),
                'on' => $filters->stand === $key,
                'url' => $to(['sync_status' => $key === self::DEFAULT ? null : $key]),
            ];
        }

        $flags = [];
        foreach (ProductsFilters::FLAGS as $key) {
            if (! in_array($key, $offers, true)) {
                continue;
            }
            $on = $filters->has($key);
            $set = [$key => $on ? null : 1];
            if ($key === 'not_on_store' && ! $on && $filters->stand !== 'all') {
                $set['sync_status'] = 'all';
            }
            $flags[] = [
                'key' => $key,
                'label' => $key === 'not_on_store' ? sprintf(self::FLAG_LABELS[$key], $store) : self::FLAG_LABELS[$key],
                'count' => (int) ($counts['flags'][$key] ?? 0),
                'tone' => self::FLAG_TONES[$key] ?? null,
                'on' => $on,
                'url' => $to($set),
            ];
        }

        $markups = (array) ($counts['markup'] ?? []);
        $none = $markups['none'] ?? null;
        unset($markups['none']);
        $markupEntries = [];
        foreach ($markups as $key => $n) {
            $markupEntries[] = ['key' => (string) $key, 'label' => self::markupLabel((string) $key), 'count' => (int) $n];
        }
        usort($markupEntries, fn ($a, $b) => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);
        if ($none !== null) {
            $markupEntries[] = ['key' => 'none', 'label' => self::markupLabel('none'), 'count' => (int) $none];
        }

        $pick = function (array $entries, string $param, mixed $chosen) use ($to) {
            $out = [];
            foreach ($entries as $entry) {
                $on = (string) $chosen === (string) $entry['key'];
                $out[] = $entry + ['on' => $on, 'url' => $to([$param => $on ? null : $entry['key']])];
            }

            return $out;
        };
        $named = function (array $rows) {
            $entries = array_map(fn ($r) => ['key' => (string) $r['id'], 'label' => (string) $r['name'], 'count' => (int) $r['count']], $rows);
            usort($entries, fn ($a, $b) => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

            return $entries;
        };

        $picks = [
            ['key' => 'markup', 'label' => 'Markup', 'items' => $pick($markupEntries, 'markup', $filters->markup)],
            ['key' => 'catalog_category', 'label' => 'Master Catalog category', 'items' => $pick($named((array) ($counts['categories'] ?? [])), 'catalog_category', $filters->category)],
            ['key' => 'brand', 'label' => 'Brand', 'items' => $pick($named((array) ($counts['brands'] ?? [])), 'brand', $filters->brand)],
        ];

        $parts = [];
        if ($filters->stand !== 'all' && isset(self::TREE[$filters->stand])) {
            $parts[] = sprintf(self::TREE[$filters->stand], $store);
        }
        foreach ($flags as $flag) {
            if ($flag['on']) {
                $parts[] = $flag['label'];
            }
        }
        foreach ($picks as $group) {
            foreach ($group['items'] as $item) {
                if ($item['on']) {
                    $parts[] = $item['label'];
                }
            }
        }

        return [
            'everything' => $everything,
            'stand' => $standing,
            'flags' => $flags,
            'picks' => array_values(array_filter($picks, fn ($g) => $g['items'] !== [])),
            'hidden' => $current,
            'label' => $parts === [] ? null : implode(' · ', $parts),
        ];
    }
}
