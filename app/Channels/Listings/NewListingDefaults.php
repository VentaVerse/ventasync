<?php

namespace App\Channels\Listings;

use App\Channels\Listings\Bulk\BulkChange;
use App\Channels\Listings\Bulk\BulkEdit;
use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ListingFields;
use App\Channels\Listings\Bulk\WithParcel;
use App\Extensions\ExtensionManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class NewListingDefaults
{
    public const KEYS = ['markup', 'couriers', 'watermark', 'description_prefix', 'description_suffix', 'parcel'];

    private const NEVER = [BulkField::CATEGORY, BulkField::BRAND];

    private const MAX_PERCENT = 1000;

    private const MAX_FIXED = 1000000;

    private const CHUNK = 500;

    private static ?\WeakMap $ready = null;

    public static function keys(string $channel): array
    {
        $own = [];
        foreach (self::fields($channel, 0)->fields() as $field) {
            $own[$field->key] = true;
        }

        return array_values(array_filter(self::KEYS, fn ($k) => isset($own[$k])));
    }

    public static function fields(string $channel, int $storeId): WithParcel
    {
        $class = app(ExtensionManager::class)->getProviderClass($channel);
        if ($class === null || ! is_subclass_of($class, ProvidesListingFields::class)) {
            throw new \InvalidArgumentException('No listing fields for '.$channel);
        }

        return new WithParcel($class::listingFields($storeId));
    }

    public static function channelOf(Model $store): string
    {
        if (! preg_match('/^ch_([a-z0-9]+)_stores$/', $store->getTable(), $m)) {
            throw new \InvalidArgumentException('Not a channel store');
        }

        return $m[1];
    }

    public static function of(Model $store): array
    {
        $stored = $store->getAttribute('new_listing_defaults');
        if (! is_array($stored)) {
            return [];
        }

        return array_intersect_key($stored, array_flip(self::keys(self::channelOf($store))));
    }

    public static function validate(Model $store, array $input): array
    {
        $channel = self::channelOf($store);
        $keys = self::keys($channel);
        $errors = [];
        foreach (self::NEVER as $never) {
            if (array_key_exists($never, $input)) {
                $errors[$never] = ucfirst($never).' is never filled in for new listings. Set it on the listing or in Edit listings.';
            }
        }
        foreach (array_keys($input) as $key) {
            if (! in_array($key, self::NEVER, true) && ! in_array($key, $keys, true)) {
                $errors[(string) $key] = 'New listings on this store cannot start with that.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $fields = self::fieldMap(self::fields($channel, (int) $store->getKey()));
        $out = [];
        foreach ($keys as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === [] || $value === '') {
                continue;
            }
            if ($key === BulkField::MARKUP) {
                $value = self::markup($value);
                if ($value === null) {
                    continue;
                }
            } elseif (in_array($key, ['watermark', 'description_prefix', 'description_suffix'], true)) {
                if (! is_scalar($value) || ! preg_match('/^[1-9][0-9]{0,18}$/', trim((string) $value))) {
                    $errors[$key] = 'Pick one of this store\'s '.self::noun($key).'.';

                    continue;
                }
                $value = (int) $value;
            } elseif ($key === 'couriers') {
                if (! is_array($value) || $value === [] || count($value) > 50) {
                    $errors[$key] = 'Pick couriers from this store\'s list.';

                    continue;
                }
                $value = array_values(array_unique(array_map(fn ($v) => is_numeric($v) ? (int) $v : 0, $value)));
            } elseif ($key === BulkField::PARCEL) {
                $value = self::parcel($value);
                if ($value === null) {
                    continue;
                }
            }
            if (! $fields[$key]->accepts($value)) {
                $errors[$key] = match ($key) {
                    'couriers' => 'Pick couriers from this store\'s list.',
                    BulkField::PARCEL => 'Weight and sizes must be numbers above 0.',
                    default => 'Pick one of this store\'s '.self::noun($key).'.',
                };

                continue;
            }
            $out[$key] = $value;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    public static function save(Model $store, array $defaults): array
    {
        $old = self::of($store);
        $store->forceFill(['new_listing_defaults' => $defaults === [] ? null : $defaults])->save();
        self::$ready = null;

        return $old;
    }

    public static function fill(Model $store, Model $listing): void
    {
        $defaults = self::ready($store);
        if ($defaults === []) {
            return;
        }
        $fields = self::fieldMap(self::fields(self::channelOf($store), (int) $store->getKey()));
        $filled = [];
        foreach ($defaults as $key => $value) {
            $field = $fields[$key];
            if ($field->read($listing) !== null) {
                continue;
            }
            $field->write($listing, $value);
            $filled[] = $key;
        }
        if ($filled !== []) {
            FilledFrom::mark($listing, $filled);
        }
    }

    public static function fillCreated(?Model $store, Model $listing): void
    {
        if ($store === null || ! $listing->wasRecentlyCreated) {
            return;
        }
        self::fill($store, $listing);
        if ($listing->isDirty()) {
            $listing->save();
        }
    }

    public static function stale(Model $store, array $old): int
    {
        $ids = [];
        foreach (self::staleIds($store, $old) as $pids) {
            foreach ($pids as $pid) {
                $ids[$pid] = true;
            }
        }

        return count($ids);
    }

    public static function staleIds(Model $store, array $old): array
    {
        $channel = self::channelOf($store);
        $wrapped = self::fields($channel, (int) $store->getKey());
        $fields = self::fieldMap($wrapped);
        $old = array_filter(array_intersect_key($old, array_flip(self::keys($channel))), fn ($v) => $v !== null && $v !== []);
        $out = array_fill_keys(array_keys($old), []);
        if ($old === []) {
            return [];
        }
        $model = $wrapped->listing(0);
        $columns = ['id', 'product_id'];
        foreach (array_keys($old) as $key) {
            $columns = [...$columns, ...FilledFrom::COLUMNS[$key]];
        }
        $model->newQuery()->withoutGlobalScopes()->where('store_id', (int) $store->getKey())
            ->select(array_values(array_unique($columns)))
            ->chunkById(self::CHUNK, function ($rows) use ($old, $fields, &$out) {
                foreach ($rows as $row) {
                    foreach ($old as $key => $value) {
                        if ($fields[$key]->same($fields[$key]->read($row), $value)) {
                            $out[$key][] = (int) $row->product_id;
                        }
                    }
                }
            });

        return array_map(fn ($ids) => array_values(array_unique($ids)), $out);
    }

    public static function apply(Model $store, array $old, array $keys, ?array $productIds = null): int
    {
        $channel = self::channelOf($store);
        $now = self::of($store);
        $keys = array_values(array_intersect(self::keys($channel), $keys));
        $old = array_intersect_key($old, array_flip($keys));
        $fields = self::fields($channel, (int) $store->getKey());
        $edit = app(BulkEdit::class);
        $changed = [];
        foreach (self::staleIds($store, $old) as $key => $pids) {
            if ($productIds !== null) {
                $pids = array_values(array_intersect($pids, $productIds));
            }
            if ($pids === []) {
                continue;
            }
            $value = $now[$key] ?? null;
            $changes = $key === BulkField::MARKUP
                ? [[new BulkChange($key, BulkChange::SET, $value[0] ?? null)], [new BulkChange($key, BulkChange::SET_FIXED, $value[1] ?? null)]]
                : [[new BulkChange($key, BulkChange::SET, $value)]];
            $touched = [];
            foreach ($changes as $change) {
                $touched = [...$touched, ...$edit->apply($fields, $change, $pids, $channel)->productIds];
            }
            $touched = array_values(array_unique($touched));
            if ($value !== null && $touched !== []) {
                foreach (array_chunk($touched, BulkEdit::CHUNK) as $chunk) {
                    foreach ($fields->load($chunk) as $listing) {
                        FilledFrom::mark($listing, [$key]);
                        $listing->save();
                    }
                }
            }
            foreach ($touched as $pid) {
                $changed[$pid] = true;
            }
        }

        return count($changed);
    }

    public static function changedKeys(array $old, array $new, ListingFields $fields): array
    {
        $map = self::fieldMap($fields);
        $out = [];
        foreach (self::KEYS as $key) {
            if (! isset($map[$key]) || ! array_key_exists($key, $old)) {
                continue;
            }
            if (! $map[$key]->same($old[$key], $new[$key] ?? null)) {
                $out[] = $key;
            }
        }

        return $out;
    }

    private static function ready(Model $store): array
    {
        self::$ready ??= new \WeakMap;
        if (isset(self::$ready[$store])) {
            return self::$ready[$store];
        }
        $defaults = self::of($store);
        if ($defaults !== []) {
            $fields = self::fieldMap(self::fields(self::channelOf($store), (int) $store->getKey()));
            $defaults = array_filter($defaults, fn ($value, $key) => $value !== null && $value !== [] && $fields[$key]->accepts($value), ARRAY_FILTER_USE_BOTH);
        }

        return self::$ready[$store] = $defaults;
    }

    private static function fieldMap(ListingFields $fields): array
    {
        $out = [];
        foreach ($fields->fields() as $field) {
            $out[$field->key] = $field;
        }

        return $out;
    }

    private static function markup(mixed $value): ?array
    {
        if (! is_array($value) || count($value) !== 2 || ! array_is_list($value)) {
            throw ValidationException::withMessages(['markup' => 'Markup must be a percent and a fixed amount.']);
        }
        [$percent, $fixed] = $value;
        $percent = $percent === null || $percent === '' ? null : $percent;
        $fixed = $fixed === null || $fixed === '' ? null : $fixed;
        if (($percent !== null && (! is_numeric($percent) || (float) $percent < 0 || (float) $percent > self::MAX_PERCENT))
            || ($fixed !== null && (! is_numeric($fixed) || (float) $fixed < 0 || (float) $fixed > self::MAX_FIXED))) {
            throw ValidationException::withMessages(['markup' => 'Markup must be a number from 0 up to '.self::MAX_PERCENT.'% and '.number_format(self::MAX_FIXED).' fixed.']);
        }
        if ($percent === null && $fixed === null) {
            return null;
        }

        return [$percent === null ? null : round((float) $percent, 2), $fixed === null ? null : round((float) $fixed, 2)];
    }

    private static function parcel(mixed $value): ?array
    {
        if (! is_array($value) || count($value) !== 4 || ! array_is_list($value)) {
            throw ValidationException::withMessages(['parcel' => 'Weight and sizes must be numbers above 0.']);
        }
        $out = [];
        foreach (array_values($value) as $i => $v) {
            $out[] = $v === null || (is_string($v) && trim($v) === '') ? null : (is_numeric($v) ? round((float) $v, $i === 0 ? 3 : 2) : $v);
        }
        $value = $out;

        return array_filter($value, fn ($v) => $v !== null) === [] ? null : $value;
    }

    private static function noun(string $key): string
    {
        return $key === 'watermark' ? 'watermarks' : 'description templates';
    }
}
