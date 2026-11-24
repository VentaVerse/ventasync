<?php

namespace App\Channels\Listings;

use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ListingSelection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AddToStore
{
    public const MAX = ListingSelection::MAX;

    public const NOT_ON_STORE = 'That product is not on this store yet. Add it first.';

    public static function openFor(RedirectResponse $toAddPanel): RedirectResponse
    {
        return $toAddPanel->with('error', self::NOT_ON_STORE);
    }

    private const CHUNK = 200;

    /**
     * @param  callable(int): Model  $make  finds or creates the store's listing for one product
     * @return array{added: list<int>, already: int, missing: int}
     */
    public static function add(?Model $defaultsStore, array $productIds, callable $make): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), fn ($id) => $id > 0)));
        $added = [];
        $already = 0;
        $found = 0;
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $valid = DB::table('products')->whereIn('product_id', $chunk)->pluck('product_id')->map(fn ($v) => (int) $v)->all();
            $found += count($valid);
            DB::transaction(function () use ($valid, $make, $defaultsStore, &$added, &$already) {
                foreach ($valid as $pid) {
                    $listing = $make($pid);
                    if (! $listing->wasRecentlyCreated) {
                        $already++;

                        continue;
                    }
                    NewListingDefaults::fillCreated($defaultsStore, $listing);
                    $added[] = $pid;
                }
            });
        }

        return ['added' => $added, 'already' => $already, 'missing' => count($ids) - $found];
    }

    public static function respond(string $channel, int $storeId, array $result, string $productsUrl): RedirectResponse
    {
        $added = $result['added'];
        $n = count($added);
        $tail = self::alreadySentence((int) $result['already']);
        if ($n === 0) {
            $message = trim('Nothing added.' . ($tail !== '' ? ' ' . $tail : ''));

            return redirect()->to($productsUrl)->with('status', $message);
        }

        $token = self::remember($channel, $storeId, $added);
        $head = number_format($n) . ' added.';
        if (self::hasCategory($channel, $storeId)) {
            $head .= $n === 1 ? ' Set its category.' : ' Set their category.';
        }

        return redirect()->route('ext.' . $channel . '.listings.added', ['store' => $storeId, 'added' => $token])
            ->with('status', trim($head . ($tail !== '' ? ' ' . $tail : '')));
    }

    public static function remember(string $channel, int $storeId, array $productIds): string
    {
        $token = Str::random(20);
        session()->put(self::key($channel, $storeId), ['token' => $token, 'ids' => array_values(array_map('intval', $productIds))]);

        return $token;
    }

    public static function recall(string $channel, int $storeId, string $token): ?array
    {
        $held = session(self::key($channel, $storeId));
        if (! is_array($held) || ! is_string($held['token'] ?? null) || $token === '' || ! hash_equals($held['token'], $token)) {
            return null;
        }

        return array_values(array_map('intval', (array) ($held['ids'] ?? [])));
    }

    public static function hasCategory(string $channel, int $storeId): bool
    {
        foreach (NewListingDefaults::fields($channel, $storeId)->fields() as $field) {
            if ($field->key === BulkField::CATEGORY) {
                return true;
            }
        }

        return false;
    }

    public static function panel(string $channel, int $storeId, ?Model $store): array
    {
        $fills = [];
        if ($store !== null) {
            $defaults = NewListingDefaults::of($store);
            foreach (NewListingDefaults::fields($channel, $storeId)->fields() as $field) {
                $value = $defaults[$field->key] ?? null;
                if ($value === null || $value === [] || ! $field->accepts($value)) {
                    continue;
                }
                $fills[] = ['label' => $field->label, 'value' => $field->show($value)];
            }
        }
        $settings = match ($channel) {
            'lazada', 'tiktok' => 'ext.' . $channel . '.index',
            default => 'ext.' . $channel . '.settings.show',
        };
        $canSettings = auth()->user()?->hasPermission('view_' . $channel . '/settings') ?? false;

        return [
            'searchUrl' => route('ext.' . $channel . '.products.catalog_search', ['store' => $storeId]),
            'addUrl' => route('ext.' . $channel . '.products.add_to_store', ['store' => $storeId]),
            'fills' => $fills,
            'defaultsUrl' => $canSettings ? route($settings, ['store' => $storeId]) . '?tab=newlistings' : null,
            'max' => self::MAX,
        ];
    }

    private static function alreadySentence(int $already): string
    {
        if ($already === 0) {
            return '';
        }

        return number_format($already) . ($already === 1 ? ' was' : ' were') . ' already on the store.';
    }

    private static function key(string $channel, int $storeId): string
    {
        return 'listings_added.' . $channel . '.' . $storeId;
    }
}
