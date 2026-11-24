<?php

namespace App\Http\Controllers\Channels;

use App\Channels\Listings\Bulk\HasCourierOptions;
use App\Channels\Listings\ListingStore;
use App\Channels\Listings\NewListingDefaults;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\NewListingDefaultsRequest;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class NewListingDefaultsController extends Controller
{
    public const TAB = 'newlistings';

    abstract protected function channel(): string;

    abstract protected function storeModel(): string;

    abstract protected function settingsRoute(): string;

    public static function offerKey(string $channel, int $storeId): string
    {
        return 'new_listing_defaults.offer.'.$channel.'.'.$storeId;
    }

    public function save(NewListingDefaultsRequest $request): RedirectResponse
    {
        $channel = $this->channel();
        $store = $this->store();
        $fields = NewListingDefaults::fields($channel, (int) $store->getKey());
        $input = $request->defaults(NewListingDefaults::keys($channel));
        $inner = $fields->inner();
        $keepCouriers = array_key_exists('couriers', $input) && $inner instanceof HasCourierOptions && $inner->courierOptions() === [];
        if ($keepCouriers) {
            unset($input['couriers']);
        }
        $defaults = NewListingDefaults::validate($store, $input);

        [$old, $defaults] = DB::transaction(function () use ($store, $defaults, $keepCouriers) {
            $locked = $store->newQuery()->lockForUpdate()->findOrFail($store->getKey());
            if ($keepCouriers && isset(NewListingDefaults::of($locked)['couriers'])) {
                $defaults['couriers'] = NewListingDefaults::of($locked)['couriers'];
            }

            return [NewListingDefaults::save($locked, $defaults), $defaults];
        });

        $changed = NewListingDefaults::changedKeys($old, $defaults, $fields);
        $key = self::offerKey($channel, (int) $store->getKey());
        $offered = array_intersect_key($old, array_flip(array_filter($changed, fn ($k) => ($defaults[$k] ?? null) !== null)));
        if ($offered !== [] && NewListingDefaults::stale($store, $offered) > 0) {
            session()->put($key, ['old' => $offered, 'new' => $defaults]);
        } else {
            session()->forget($key);
        }

        ActivityLogger::log('updated', 'New listing defaults', (int) $store->getKey(), $channel, [
            'channel' => $channel,
            'store_id' => (int) $store->getKey(),
            'changed' => $changed,
        ]);

        return $this->back()->with('status', 'New listing defaults saved.');
    }

    public function apply(Request $request): RedirectResponse
    {
        $channel = $this->channel();
        $data = $request->validate([
            'keys' => ['required', 'array', 'max:'.count(NewListingDefaults::KEYS)],
            'keys.*' => ['string', 'in:'.implode(',', NewListingDefaults::KEYS)],
        ], ['keys.required' => 'Tick at least one value to apply.']);
        $store = $this->store();
        $key = self::offerKey($channel, (int) $store->getKey());
        $offer = session($key);
        $fields = NewListingDefaults::fields($channel, (int) $store->getKey());
        if (! is_array($offer) || ! is_array($offer['old'] ?? null)
            || NewListingDefaults::changedKeys((array) ($offer['new'] ?? []), NewListingDefaults::of($store), $fields) !== []
            || NewListingDefaults::changedKeys(NewListingDefaults::of($store), (array) ($offer['new'] ?? []), $fields) !== []) {
            session()->forget($key);

            return $this->back()->with('error', 'Nothing to apply. The defaults changed since, so save them again first.');
        }

        $keys = array_values(array_intersect(array_keys($offer['old']), $data['keys']));
        if ($keys === []) {
            return $this->back()->with('error', 'Tick at least one value to apply.');
        }

        $changed = NewListingDefaults::apply($store, $offer['old'], $keys);
        session()->forget($key);

        return $this->back()->with('status', $changed === 0
            ? 'Nothing changed. No listing still had the old value.'
            : 'Updated '.number_format($changed).' '.($changed === 1 ? 'listing' : 'listings').'.');
    }

    protected function store(): Model
    {
        $class = $this->storeModel();

        return $class::query()->findOrFail(ListingStore::id($this->channel()));
    }

    private function back(): RedirectResponse
    {
        $id = (int) $this->store()->getKey();

        return redirect()->route($this->settingsRoute(), ['store' => $id, 'tab' => self::TAB])->with('settings_tab', self::TAB);
    }
}
