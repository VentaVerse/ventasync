<?php

namespace Extensions\OpenCart\Http;

use Closure;
use Extensions\OpenCart\Models\OpenCartStore;
use Illuminate\Http\Request;

class ResolveOpenCartStore
{
    public function handle(Request $request, Closure $next)
    {
        $id = $request->route('store');
        if ($id !== null) {
            $store = OpenCartStore::query()->find((int) $id);
            abort_unless($store !== null, 404);
            app()->instance('opencart.route-store', $store);
            $request->route()->forgetParameter('store');
            $request->attributes->set('channel.store', (int) $store->id);
        }

        return $next($request);
    }
}
