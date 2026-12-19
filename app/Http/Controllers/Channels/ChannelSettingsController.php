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
    public const LEVELS = ['none' => 'None', 'read' => 'See orders', 'rw' => 'See and pack'];

    private const STORED = ['read' => FulfillmentAccess::ORDERS, 'rw' => FulfillmentAccess::PACK];

    public function index(Request $request, ChannelRegistry $registry, PermissionCatalog $catalog)
    {
        $people = $this->people($request->user());
        $picked = $people->firstWhere('id', (int) $request->query('user'));
        $stores = $registry->fulfillmentStores();

        return view('channels.settings.index', [
            'people' => $people,
            'picked' => $picked,
            'sections' => $picked === null ? [] : $this->sections($catalog, $stores, $picked),
            'storeCount' => array_sum(array_map('count', $stores)),
            'levels' => self::LEVELS,
            'packingCheck' => (bool) Setting::singleton()->packing_check,
        ]);
    }

    public function update(FulfillmentAccessRequest $request, ChannelRegistry $registry)
    {
        $this->savePackingCheck($request);

        if ($request->validated('user_id') === null) {
            return redirect()->route('channels.settings')->with('status', 'Channel settings saved.');
        }

        $target = User::query()->findOrFail((int) $request->validated('user_id'));

        if ($target->is($request->user())) {
            return redirect()->route('channels.settings')
                ->with('error', 'Nobody changes their own fulfillment access. Ask another person with Channel settings.');
        }

        if ($target->isAdministrator()) {
            return redirect()->route('channels.settings')
                ->with('warning', 'Administrators already see and pack every store.');
        }

        $levels = array_map(
            fn (string $level) => self::STORED[$level] ?? 'none',
            (array) ($request->validated('access') ?? [])
        );

        FulfillmentAccess::save($target, $levels, $registry->fulfillmentStores());

        return redirect()->route('channels.settings', ['user' => $target->id])
            ->with('status', 'Fulfillment access saved for ' . $target->name . '.');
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

    private function people(User $me): Collection
    {
        $counts = FulfillmentAccess::storeCounts();

        return User::query()->with('userGroup')->orderBy('name')->get(['id', 'name', 'user_group_id'])
            ->reject(fn (User $user) => $user->is($me) || $user->isAdministrator())
            ->each(fn (User $user) => $user->setAttribute('fulfillment_stores', $counts[$user->id] ?? 0))
            ->values();
    }

    private function sections(PermissionCatalog $catalog, array $stores, User $user): array
    {
        $all = $catalog->all();
        $flip = array_flip(self::STORED);
        $sections = [];

        foreach ($stores as $channel => $list) {
            $label = $all['channel/' . $channel]['label'] ?? Str::headline($channel);
            $rows = [];

            foreach ($list as $store) {
                $assigned = null;

                foreach (FulfillmentAccess::storesFor($user) as $row) {
                    if ($row['channel'] === $channel && $row['store_id'] === $store['store_id']) {
                        $assigned = $row['level'];
                    }
                }

                $name = str_contains($store['label'], ': ') ? Str::after($store['label'], ': ') : $store['label'];

                $rows[] = [
                    'key' => $channel . ':' . $store['store_id'],
                    'label' => $name,
                    'level' => $assigned === null ? 'none' : ($flip[$assigned] ?? 'none'),
                    'writable' => true,
                    'allow' => ['view', 'manage'],
                ];
            }

            $sections[] = ['id' => 'fa-' . $channel, 'label' => $label, 'rows' => $rows];
        }

        return $sections;
    }
}
