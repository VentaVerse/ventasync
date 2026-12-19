<?php

namespace App\Http\Controllers\Fulfillment;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePermission;
use App\Support\Fulfillment\FulfillmentAccess;
use App\Support\Fulfillment\OrderPrintLists;
use App\Support\Fulfillment\PackingCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PackingCheckController extends Controller
{
    public function show(Request $request, string $channel, int $order): JsonResponse
    {
        $this->authorizeFor($request, $channel, $order);

        $found = PackingCheck::order($channel, $order);
        abort_if($found === null || $found['lines'] === [], 404);

        return response()->json([
            'reference' => $found['reference'],
            'lines' => array_map(fn (array $line) => [
                'key' => $line['key'],
                'name' => $line['name'],
                'variation' => $line['variation'],
                'sku' => $line['sku'],
                'image' => $line['image'],
            ], $found['lines']),
        ]);
    }

    public function verify(Request $request, string $channel, int $order): JsonResponse
    {
        $this->authorizeFor($request, $channel, $order);

        $data = $request->validate([
            'counts' => ['required', 'array', 'max:200'],
            'counts.*' => ['nullable', 'string', 'max:6'],
        ]);

        if (! PackingCheck::verify($request->user(), $channel, $order, $data['counts'])) {
            return response()->json(['ok' => false, 'message' => PackingCheck::WRONG], 422);
        }

        return response()->json(['ok' => true]);
    }

    private function authorizeFor(Request $request, string $channel, int $order): void
    {
        abort_unless(PackingCheck::enabled() && PackingCheck::supports($channel), 404);

        $user = $request->user();
        $this->refuseUnless($request, FulfillmentAccess::allows($user, $channel, null, true));

        $storeId = OrderPrintLists::orders($channel, [$order])->first()?->store_id;
        abort_if($storeId === null, 404);
        $this->refuseUnless($request, FulfillmentAccess::allows($user, $channel, (int) $storeId, true));
    }

    private function refuseUnless(Request $request, bool $allowed): void
    {
        if ($allowed) {
            return;
        }
        if ($request->expectsJson() || $request->is('api/*')) {
            abort(response()->json(['error' => 'permission_denied', 'message' => EnsurePermission::MESSAGE], 403));
        }
        abort(403);
    }
}
