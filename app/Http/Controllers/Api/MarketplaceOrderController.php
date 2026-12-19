<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Channels\ChannelRegistry;
use App\Support\Fulfillment\FulfillmentAccess;
use App\Support\Fulfillment\OrderPrintLists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketplaceOrderController extends Controller
{
    public function index(Request $request, string $channel)
    {
        $provider = app(ChannelRegistry::class)->mobileProviderFor($channel);
        if ($provider === null) {
            return response()->json(['error' => 'Invalid channel'], 404);
        }

        $user = $request->user();
        $storeId = $request->integer('store') ?: null;

        if (! FulfillmentAccess::allows($user, $channel, $storeId, false)) {
            return $this->denied("You don't have permission to access {$channel} orders.");
        }

        $request->attributes->set(FulfillmentAccess::APP_STORES, FulfillmentAccess::stores($user, $channel));

        return response()->json($provider->mobileIndexResponse($request));
    }

    public function show(Request $request, string $channel, int $id)
    {
        $provider = app(ChannelRegistry::class)->mobileProviderFor($channel);
        if ($provider === null) {
            return response()->json(['error' => 'Invalid channel'], 404);
        }

        $user = $request->user();

        if (! FulfillmentAccess::allows($user, $channel, null, false)) {
            return $this->denied("You don't have permission to access {$channel} orders.");
        }

        $payload = $provider->mobileShowResponse($id);
        if ($payload === null) {
            return response()->json(['error' => 'Order not found'], 404);
        }

        if (! FulfillmentAccess::allows($user, $channel, (int) ($payload['store_id'] ?? 0), false)) {
            return $this->denied("You don't have permission to access {$channel} orders.");
        }

        return response()->json($payload);
    }

    public function fulfil(Request $request, string $channel, int $id, string $action)
    {
        $provider = app(ChannelRegistry::class)->mobileProviderFor($channel);
        if (! $provider instanceof \App\Channels\Contracts\MobileFulfillmentProvider) {
            return response()->json(['error' => 'Invalid channel'], 404);
        }

        $actions = $provider->mobileFulfillmentActions();
        if (! array_key_exists($action, $actions)) {
            return response()->json(['error' => 'Unknown action'], 404);
        }

        $user = $request->user();
        $needPack = (bool) $actions[$action];
        $refusal = "You don't have permission to do this with {$channel} orders.";

        if (! FulfillmentAccess::allows($user, $channel, null, $needPack)) {
            return $this->denied($refusal);
        }

        $storeId = $this->storeOf($provider, $channel, $id);
        if ($storeId === null) {
            return response()->json(['error' => 'Order not found'], 404);
        }

        if (! FulfillmentAccess::allows($user, $channel, $storeId, $needPack)) {
            return $this->denied($refusal);
        }

        return $provider->mobileFulfillmentAction($action, $id, $request);
    }

    private function storeOf(object $provider, string $channel, int $id): ?int
    {
        if (OrderPrintLists::supports($channel)) {
            $store = OrderPrintLists::orders($channel, [$id])->first()?->store_id;

            return $store === null ? null : (int) $store;
        }

        $store = method_exists($provider, 'mobileShowResponse') ? ($provider->mobileShowResponse($id)['store_id'] ?? null) : null;

        return $store === null ? null : (int) $store;
    }

    private function denied(string $message): JsonResponse
    {
        return response()->json([
            'error'   => 'permission_denied',
            'message' => $message,
        ], 403);
    }
}
