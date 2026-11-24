<?php

namespace App\Channels\Listings;

use App\Channels\Listings\Bulk\HasCourierOptions;
use App\Http\Controllers\Channels\NewListingDefaultsController;
use App\Models\DescriptionTemplate;
use App\Models\WatermarkTemplate;
use Illuminate\Database\Eloquent\Model;

final class NewListingsScreen
{
    private const LABELS = [
        'markup' => 'Markup',
        'couriers' => 'Couriers',
        'watermark' => 'Watermark',
        'description_prefix' => 'Description prefix',
        'description_suffix' => 'Description suffix',
        'parcel' => 'Parcel',
    ];

    public static function for(string $channel, ?Model $store): ?array
    {
        if ($store === null) {
            return null;
        }
        $storeId = (int) $store->getKey();
        $keys = NewListingDefaults::keys($channel);
        $fields = NewListingDefaults::fields($channel, $storeId);
        $map = [];
        foreach ($fields->fields() as $f) {
            $map[$f->key] = $f;
        }
        $defaults = NewListingDefaults::of($store);
        $markup = $defaults['markup'] ?? [null, null];
        $parcel = $defaults['parcel'] ?? [null, null, null, null];
        $templates = DescriptionTemplate::forStore($channel, $storeId)->map(fn ($t) => ['id' => (int) $t->id, 'name' => (string) $t->name])->all();

        $values = [
            'markup_percent' => self::number($markup[0] ?? null),
            'markup_fixed' => self::number($markup[1] ?? null),
            'couriers' => array_map('intval', (array) ($defaults['couriers'] ?? [])),
            'watermark' => (int) ($defaults['watermark'] ?? 0),
            'description_prefix' => (int) ($defaults['description_prefix'] ?? 0),
            'description_suffix' => (int) ($defaults['description_suffix'] ?? 0),
            'weight' => self::number($parcel[0] ?? null),
            'package_length' => self::number($parcel[1] ?? null),
            'package_width' => self::number($parcel[2] ?? null),
            'package_height' => self::number($parcel[3] ?? null),
        ];

        $inner = $fields->inner();

        return [
            'nlChannel' => $channel,
            'nlKeys' => $keys,
            'nlValues' => $values,
            'nlWatermarks' => WatermarkTemplate::ofStore($channel, $storeId)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($w) => ['id' => (int) $w->id, 'name' => (string) $w->name])->all(),
            'nlTemplates' => $templates,
            'nlCouriers' => in_array('couriers', $keys, true) && $inner instanceof HasCourierOptions ? $inner->courierOptions() : [],
            'nlOffer' => self::offer($channel, $store, $map),
            'nlCanManage' => auth()->user()?->hasPermission('manage_'.$channel.'/settings') ?? false,
            'nlSaveUrl' => route('ext.' . $channel . '.settings.new_listings', ['store' => $storeId]),
            'nlApplyUrl' => route('ext.' . $channel . '.settings.new_listings_apply', ['store' => $storeId]),
            'nlCurrency' => \App\Support\Money::defaultSymbol(),
        ];
    }

    private static function offer(string $channel, Model $store, array $map): ?array
    {
        $offer = session(NewListingDefaultsController::offerKey($channel, (int) $store->getKey()));
        if (! is_array($offer) || ! is_array($offer['old'] ?? null)) {
            return null;
        }
        $now = NewListingDefaults::of($store);
        $ids = NewListingDefaults::staleIds($store, $offer['old']);
        $rows = [];
        $all = [];
        foreach ($ids as $key => $pids) {
            if ($pids === [] || ! isset($map[$key])) {
                continue;
            }
            $field = $map[$key];
            $rows[] = [
                'key' => $key,
                'label' => self::LABELS[$key] ?? $key,
                'old' => $field->show($offer['old'][$key]),
                'new' => $field->show($now[$key] ?? null),
                'count' => count($pids),
            ];
            foreach ($pids as $pid) {
                $all[$pid] = true;
            }
        }

        return $rows === [] ? null : ['rows' => $rows, 'total' => count($all)];
    }

    private static function number(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    }

    public static function storeFor(string $channel): ?Model
    {
        $class = app(\App\Extensions\ExtensionManager::class)->getProviderClass($channel);
        if ($class === null || ! is_subclass_of($class, ProvidesListingFields::class)) {
            return null;
        }
        $id = ListingStore::id($channel);

        return $id > 0 ? $class::storeModel()::query()->find($id) : null;
    }
}
