<?php

namespace App\Http\Controllers\Channels;

use App\Channels\ChannelRegistry;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\FulfillmentAccessRequest;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PermissionCatalog;
use App\Support\Fulfillment\FulfillmentAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ChannelSettingsController extends Controller
{
    private const LEVEL_NAMES = [FulfillmentAccess::ORDERS => 'View orders', FulfillmentAccess::PACK => 'View and pack'];

    public function index(Request $request, ChannelRegistry $registry, PermissionCatalog $catalog)
    {
        $me = $request->user();
        $people = $this->people($me);
        $stores = $registry->fulfillmentStores();

        return view('channels.settings.index', [
            'channels' => $this->channels($catalog, $stores, $people, $me),
            'people' => $people->map(fn (User $user) => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'group' => (string) ($user->userGroup?->name ?? ''),
            ])->values()->all(),
            'storeCount' => array_sum(array_map('count', $stores)),
            'packingCheck' => (bool) Setting::singleton()->packing_check,
        ]);
    }

    public function update(FulfillmentAccessRequest $request, ChannelRegistry $registry, PermissionCatalog $catalog)
    {
        $this->savePackingCheck($request);

        $people = $this->people($request->user())->keyBy('id')->all();
        $stores = $registry->fulfillmentStores();
        $changes = FulfillmentAccess::saveStores($request->assignments(), $stores, $people);

        if ($changes !== []) {
            $this->logAccess($changes, $people, $this->storeNames($catalog, $stores));
        }

        return redirect()->route('channels.settings')->with('status', 'Channel settings saved.');
    }

    private function savePackingCheck(FulfillmentAccessRequest $request): void
    {
        if ($request->validated('packing_check') === null) {
            return;
        }

        $setting = Setting::singleton();
        $before = (bool) $setting->packing_check;
        $after = (string) $request->validated('packing_check') === '1';

        if ($before === $after) {
            return;
        }

        $setting->update(['packing_check' => $after]);

        ActivityLogger::log('updated', 'Setting', (int) $setting->id, 'Fulfillment', [
            'packing_check' => [$before ? 'on' : 'off', $after ? 'on' : 'off'],
        ]);
    }

    private function logAccess(array $changes, array $people, array $names): void
    {
        $lines = [];

        foreach ($changes as [$userId, $key, $before, $after]) {
            $lines[$people[$userId]->name . ', ' . ($names[$key] ?? $key)] = [
                self::LEVEL_NAMES[$before ?? ''] ?? 'None',
                self::LEVEL_NAMES[$after ?? ''] ?? 'None',
            ];
        }

        ActivityLogger::log('updated', 'FulfillmentAccess', null, 'Fulfillment access', $lines);
    }

    private function people(User $me): Collection
    {
        return User::query()->with('userGroup')->orderBy('name')->get(['id', 'name', 'user_group_id'])
            ->reject(fn (User $user) => $user->is($me) || $user->isAdministrator())
            ->values();
    }

    private function channels(PermissionCatalog $catalog, array $stores, Collection $people, User $me): array
    {
        $offered = $people->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $assignments = FulfillmentAccess::assignments();
        $labels = $this->channelLabels($catalog, array_keys($stores));
        $channels = [];

        foreach ($stores as $channel => $list) {
            $rows = [];

            foreach ($list as $store) {
                $key = $channel . ':' . $store['store_id'];
                $lanes = [FulfillmentAccess::PACK => [], FulfillmentAccess::ORDERS => []];

                foreach ($assignments[$key] ?? [] as $userId => $level) {
                    if ($offered->has($userId)) {
                        $lanes[$level][] = $userId;
                    }
                }

                $rows[] = [
                    'key' => $key,
                    'name' => $this->storeName($store['label']),
                    'pack' => $lanes[FulfillmentAccess::PACK],
                    'orders' => $lanes[FulfillmentAccess::ORDERS],
                    'mine' => ($assignments[$key][(int) $me->id] ?? null) === FulfillmentAccess::PACK,
                ];
            }

            $channels[] = ['id' => $channel, 'label' => $labels[$channel], 'stores' => $rows];
        }

        return $channels;
    }

    private function storeNames(PermissionCatalog $catalog, array $stores): array
    {
        $labels = $this->channelLabels($catalog, array_keys($stores));
        $names = [];

        foreach ($stores as $channel => $list) {
            foreach ($list as $store) {
                $names[$channel . ':' . $store['store_id']] = $labels[$channel] . ': ' . $this->storeName($store['label']);
            }
        }

        return $names;
    }

    private function channelLabels(PermissionCatalog $catalog, array $channels): array
    {
        $all = $catalog->all();
        $labels = [];

        foreach ($channels as $channel) {
            $labels[$channel] = $all['channel/' . $channel]['label'] ?? Str::headline($channel);
        }

        return $labels;
    }

    private function storeName(string $label): string
    {
        return str_contains($label, ': ') ? Str::after($label, ': ') : $label;
    }
}
