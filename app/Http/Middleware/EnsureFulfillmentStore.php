<?php

namespace App\Http\Middleware;

use App\Support\Fulfillment\FulfillmentAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFulfillmentStore extends EnsurePermission
{
    public function handle(Request $request, Closure $next, string $channel = '', string $tier = 'view'): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        $store = $request->route('store');
        $storeId = is_scalar($store) && ctype_digit((string) $store) ? (int) $store : null;

        $needPack = $tier === 'manage';
        $allowed = $store === null
            ? FulfillmentAccess::door($user, $needPack)
            : $channel !== '' && $storeId !== null && FulfillmentAccess::allows($user, $channel, $storeId, $needPack);

        if ($allowed) {
            return $next($request);
        }

        return $this->deny($request);
    }
}
