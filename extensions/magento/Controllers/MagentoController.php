<?php

namespace Extensions\Magento\Controllers;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Extensions\Magento\Models\MagentoApiLog;
use Extensions\Magento\Models\MagentoCategory;
use Extensions\Magento\Models\MagentoOrderStatusMap;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Models\MagentoSyncLog;
use Extensions\Magento\Services\Magento\MagentoCategorySync;
use Extensions\Magento\Services\Magento\MagentoClient;
use Extensions\Magento\Services\Magento\MagentoStoreDeleter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MagentoController extends Controller
{
    public function index()
    {
        $first = MagentoStore::query()->orderBy('id')->first();
        if ($first) {
            return redirect()->route('ext.magento.settings.show', ['store' => $first->id]);
        }

        return redirect()->route('channels.module', ['module' => 'magento']);
    }

    public function createStore(Request $request)
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:128'],
            'base_url' => ['required', 'url', 'max:255', new \App\Rules\StoreAddress],
        ]);

        $store = MagentoStore::create([
            'store_name' => $data['store_name'],
            'base_url' => rtrim($data['base_url'], '/'),
            'enabled' => false,
            'sync_last_days' => 30,
        ]);
        ActivityLogger::log('created', 'Magento Store', $store->id, $store->store_name);

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id])
            ->with('status', 'Store added. Save its Integration keys to connect.');
    }

    public function showSettings()
    {
        $store = app('magento.route-store');

        $syncLogs = MagentoSyncLog::query()->where('store_id', $store->id)
            ->orderByDesc('created_at')->paginate(15, ['*'], 'syncPage')->withQueryString();
        $syncLogCount = MagentoSyncLog::query()->where('store_id', $store->id)->count();
        $apiLogs = \App\Support\ApiLogPanel::paginate(
            MagentoApiLog::query()->where('store_id', $store->id),
            'endpoint',
            fn ($q) => $q->where('ok', 0)
        );
        $statusMap = MagentoOrderStatusMap::query()->where('store_id', $store->id)->get()->keyBy('magento_status');
        $salesOrderStatuses = DB::table('order_statuses')
            ->where('language_id', (int) config('catalog.default_language_id'))
            ->orderBy('order_status_id')
            ->get(['order_status_id', 'name']);
        $categoryCount = MagentoCategory::query()->where('store_id', $store->id)->count();

        return view('ext-magento::settings.index', compact(
            'store', 'syncLogs', 'syncLogCount', 'apiLogs', 'statusMap', 'salesOrderStatuses', 'categoryCount'
        ));
    }

    public function save(Request $request)
    {
        $store = app('magento.route-store');
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:128'],
            'base_url' => ['required', 'url', 'max:255', new \App\Rules\StoreAddress],
            'store_code' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'consumer_key' => ['nullable', 'string', 'max:128'],
            'consumer_secret' => ['nullable', 'string', 'max:128'],
            'access_token' => ['nullable', 'string', 'max:128'],
            'access_token_secret' => ['nullable', 'string', 'max:128'],
            'enabled' => ['nullable'],
            'warehouse_id' => ['nullable', 'integer'],
            'sync_last_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'sync_orders_from' => ['nullable', 'date'],
        ]);

        $store->fill([
            'store_name' => $data['store_name'],
            'base_url' => rtrim($data['base_url'], '/'),
            'store_code' => ($data['store_code'] ?? '') !== '' ? $data['store_code'] : ($store->store_code ?: 'default'),
            'enabled' => $request->boolean('enabled'),
            'warehouse_id' => $data['warehouse_id'] ?? $store->warehouse_id,
            'sync_last_days' => $data['sync_last_days'] ?? $store->sync_last_days,
            'sync_orders_from' => $data['sync_orders_from'] ?? $store->sync_orders_from,
        ]);
        if (! empty($data['consumer_key'])) {
            $store->consumer_key = trim($data['consumer_key']);
        }
        foreach (['consumer_secret', 'access_token', 'access_token_secret'] as $secret) {
            if (! empty($data[$secret])) {
                $store->{$secret} = trim($data[$secret]);
            }
        }
        if ($store->isConnected() && ! $store->connected_at) {
            $store->connected_at = now();
        }
        $store->save();
        $store->forgetWeightUnit();
        ActivityLogger::log('updated', 'Magento Store', $store->id, $store->store_name);

        $note = '';
        if ($store->isConnected()) {
            $r = MagentoClient::forStore($store)->ping();
            if ($r['ok']) {
                $store->forceFill(array_filter(['magento_version' => $r['magento_version'], 'currency' => $r['currency'], 'website_id' => $r['website_id']], fn ($v) => $v !== null))->save();
            }
            $note = ' ' . $r['message'];
        }

        $setUp = $store->isConnected() && ! \Extensions\Magento\Models\MagentoCategory::query()->where('store_id', $store->id)->exists();

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id])->with('settings_setup', $setUp)
            ->with('status', 'Connection saved.' . $note);
    }

    public function testConnection()
    {
        $store = app('magento.route-store');
        $store->forgetWeightUnit();
        $result = MagentoClient::forStore($store)->ping();
        if ($result['ok']) {
            $store->forceFill(array_filter([
                'magento_version' => $result['magento_version'],
                'currency' => $result['currency'],
                'website_id' => $result['website_id'],
            ], fn ($v) => $v !== null))->save();
        }

        return response()->json($result);
    }

    public function disconnect()
    {
        $store = app('magento.route-store');
        $store->forceFill([
            'consumer_key' => '', 'consumer_secret' => null, 'access_token' => null, 'access_token_secret' => null,
            'connected_at' => null, 'enabled' => false,
        ])->save();
        ActivityLogger::log('updated', 'Magento Store', $store->id, 'Disconnected');

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id])
            ->with('status', 'Disconnected. The store keeps its groups, links and history; save keys again to resume.');
    }

    public function fetchCategories(MagentoCategorySync $sync)
    {
        $store = app('magento.route-store');
        if (! $store->isConnected()) {
            return redirect()->route('ext.magento.settings.show', ['store' => $store->id])
                ->with('error', 'Save the store\'s keys first.');
        }
        $r = $sync->run($store);
        $tone = $r['fetched'] > 0 || str_starts_with($r['message'], 'No categories') ? 'status' : 'error';

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id])->with($tone, $r['message']);
    }

    public function setupStep(string $step, \Extensions\Magento\Services\Magento\MagentoStoreSetup $setup)
    {
        $store = app('magento.route-store');
        if (! $store->isConnected()) {
            return response()->json(['ok' => false, 'count' => 0, 'message' => 'This store is not connected yet. Save its Integration keys first.'], 422);
        }
        $out = match ($step) {
            'categories' => $setup->categories($store),
            default => null,
        };
        abort_if($out === null, 404);

        return response()->json($out);
    }

    public function saveOrderStatusMap(Request $request)
    {
        $store = app('magento.route-store');
        $map = (array) $request->input('map', []);
        foreach (MagentoOrderStatusMap::STATUSES as $magentoStatus) {
            $id = (int) ($map[$magentoStatus] ?? 0);
            if ($id > 0) {
                MagentoOrderStatusMap::query()->updateOrCreate(
                    ['store_id' => $store->id, 'magento_status' => $magentoStatus],
                    ['order_status_id' => $id]
                );
            } else {
                MagentoOrderStatusMap::query()->where('store_id', $store->id)->where('magento_status', $magentoStatus)->delete();
            }
        }

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id, 'tab' => 'status'])
            ->with('status', 'Status mapping saved.');
    }

    public function setApiLogMode(Request $request)
    {
        $store = app('magento.route-store');
        $data = $request->validate(['mode' => 'required|in:' . implode(',', \App\Support\ApiLogMode::MODES)]);
        $store->update(['api_log_mode' => $data['mode']]);

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id, 'tab' => 'logs'])
            ->with('status', ($store->store_name ?: 'Magento') . ' API log now records: ' . \App\Support\ApiLogMode::labels()[$data['mode']] . '.');
    }

    public function setSyncLogLevel(Request $request)
    {
        $store = app('magento.route-store');
        $data = $request->validate([
            'sync_log_level' => ['nullable', 'string', 'in:' . implode(',', array_keys(\App\Support\LogRetention::LEVELS))],
        ]);
        $level = $data['sync_log_level'] ?? null;
        $store->update(['sync_log_level' => $level ?: null]);
        $said = $level ? \App\Support\LogRetention::LEVELS[$level] : 'the default in Settings';

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id, 'tab' => 'sync'])
            ->with('status', 'Sync log for ' . $store->store_name . ' now records: ' . lcfirst($said) . '.');
    }

    public function clearSyncLogs()
    {
        $store = app('magento.route-store');
        $count = MagentoSyncLog::query()->where('store_id', $store->id)->count();
        MagentoSyncLog::query()->where('store_id', $store->id)->delete();
        ActivityLogger::log('purged', 'MagentoStore', $store->id, 'Sync log (' . number_format($count) . ' rows)');

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id, 'tab' => 'sync'])
            ->with('status', number_format($count) . ' sync log ' . Str::plural('row', $count) . ' deleted for ' . $store->store_name . '.');
    }

    public function clearApiLogs()
    {
        $store = app('magento.route-store');
        $count = MagentoApiLog::query()->where('store_id', $store->id)->count();
        MagentoApiLog::query()->where('store_id', $store->id)->delete();

        return redirect()->route('ext.magento.settings.show', ['store' => $store->id, 'tab' => 'logs'])
            ->with('status', number_format($count) . ' API log ' . Str::plural('row', $count) . ' deleted for ' . $store->store_name . '.');
    }

    public function destroyStore(Request $request, MagentoStoreDeleter $deleter)
    {
        abort_unless($request->user()?->hasPermission('manage_magento/settings'), 403);
        $store = app('magento.route-store');
        $request->validate([
            'confirm_name' => ['required', 'string', function ($attribute, $value, $fail) use ($store) {
                if ((string) $value !== (string) $store->store_name) {
                    $fail('Type the store name exactly as it is shown to confirm.');
                }
            }],
        ]);
        $name = (string) $store->store_name;
        $id = (int) $store->id;
        $removed = $deleter->delete($store);
        ActivityLogger::log('magento.store.deleted', 'Magento Store', $id, $name, ['removed' => $removed]);

        return redirect()->route('channels.index')
            ->with('status', "Deleted Magento store {$name}. Sales already imported keep its name.");
    }
}
