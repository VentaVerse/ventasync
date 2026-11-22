<?php

namespace Extensions\Magento\Services\Magento;

final class MagentoVariationNames
{
    public static function plan(array $storeAttributes, array $storeVariations, array $attributes, array $variations, string $storeName): array
    {
        $store = [];
        foreach ($storeAttributes as $a) {
            $key = is_array($a) ? self::key($a) : null;
            if ($key === null || isset($store[$key])) {
                continue;
            }
            $store[$key] = [
                'id' => (int) ($a['id'] ?? 0),
                'name' => (string) ($a['name'] ?? ''),
                'options' => array_values(array_map('strval', (array) ($a['options'] ?? []))),
                'variation' => (bool) ($a['variation'] ?? false),
                'visible' => (bool) ($a['visible'] ?? true),
            ];
        }

        $held = [];
        $used = [];
        foreach ($storeVariations as $v) {
            if (! is_array($v) || ! isset($v['id'])) {
                continue;
            }
            $attrs = [];
            foreach ((array) ($v['attributes'] ?? []) as $a) {
                $key = is_array($a) ? self::key($a) : null;
                if ($key !== null && isset($store[$key])) {
                    $attrs[$key] = (string) ($a['option'] ?? '');
                    $used[$key] = true;
                }
            }
            $held[] = ['id' => (int) $v['id'], 'sku' => trim((string) ($v['sku'] ?? '')), 'attributes' => $attrs];
        }

        $ours = array_values($attributes);
        $index = [];
        foreach ($ours as $i => $a) {
            $index[(string) $a['name']] = $i;
        }

        $bySku = [];
        foreach ($held as $h) {
            if ($h['sku'] !== '') {
                $bySku[strtolower($h['sku'])] ??= $h;
            }
        }

        $pair = [];
        $taken = [];
        foreach ($ours as $i => $a) {
            $hits = array_keys(array_filter($store, fn ($s) => self::slug($s['name']) === self::slug((string) $a['name'])));
            if (count($hits) > 1 || (count($hits) === 1 && isset($taken[$hits[0]]))) {
                return self::skip(self::typesText($storeName, array_map(fn ($k) => $store[$k]['name'], $hits), [(string) $a['name']]), $variations, $bySku);
            }
            if ($hits !== []) {
                $pair[$i] = $hits[0];
                $taken[$hits[0]] = $i;
            }
        }

        $evidence = [];
        $matched = [];
        foreach ($variations as $v) {
            $h = $bySku[strtolower(trim((string) ($v['sku'] ?? '')))] ?? null;
            if ($h === null) {
                continue;
            }
            $matched[$h['id']] = true;
            foreach ((array) ($v['attributes'] ?? []) as $a) {
                $i = $index[(string) ($a['name'] ?? '')] ?? null;
                if ($i === null) {
                    continue;
                }
                foreach ($h['attributes'] as $key => $option) {
                    $evidence[$i][$key][] = [$option, (string) ($a['option'] ?? '')];
                }
            }
        }

        $openOurs = array_values(array_filter(array_keys($ours), fn ($i) => ! isset($pair[$i])));
        $openStore = array_values(array_filter(array_keys($used), fn ($k) => ! isset($taken[$k])));
        while ($openOurs !== [] && $openStore !== []) {
            $fits = [];
            foreach ($openOurs as $i) {
                foreach ($openStore as $key) {
                    if (self::oneToOne($evidence[$i][$key] ?? [])) {
                        $fits[$i][] = $key;
                    }
                }
            }
            $found = null;
            foreach ($fits as $i => $keys) {
                $rivals = array_filter($fits, fn ($ks) => in_array($keys[0], $ks, true));
                if (count($keys) === 1 && count($rivals) === 1) {
                    $found = [$i, $keys[0]];
                    break;
                }
            }
            if ($found === null) {
                break;
            }
            [$i, $key] = $found;
            $pair[$i] = $key;
            $taken[$key] = $i;
            $openOurs = array_values(array_diff($openOurs, [$i]));
            $openStore = array_values(array_diff($openStore, [$key]));
        }
        if ($openOurs !== [] && $openStore !== []) {
            return self::skip(self::typesText(
                $storeName,
                array_map(fn ($k) => $store[$k]['name'], $openStore),
                array_map(fn ($i) => (string) $ours[$i]['name'], $openOurs)
            ), $variations, $bySku);
        }

        $renamed = [];
        foreach ($pair as $i => $key) {
            if ($store[$key]['id'] > 0) {
                continue;
            }
            $changed = $store[$key]['name'] !== (string) $ours[$i]['name'];
            $map = [];
            foreach ($evidence[$i][$key] ?? [] as [$from, $to]) {
                $changed = $changed || $from !== $to;
                $map[$from] = array_key_exists($from, $map) && $map[$from] !== $to ? false : $to;
            }
            if ($changed) {
                $renamed[$i] = $map;
            }
        }

        $keyToIndex = array_flip($pair);
        $extra = [];
        $others = [];
        foreach ($held as $h) {
            if (isset($matched[$h['id']])) {
                continue;
            }
            $touched = array_filter(array_keys($h['attributes']), fn ($k) => isset($keyToIndex[$k], $renamed[$keyToIndex[$k]]));
            if ($touched === []) {
                continue;
            }
            $attrs = [];
            foreach ($h['attributes'] as $key => $option) {
                if (! isset($keyToIndex[$key])) {
                    continue;
                }
                $i = $keyToIndex[$key];
                if ($store[$key]['id'] > 0) {
                    $attrs[] = ['id' => $store[$key]['id'], 'name' => $store[$key]['name'], 'option' => $option];

                    continue;
                }
                $to = $option;
                $mapped = isset($renamed[$i]) && array_key_exists($option, $renamed[$i]) ? $renamed[$i][$option] : null;
                if ($mapped === false) {
                    return self::skip('the values of ' . $store[$key]['name'] . ' on ' . $storeName . ' cannot be matched to the catalog\'s without guessing', $variations, $bySku);
                }
                if ($mapped !== null) {
                    $to = $mapped;
                } else {
                    foreach ($ours[$i]['options'] as $o) {
                        if (mb_strtolower((string) $o) === mb_strtolower($option)) {
                            $to = (string) $o;
                            break;
                        }
                    }
                }
                if (! in_array($to, $ours[$i]['options'], true)) {
                    $extra[$i][$to] = true;
                }
                $attrs[] = ['name' => (string) $ours[$i]['name'], 'option' => $to];
            }
            $others[] = ['id' => $h['id'], 'attributes' => $attrs];
        }

        $out = [];
        $sent = [];
        foreach ($ours as $i => $a) {
            $key = $pair[$i] ?? null;
            if ($key !== null && $store[$key]['id'] > 0) {
                $out[] = ['id' => $store[$key]['id'], 'name' => $store[$key]['name']] + $a;
                $sent[] = self::slug($store[$key]['name']);

                continue;
            }
            foreach (array_keys($extra[$i] ?? []) as $o) {
                $a['options'][] = (string) $o;
            }
            $out[] = $a;
            $sent[] = self::slug((string) $a['name']);
        }
        foreach ($store as $key => $s) {
            if (isset($keyToIndex[$key]) || $s['variation'] || in_array(self::slug($s['name']), $sent, true)) {
                continue;
            }
            $out[] = ($s['id'] > 0 ? ['id' => $s['id']] : []) + ['name' => $s['name'], 'visible' => $s['visible'], 'variation' => false, 'options' => $s['options']];
        }

        $sendVariations = [];
        foreach ($variations as $v) {
            $v['attributes'] = array_map(function ($a) use ($index, $pair, $store) {
                $key = $pair[$index[(string) ($a['name'] ?? '')] ?? -1] ?? null;
                if ($key !== null && $store[$key]['id'] > 0) {
                    return ['id' => $store[$key]['id'], 'name' => $store[$key]['name'], 'option' => (string) ($a['option'] ?? '')];
                }

                return $a;
            }, (array) ($v['attributes'] ?? []));
            $sendVariations[] = $v;
        }

        return ['refusal' => null, 'skipped' => null, 'attributes' => $out, 'variations' => $sendVariations, 'others' => $others];
    }

    private static function key(array $attribute): ?string
    {
        $id = (int) ($attribute['id'] ?? 0);
        if ($id > 0) {
            return 'g' . $id;
        }
        $slug = self::slug((string) ($attribute['name'] ?? ''));

        return $slug === '' ? null : 'l' . $slug;
    }

    private static function slug(string $name): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower(trim($name))), '-');
    }

    private static function oneToOne(array $pairs): bool
    {
        if ($pairs === []) {
            return false;
        }
        $forward = [];
        $back = [];
        foreach ($pairs as [$from, $to]) {
            if ((isset($forward[$from]) && $forward[$from] !== $to) || (isset($back[$to]) && $back[$to] !== $from)) {
                return false;
            }
            $forward[$from] = $to;
            $back[$to] = $from;
        }

        return true;
    }

    private static function typesText(string $storeName, array $storeNames, array $catalogNames): string
    {
        return 'the variation types on ' . $storeName . ' (' . implode(', ', $storeNames) . ') cannot be matched to the catalog\'s (' . implode(', ', $catalogNames) . ') without guessing';
    }

    private static function skip(string $reason, array $variations, array $bySku): array
    {
        $keep = [];
        foreach ($variations as $v) {
            if (! isset($bySku[strtolower(trim((string) ($v['sku'] ?? '')))])) {
                return ['refusal' => ucfirst($reason) . ', so the new variations cannot be placed and nothing was sent.', 'skipped' => null, 'attributes' => null, 'variations' => [], 'others' => []];
            }
            unset($v['attributes']);
            $keep[] = $v;
        }

        return ['refusal' => null, 'skipped' => $reason, 'attributes' => null, 'variations' => $keep, 'others' => []];
    }
}
