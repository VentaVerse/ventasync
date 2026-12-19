<?php

namespace App\Http\Middleware;

use App\Services\PermissionCatalog;
use App\Support\Fulfillment\FulfillmentAccess;
use App\Support\Landing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureControllerPermission extends EnsurePermission
{
    public function __construct(private PermissionCatalog $catalog)
    {
    }

    public function handle(Request $request, Closure $next, string $unused = ''): Response
    {
        $route = $request->route();

        if (! $route) {
            return $next($request);
        }

        if (FulfillmentAccess::marks($route)) {
            $user = $request->user();

            if (! $user || FulfillmentAccess::routeAllows($user, $route, $route->parameters(), $request->getMethod())) {
                return $next($request);
            }

            $class = $this->catalog->classOf($route);
            $key = $class === null ? null : $this->catalog->keyForRoute($route, $class);
            $denial = $route->defaults['permission_denial'] ?? ($key === null ? null : $this->catalog->denialFor($key));
        } else {
            $class = $this->catalog->classOf($route);

            if ($class === null) {
                return $next($request);
            }

            $key = $this->catalog->keyForRoute($route, $class);

            if ($key === null) {
                return $next($request);
            }

            $user = $request->user();

            if (! $user) {
                return $next($request);
            }

            if ($this->catalog->allows($user, $key, $this->catalog->tierFor($route, $request->getMethod()))) {
                return $next($request);
            }

            $denial = $route->defaults['permission_denial'] ?? $this->catalog->denialFor($key);
        }

        if ($denial === '404' || $denial === '403') {
            abort((int) $denial);
        }

        if ($denial === 'landing' && ! $request->expectsJson()) {
            $landing = Landing::urlOrNone($user);

            if ($landing !== $request->url()) {
                return redirect()->to($landing);
            }
        }

        return $this->deny($request);
    }
}
