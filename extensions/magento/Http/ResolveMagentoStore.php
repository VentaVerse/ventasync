<?php

namespace Extensions\Magento\Http;

use Closure;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class ResolveMagentoStore
{
    public function handle(Request $request, Closure $next)
    {
        $id = $request->route('store');
        if ($id !== null) {
            $store = MagentoStore::query()->find((int) $id);
            abort_unless($store !== null, 404);
            app()->instance('magento.route-store', $store);
            URL::defaults(['store' => (int) $store->id]);
            $request->route()->forgetParameter('store');
            $request->attributes->set('channel.store', (int) $store->id);
        }

        return $next($request);
    }
}
