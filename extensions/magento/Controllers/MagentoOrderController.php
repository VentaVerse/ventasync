<?php

namespace Extensions\Magento\Controllers;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Extensions\Magento\Models\MagentoOrder;
use Extensions\Magento\Models\MagentoOrderProduct;
use Extensions\Magento\Models\MagentoOrderStatusMap;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoOrderStatusWriter;
use Extensions\Magento\Services\Magento\MagentoOrderSync;
use Extensions\Magento\Services\MagentoOrdersPanel;
use Illuminate\Http\Request;

class MagentoOrderController extends Controller
{
    use \App\Http\Controllers\Concerns\DrivesOrderFetchRuns;

    private const BULK_STATUS_LIMIT = 50;

    public function index(Request $request, MagentoOrdersPanel $panel)
    {
        $store = app('magento.route-store');

        return view('ext-magento::orders.index', $panel->build($request, (int) $store->id));
    }

    public function fetch(Request $request)
    {
        $store = app('magento.route-store');
        if (! $store->isConnected()) {
            return back()->with('error', 'Save the store\'s keys first.');
        }
        $dateFrom = $request->filled('date_from') ? (string) $request->input('date_from') : now()->subDays(15)->format('Y-m-d');
        $dateTo = $request->filled('date_to') ? (string) $request->input('date_to') : now()->format('Y-m-d');

        $runner = app(\App\Services\OrderFetchRunner::class);
        $run = $runner->begin('magento', (int) $store->id, $dateFrom, $dateTo, [
            'no_stock' => (bool) $request->input('no_stock'), 'full' => (bool) $request->input('full', false),
        ]);
        $run = $runner->walk($run, fn (\App\Models\OrderFetchRun $r) => $this->orderFetchStep($r));

        if ($run->status === \App\Models\OrderFetchRun::FAILED) {
            return back()->with('error', 'Order sync failed: ' . ($run->last_error ?? 'Unknown error'));
        }

        return back()->with('status', \App\Services\OrderFetchRunner::outcome($run) . ($run->status === \App\Models\OrderFetchRun::RUNNING ? ' The page continues the rest.' : ''));
    }

    protected function orderFetchChannel(): string
    {
        return 'magento';
    }

    protected function orderFetchStoreId(Request $request): ?int
    {
        return (int) app('magento.route-store')->id;
    }

    public function orderFetchStep(\App\Models\OrderFetchRun $run): array
    {
        $store = \Extensions\Magento\Models\MagentoStore::query()->find((int) $run->store_id);
        if (! $store || ! $store->isConnected()) {
            return ['error' => 'This Magento store has no keys saved.'];
        }
        $sync = MagentoOrderSync::for($store);
        if (! empty($run->options['no_stock'])) {
            $sync->setSkipStockAdjust(true);
        }
        $page = (int) ($run->cursor['page'] ?? 1);
        $since = \Illuminate\Support\Carbon::parse($run->date_from->format('Y-m-d'))->startOfDay()->utc()->format('Y-m-d\TH:i:s');
        $log = $sync->pull(since: $since, full: (bool) ($run->options['full'] ?? false), maxPages: 1, startPage: $page);
        if ($log->status === 'failed') {
            return ['error' => (string) ($log->error_message ?: 'Magento did not answer.')];
        }
        $pages = (int) ($sync->lastTotalPages ?? 1);
        $done = $page >= $pages;

        return [
            'read' => (int) $log->records_processed, 'created' => (int) $log->records_created, 'updated' => (int) $log->records_updated, 'failed' => (int) $log->records_failed,
            'done' => $done, 'cursor' => $done ? null : ['page' => $page + 1], 'pages' => $pages,
        ];
    }

    public function setStatus(Request $request, int $order)
    {
        $store = app('magento.route-store');
        $magentoOrder = MagentoOrder::query()->where('store_id', $store->id)->findOrFail($order);
        $data = $request->validate([
            'status' => ['required', 'string', \Illuminate\Validation\Rule::in(MagentoOrderStatusMap::STATUSES)],
            'tracking_number' => ['nullable', 'string', 'max:190'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if (! $store->isConnected()) {
            return back()->with('error', 'Save the store\'s keys first.');
        }
        $status = (string) $data['status'];
        $label = \App\Support\ChannelStatusTone::labelFor('magento.orders', $status);
        $was = (string) $magentoOrder->status;
        $tracking = trim((string) ($data['tracking_number'] ?? ''));
        if ($tracking === trim((string) ($magentoOrder->tracking_number ?? ''))) {
            $tracking = '';
        }
        $note = trim((string) ($data['note'] ?? ''));
        if ($was === $status && $tracking === '' && $note === '') {
            return back()->with('status', 'Order ' . $magentoOrder->magento_order_number . ' is already ' . $label . ' on ' . $store->store_name . '; nothing was changed.');
        }
        $result = $this->pushStatus($store, $magentoOrder, $status, $tracking, $note);
        if ($result !== null) {
            return back()->with('error', 'Magento refused: ' . $result);
        }
        if ($was === 'complete' && $status === 'complete' && $tracking !== '') {
            return back()->with('status', 'Added tracking number ' . $tracking . ' to order ' . $magentoOrder->magento_order_number . ' on ' . $store->store_name . '.');
        }
        $tail = match (true) {
            $tracking !== '' && $status === 'complete' => ', with the tracking number on the shipment.',
            $tracking !== '' && ! in_array($status, ['canceled', 'holded'], true) => ', with the tracking number in the order comment.',
            default => '.',
        };

        return back()->with('status', 'Order ' . $magentoOrder->magento_order_number . ' is now ' . $label . ' on ' . $store->store_name . $tail);
    }

    public function bulkStatus(Request $request)
    {
        $store = app('magento.route-store');
        $data = $request->validate([
            'status' => ['required', 'string', \Illuminate\Validation\Rule::in(MagentoOrderStatusMap::STATUSES)],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);
        if (! $store->isConnected()) {
            return back()->with('error', 'Save the store\'s keys first.');
        }
        if (count(array_unique(array_map('intval', $data['ids']))) > self::BULK_STATUS_LIMIT) {
            return back()->with('error', 'Change the status of at most ' . self::BULK_STATUS_LIMIT . ' orders at a time; Magento takes several calls for each.');
        }
        $orders = MagentoOrder::query()->where('store_id', $store->id)->whereIn('id', array_map('intval', $data['ids']))->get();
        $status = (string) $data['status'];
        $done = 0;
        $already = 0;
        $refused = [];
        foreach ($orders as $o) {
            if ((string) $o->status === $status) {
                $already++;
                continue;
            }
            $err = $this->pushStatus($store, $o, $status, '', '');
            $err === null ? $done++ : $refused[] = $o->magento_order_number . ': ' . $err;
        }
        $label = \App\Support\ChannelStatusTone::labelFor('magento.orders', $status);
        $parts = [];
        if ($done > 0) {
            $parts[] = $done . ' ' . \Illuminate\Support\Str::plural('order', $done) . ' now ' . $label . ' on ' . $store->store_name . '.';
        }
        if ($already > 0) {
            $parts[] = $already . ' already ' . $label . ', left as is.';
        }
        if ($refused !== []) {
            $parts[] = count($refused) . ' refused: ' . \Illuminate\Support\Str::limit($refused[0], 160);
        }

        return back()->with($done === 0 && $refused !== [] ? 'error' : 'status', implode(' ', $parts) ?: 'Nothing to change.');
    }

    private function pushStatus(MagentoStore $store, MagentoOrder $magentoOrder, string $status, string $tracking, string $note): ?string
    {
        $refusal = MagentoOrderStatusWriter::for($store)->apply($magentoOrder, $status, $tracking, $note);
        ActivityLogger::log('updated', 'MagentoOrder', $magentoOrder->id, 'Set ' . \App\Support\ChannelStatusTone::labelFor('magento.orders', $status) . ' on ' . $store->store_name . ($tracking !== '' ? ', tracking ' . $tracking : '') . ($refusal !== null ? ', refused: ' . \Illuminate\Support\Str::limit($refusal, 200) : ''));

        return $refusal;
    }

    public function destroy(int $order)
    {
        $store = app('magento.route-store');
        $magentoOrder = MagentoOrder::query()->where('store_id', $store->id)->findOrFail($order);
        $ref = $magentoOrder->magento_order_number;
        MagentoOrderProduct::query()->where('magento_order_id', $magentoOrder->id)->delete();
        $magentoOrder->delete();
        ActivityLogger::log('deleted', 'MagentoOrder', (int) $order, 'Magento #' . $ref);

        return redirect()->route('ext.magento.orders.index', ['store' => $store->id])->with('status', "Magento order #{$ref} deleted.");
    }

    public function bulkDelete(Request $request)
    {
        $store = app('magento.route-store');
        $ids = array_map('intval', array_filter((array) $request->input('ids', [])));
        if ($ids === []) {
            return back()->with('error', 'No orders selected.');
        }
        $orders = MagentoOrder::query()->where('store_id', $store->id)->whereIn('id', $ids)->get();
        foreach ($orders as $o) {
            MagentoOrderProduct::query()->where('magento_order_id', $o->id)->delete();
            $o->delete();
        }
        ActivityLogger::log('deleted', 'MagentoOrder', null, 'Bulk deleted ' . $orders->count() . ' Magento orders');

        return back()->with('status', $orders->count() . ' Magento ' . \Illuminate\Support\Str::plural('order', $orders->count()) . ' deleted.');
    }
}
