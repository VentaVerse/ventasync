<?php

namespace App\Http\Controllers\Fulfillment;

use App\Http\Controllers\Controller;
use App\Support\Fulfillment\FulfillmentAccess;
use App\Support\Fulfillment\OrderPrintLists;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderPrintController extends Controller
{
    public function pick(Request $request, string $channel)
    {
        [$orders, $ids] = $this->resolve($request, $channel);

        return view('fulfillment.pick_list', [
            'channelLabel' => OrderPrintLists::label($channel),
            'lines' => OrderPrintLists::picking($channel, $orders),
            'orderRefs' => $ids,
            'printedAt' => now()->format('Y-m-d H:i'),
        ]);
    }

    public function packing(Request $request, string $channel)
    {
        [$orders] = $this->resolve($request, $channel);

        return view('fulfillment.packing_list', [
            'channelLabel' => OrderPrintLists::label($channel),
            'orders' => OrderPrintLists::packing($channel, $orders),
            'printedAt' => now()->format('Y-m-d H:i'),
        ]);
    }

    private function resolve(Request $request, string $channel): array
    {
        abort_unless(OrderPrintLists::supports($channel), 404);

        $user = $request->user();

        abort_unless(FulfillmentAccess::allows($user, $channel, null, false), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer'],
        ]);

        $orders = OrderPrintLists::orders($channel, $data['ids']);

        abort_if($orders->contains(fn ($order) => ! FulfillmentAccess::allows($user, $channel, (int) $order->store_id, false)), 403);

        if ($orders->isEmpty()) {
            throw ValidationException::withMessages([
                'ids' => 'None of those orders are still here. Reload the list and pick again.',
            ]);
        }

        return [$orders, $orders->pluck('id')->map(fn ($id) => (string) $id)->all()];
    }

}
