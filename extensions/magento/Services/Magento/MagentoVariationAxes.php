<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Str;

class MagentoVariationAxes
{
    private ?int $setId = null;

    private ?array $setCodes = null;

    private ?int $groupId = null;

    private array $found = [];

    public function __construct(private MagentoStore $store, private MagentoClient $client) {}

    public static function for(MagentoStore $store, MagentoClient $client): self
    {
        return new self($store, $client);
    }

    public static function code(string $typeName): ?string
    {
        $code = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($typeName))), '_');
        if ($code === '') {
            return null;
        }
        if (! preg_match('/^[a-z]/', $code)) {
            $code = 'v_' . $code;
        }

        return substr($code, 0, 60);
    }

    public function plan(array $types): array
    {
        $out = ['attribute_ids' => [], 'error' => null];
        $found = $this->findAll($types);
        if (is_string($found)) {
            $out['error'] = $found;

            return $out;
        }
        foreach ($found as $type => $item) {
            $out['attribute_ids'][$type] = $item['attribute'] !== null ? (int) $item['attribute']['attribute_id'] : null;
        }

        return $out;
    }

    private function findAll(array $types): array|string
    {
        $plan = [];
        $seen = [];
        foreach ($types as $type) {
            $type = (string) $type;
            $code = self::code($type);
            if ($code === null) {
                return 'The variation type "' . $type . '" has no letters or digits to build a Magento attribute code from.';
            }
            $found = $this->found[$type] ??= $this->find($code, $type);
            if (isset($found['error'])) {
                unset($this->found[$type]);

                return $found['error'];
            }
            $attribute = $found['attribute'];
            if ($attribute !== null) {
                if (! $this->usable($attribute)) {
                    return 'Magento already has an attribute "' . ($attribute['attribute_code'] ?? $code) . '" that is not a dropdown shared by every store view, so the ' . $type . ' variations cannot use it.';
                }
                $code = (string) $attribute['attribute_code'];
            }
            if (isset($seen[$code])) {
                return 'The variation types "' . $seen[$code] . '" and "' . $type . '" both map to the Magento attribute "' . $code . '".';
            }
            $seen[$code] = $type;
            $plan[$type] = ['code' => $code, 'attribute' => $attribute];
        }

        return $plan;
    }

    public function resolve(array $axes): array
    {
        $out = ['axes' => [], 'created' => [], 'attribute_set_id' => 0, 'error' => null];

        $found = $this->findAll(array_map('strval', array_keys($axes)));
        $this->found = [];
        if (is_string($found)) {
            return $this->refuse($out, $found);
        }
        $plan = [];
        foreach ($axes as $type => $labels) {
            $type = (string) $type;
            $plan[$type] = $found[$type] + ['labels' => $this->labels((array) $labels), 'options' => null];
        }

        $set = $this->attributeSet();
        if ($set['error'] !== null) {
            return $this->refuse($out, $set['error']);
        }
        $out['attribute_set_id'] = (int) $this->setId;

        $needsGroup = false;
        foreach ($plan as $type => $item) {
            if ($item['attribute'] === null || ! in_array($item['code'], $this->setCodes, true)) {
                $needsGroup = true;
            }
            if ($item['attribute'] !== null) {
                $read = $this->options($item['code']);
                if (is_string($read)) {
                    return $this->refuse($out, $read);
                }
                $plan[$type]['options'] = $read;
            }
        }
        if ($needsGroup) {
            $group = $this->group();
            if (is_string($group)) {
                return $this->refuse($out, $group);
            }
        }

        foreach ($plan as $type => $item) {
            if ($item['attribute'] === null) {
                $made = $this->client->post('products/attributes', ['attribute' => $this->newAttribute($item['code'], $type)], MagentoClient::ALL);
                if (! $made['ok'] || ! is_array($made['body']) || (int) ($made['body']['attribute_id'] ?? 0) <= 0) {
                    return $this->refuse($out, MagentoAnswer::text($made));
                }
                $plan[$type]['attribute'] = $made['body'];
                $plan[$type]['code'] = (string) ($made['body']['attribute_code'] ?? $item['code']);
                $plan[$type]['options'] = [];
                $out['created'][] = $type;
            }
            $code = $plan[$type]['code'];

            if (! in_array($code, $this->setCodes, true)) {
                $assigned = $this->client->post('products/attribute-sets/attributes', [
                    'attributeSetId' => $this->setId,
                    'attributeGroupId' => $this->groupId,
                    'attributeCode' => $code,
                    'sortOrder' => 0,
                ], MagentoClient::ALL);
                if (! $assigned['ok']) {
                    return $this->refuse($out, MagentoAnswer::text($assigned));
                }
                $this->setCodes[] = $code;
            }

            $missing = array_values(array_filter($item['labels'], fn ($l) => ! isset($plan[$type]['options'][mb_strtolower($l)])));
            if ($missing === []) {
                continue;
            }
            foreach ($missing as $label) {
                $made = $this->client->post('products/attributes/' . $code . '/options', ['option' => [
                    'label' => $label,
                    'sort_order' => 0,
                    'is_default' => false,
                    'store_labels' => [['store_id' => 0, 'label' => $label]],
                ]], MagentoClient::ALL);
                if (! $made['ok']) {
                    return $this->refuse($out, MagentoAnswer::text($made));
                }
            }
            $read = $this->options($code);
            if (is_string($read)) {
                return $this->refuse($out, $read);
            }
            $plan[$type]['options'] = $read;
            foreach ($missing as $label) {
                if (! isset($read[mb_strtolower($label)])) {
                    return $this->refuse($out, 'Magento did not keep the ' . $type . ' value "' . $label . '".');
                }
            }
        }

        foreach ($plan as $type => $item) {
            $wanted = array_flip(array_map('mb_strtolower', $item['labels']));
            $out['axes'][$type] = [
                'code' => $item['code'],
                'attribute_id' => (int) $item['attribute']['attribute_id'],
                'label' => (string) ($item['attribute']['default_frontend_label'] ?? $type),
                'options' => array_intersect_key($item['options'], $wanted),
            ];
        }

        return $out;
    }

    private function refuse(array $out, string $error): array
    {
        $out['axes'] = [];
        $out['error'] = $error;

        return $out;
    }

    private function labels(array $labels): array
    {
        $kept = [];
        foreach ($labels as $label) {
            $label = trim((string) $label);
            if ($label !== '' && ! isset($kept[mb_strtolower($label)])) {
                $kept[mb_strtolower($label)] = $label;
            }
        }

        return array_values($kept);
    }

    private function find(string $code, string $type): array
    {
        $r = $this->client->get('products/attributes/' . $code);
        if ($r['ok'] && is_array($r['body']) && ($r['body']['attribute_code'] ?? '') !== '') {
            return ['attribute' => $r['body']];
        }
        if (! MagentoAnswer::isMissing($r)) {
            return ['error' => MagentoAnswer::text($r)];
        }
        $r = $this->client->get('products/attributes', MagentoClient::search([['frontend_label', $type, 'eq']]));
        if (! $r['ok']) {
            return ['error' => MagentoAnswer::text($r)];
        }
        $items = array_values(array_filter((array) ($r['body']['items'] ?? []), 'is_array'));
        foreach ($items as $item) {
            if ($this->usable($item)) {
                return ['attribute' => $item];
            }
        }

        return ['attribute' => $items[0] ?? null];
    }

    private function usable(array $attribute): bool
    {
        $applyTo = $attribute['apply_to'] ?? [];
        $applyTo = is_array($applyTo) ? $applyTo : array_filter(explode(',', (string) $applyTo));

        return ($attribute['frontend_input'] ?? '') === 'select'
            && ($attribute['scope'] ?? '') === 'global'
            && filter_var($attribute['is_user_defined'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && ($applyTo === [] || (in_array('simple', $applyTo, true) && in_array('configurable', $applyTo, true)));
    }

    private function newAttribute(string $code, string $type): array
    {
        return [
            'attribute_code' => $code,
            'frontend_input' => 'select',
            'default_frontend_label' => $type,
            'scope' => 'global',
            'is_required' => false,
            'is_user_defined' => true,
            'is_unique' => '0',
            'is_filterable' => true,
            'is_searchable' => '1',
            'is_visible_on_front' => '1',
            'used_in_product_listing' => '1',
            'options' => [],
        ];
    }

    public function attributeSetId(): int|string
    {
        if ($this->setId !== null) {
            return $this->setId;
        }
        $r = $this->client->get('products/attribute-sets/sets/list', MagentoClient::search([], 1, 300));
        if (! $r['ok']) {
            return MagentoAnswer::text($r);
        }
        $sets = array_values(array_filter((array) ($r['body']['items'] ?? []), fn ($s) => is_array($s) && (int) ($s['attribute_set_id'] ?? 0) > 0));
        if ($sets === []) {
            return 'Magento returned no attribute set for products.';
        }
        usort($sets, fn ($a, $b) => (int) $a['attribute_set_id'] <=> (int) $b['attribute_set_id']);
        $chosen = collect($sets)->first(fn ($s) => ($s['attribute_set_name'] ?? '') === 'Default') ?? $sets[0];

        return $this->setId = (int) $chosen['attribute_set_id'];
    }

    private function attributeSet(): array
    {
        if ($this->setId !== null && $this->setCodes !== null) {
            return ['error' => null];
        }
        $id = $this->attributeSetId();
        if (is_string($id)) {
            return ['error' => $id];
        }

        $r = $this->client->get('products/attribute-sets/' . $id . '/attributes');
        if (! $r['ok']) {
            return ['error' => MagentoAnswer::text($r)];
        }
        $list = is_array($r['body']['items'] ?? null) ? $r['body']['items'] : (is_array($r['body']) ? $r['body'] : []);
        $this->setId = $id;
        $this->setCodes = array_values(array_filter(array_map(fn ($a) => is_array($a) ? (string) ($a['attribute_code'] ?? '') : '', $list)));

        return ['error' => null];
    }

    private function group(): int|string
    {
        if ($this->groupId !== null) {
            return $this->groupId;
        }
        $r = $this->client->get('products/attribute-sets/groups/list', MagentoClient::search([['attribute_set_id', $this->setId, 'eq']], 1, 300));
        if (! $r['ok']) {
            return MagentoAnswer::text($r);
        }
        $groups = array_values(array_filter((array) ($r['body']['items'] ?? []), fn ($g) => is_array($g) && (int) ($g['attribute_group_id'] ?? 0) > 0));
        if ($groups === []) {
            return 'Magento returned no attribute group to add the variation attributes to.';
        }
        usort($groups, fn ($a, $b) => (int) $a['attribute_group_id'] <=> (int) $b['attribute_group_id']);
        $chosen = collect($groups)->first(fn ($g) => ($g['attribute_group_name'] ?? '') === 'Product Details') ?? $groups[0];

        return $this->groupId = (int) $chosen['attribute_group_id'];
    }

    private function options(string $code): array|string
    {
        $r = $this->client->get('products/attributes/' . $code . '/options');
        if (! $r['ok']) {
            return MagentoAnswer::text($r);
        }
        $map = [];
        foreach ((array) $r['body'] as $row) {
            if (! is_array($row) || (string) ($row['value'] ?? '') === '' || ! is_numeric($row['value'])) {
                continue;
            }
            $label = mb_strtolower(trim((string) ($row['label'] ?? '')));
            if ($label !== '' && ! isset($map[$label])) {
                $map[$label] = (int) $row['value'];
            }
        }

        return $map;
    }
}
