<?php

namespace App\Services;

use App\Extensions\ExtensionManager;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class PermissionCatalog
{
    public const ADMINISTRATOR_ONLY = 'administrator';

    private const NEVER_GATED = [
        'App\Http\Controllers\Auth\\',
        'Laravel\Sanctum\\',
        'Laravel\Passport\\',
        'Laravel\Mcp\\',
        'App\Http\Controllers\HomeController',
        'App\Http\Controllers\SearchController',
        'App\Http\Controllers\PaletteController',
        'App\\Http\\Controllers\\Channels\\ChannelController',
        'App\\Http\\Controllers\\Channels\\ChannelDashboardController',
        'App\\Http\\Controllers\\Channels\\CredentialRevealController',
        'App\\Http\\Controllers\\Channels\\WebhookController',
        'App\\Http\\Controllers\\AutomationsController',
    ];

    private ?array $entries = null;

    private ?array $legacy = null;

    public function all(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        $sections = config('permission_pages.sections', []);
        $manager = app(ExtensionManager::class);
        $out = [];

        foreach (config('permission_pages.pages', []) as $key => $page) {
            $extension = $page['extension'] ?? null;

            if ($extension !== null && $manager->getManifest($extension) === null) {
                continue;
            }

            $out[$key] = $this->entry($key, $page, $sections);
        }

        foreach ($this->channelIds() as $id) {
            $manifest = $manager->getManifest($id);
            $out['channel/' . $id] = $this->entry('channel/' . $id, [
                'section' => config('permission_pages.channels.section', 'channels'),
                'label' => (string) ($manifest['name'] ?? Str::headline($id)),
                'note' => config('permission_pages.channels.note'),
                'route' => 'ext.' . $id . '.dashboard',
                'extension' => $id,
            ], $sections);
        }

        return $this->entries = $out;
    }

    private function entry(string $key, array $page, array $sections): array
    {
        $route = $page['route'] ?? null;

        return [
            'key' => $key,
            'label' => (string) $page['label'],
            'section' => (string) $page['section'],
            'section_label' => (string) ($sections[$page['section']]['label'] ?? Str::headline($page['section'])),
            'group' => $page['group'] ?? null,
            'note' => $page['note'] ?? null,
            'route' => $route,
            'extension' => $page['extension'] ?? null,
            'tiers' => $page['tiers'] ?? ['view', 'manage'],
            'area' => Str::before($key, '/'),
            'name' => Str::after($key, '/'),
        ];
    }

    public function channelIds(): array
    {
        $manager = app(ExtensionManager::class);
        $ids = array_values(array_filter(
            config('permission_pages.channels.order', []),
            fn ($id) => $manager->getManifest($id) !== null
        ));

        $owners = array_filter(array_column(config('permission_pages.pages', []), 'extension'));

        try {
            foreach (array_keys(app(\App\Channels\ChannelRegistry::class)->all()) as $id) {
                $id = (string) $id;
                if (! str_contains($id, ':') && ! in_array($id, $ids, true) && ! in_array($id, $owners, true)) {
                    $ids[] = $id;
                }
            }
        } catch (\Throwable) {
        }

        return $ids;
    }

    public function isChannel(string $id): bool
    {
        return isset($this->all()['channel/' . $id]);
    }

    public function available(): array
    {
        return array_filter($this->all(), fn ($entry) => $this->isAvailable($entry['key']));
    }

    public function isAvailable(string $page): bool
    {
        $route = $this->all()[$page]['route'] ?? null;

        return $route !== null && Route::has($route);
    }

    public function sections(bool $availableOnly = true): array
    {
        $config = config('permission_pages.sections', []);
        $out = [];

        foreach ($config as $id => $section) {
            $out[$id] = [
                'id' => $id,
                'label' => (string) $section['label'],
                'note' => $section['note'] ?? null,
                'solo' => (bool) ($section['solo'] ?? false),
                'rows' => [],
            ];
        }

        foreach ($availableOnly ? $this->available() : $this->all() as $entry) {
            $entry['warning'] = $this->warningFor($entry['key']);
            $out[$entry['section']]['rows'][] = $entry;
        }

        return array_values(array_filter($out, fn ($s) => $s['rows'] !== []));
    }

    public function grouped(): array
    {
        return array_map(fn ($s) => [
            'area' => $s['id'],
            'label' => $s['label'],
            'machine' => false,
            'note' => $s['note'],
            'rows' => $s['rows'],
        ], $this->sections());
    }

    public function areaLabel(string $area): string
    {
        $sections = config('permission_pages.sections', []);

        if (isset($sections[$area])) {
            return (string) $sections[$area]['label'];
        }

        foreach ($this->all() as $entry) {
            if ($entry['area'] === $area) {
                return $entry['section_label'];
            }
        }

        return Str::headline($area);
    }

    public function rowLabel(string $key): string
    {
        $page = $this->pageFor($key);

        return $page !== null ? $this->all()[$page]['label'] : Str::headline(Str::after($key, '/'));
    }

    public function denialFor(string $keys): ?string
    {
        foreach (explode('|', $keys) as $key) {
            $denial = config('permission_pages.pages.' . $key . '.denial');

            if (is_string($denial)) {
                return $denial;
            }
        }

        return null;
    }

    public function warningFor(string $key): string
    {
        return in_array($key, config('permission_pages.warned', []), true) ? 'can widen what others may do' : '';
    }

    public function isMachineArea(string $area): bool
    {
        return false;
    }

    public function keys(): array
    {
        $keys = [];

        foreach ($this->all() as $entry) {
            foreach ($entry['tiers'] as $tier) {
                $keys[] = $tier . '_' . $entry['key'];
            }
        }

        sort($keys);

        return $keys;
    }

    public function topKey(string $page): ?string
    {
        $entry = $this->all()[$page] ?? null;

        if ($entry === null) {
            return null;
        }

        return (in_array('manage', $entry['tiers'], true) ? 'manage_' : 'view_') . $page;
    }

    public function pageFor(string $base): ?string
    {
        $base = (string) preg_replace('/^(view|manage)_/', '', $base);
        $all = $this->all();

        if (isset($all[$base])) {
            return $base;
        }

        $legacy = config('permission_pages.legacy', []);

        if (isset($legacy[$base])) {
            return isset($all[$legacy[$base]]) ? $legacy[$base] : null;
        }

        if (str_contains($base, '/')) {
            $area = Str::before($base, '/');

            if (isset($all['channel/' . $area])) {
                return 'channel/' . $area;
            }
        }

        return $this->legacyMap()[$base] ?? null;
    }

    public function legacyMap(): array
    {
        if ($this->legacy !== null) {
            return $this->legacy;
        }

        $this->legacy = [];
        $map = [];

        foreach (Route::getRoutes() as $route) {
            $class = $this->classOf($route);

            if ($class === null || $this->neverGated($class)) {
                continue;
            }

            $page = $this->resolve($route, $class);

            if ($page !== null && $page !== self::ADMINISTRATOR_ONLY && ! str_contains($page, '|')) {
                $map[$this->legacyKeyFor($class)] ??= $page;
            }
        }

        return $this->legacy = $map;
    }

    public function keyForRoute(RoutingRoute $route, string $class): ?string
    {
        return $this->resolve($route, $class);
    }

    public function keyForController(string $class): ?string
    {
        if ($this->neverGated($class)) {
            return null;
        }

        return $this->pageForController($class) ?? self::ADMINISTRATOR_ONLY;
    }

    public function routeKey(string $routeName): ?string
    {
        $route = Route::getRoutes()->getByName($routeName);
        $class = $route ? $this->classOf($route) : null;

        return $class === null ? null : $this->resolve($route, $class);
    }

    public function tierFor(RoutingRoute $route, string $method): string
    {
        return $route->defaults['permission_tier']
            ?? (in_array(strtoupper($method), ['GET', 'HEAD'], true) ? 'view' : 'manage');
    }

    public function allows(?User $user, string $keys, string $tier): bool
    {
        if (! $user) {
            return false;
        }

        foreach (explode('|', $keys) as $key) {
            if ($key !== '' && $user->hasPermission($tier . '_' . $key)) {
                return true;
            }
        }

        return false;
    }

    public function neverGated(string $class): bool
    {
        foreach (self::NEVER_GATED as $prefix) {
            if ($class === $prefix || str_starts_with($class, $prefix)) {
                return true;
            }
        }

        return false;
    }

    public function classOf(RoutingRoute $route): ?string
    {
        $action = $route->getActionName();

        if (str_contains($action, '@')) {
            return explode('@', $action)[0];
        }

        return $action !== 'Closure' && class_exists($action) ? $action : null;
    }

    private function resolve(RoutingRoute $route, string $class): ?string
    {
        $override = $route->defaults['permission_key'] ?? null;

        if (is_string($override) && $override !== '') {
            $pages = [];

            foreach (explode('|', $override) as $key) {
                $page = $this->pageFor(trim($key));

                if ($page === null) {
                    return self::ADMINISTRATOR_ONLY;
                }

                $pages[] = $page;
            }

            return implode('|', array_unique($pages));
        }

        $name = (string) $route->getName();

        if ($name !== '') {
            foreach (config('permission_pages.pages', []) as $key => $page) {
                foreach ($page['routes'] ?? [] as $pattern) {
                    if (Str::is($pattern, $name) && isset($this->all()[$key])) {
                        return $key;
                    }
                }
            }
        }

        if ($this->neverGated($class)) {
            return null;
        }

        return $this->pageForController($class) ?? self::ADMINISTRATOR_ONLY;
    }

    private function pageForController(string $class): ?string
    {
        $all = $this->all();
        $best = null;
        $bestLength = -1;

        foreach (config('permission_pages.pages', []) as $key => $page) {
            foreach ($page['controllers'] ?? [] as $prefix) {
                $match = str_ends_with($prefix, '\\') ? str_starts_with($class, $prefix) : $class === $prefix;

                if ($match && strlen($prefix) > $bestLength && isset($all[$key])) {
                    $best = $key;
                    $bestLength = strlen($prefix);
                }
            }
        }

        if ($best !== null) {
            return $best;
        }

        if (preg_match('#^Extensions\\\\([A-Za-z0-9_]+)\\\\Controllers\\\\#', $class, $m)) {
            $id = strtolower($m[1]);

            if (isset($all['channel/' . $id])) {
                return 'channel/' . $id;
            }
        }

        return null;
    }

    public function legacyKeyFor(string $class): string
    {
        if (str_starts_with($class, 'App\\Support\\Media\\')) {
            return 'catalog/product_image';
        }

        if (preg_match('#^Extensions\\\\([A-Za-z0-9_]+)\\\\Controllers\\\\(.+)$#', $class, $m)) {
            $area = strtolower($m[1]);
            $leaf = str_replace('\\', '', $m[2]);
            $leaf = preg_replace('/Controller$/', '', $leaf);
            $leaf = preg_replace('/^' . preg_quote($m[1], '/') . '/i', '', $leaf);

            return $area . '/' . (Str::snake($leaf) ?: 'overview');
        }

        $path = preg_replace('#^App\\\\Http\\\\Controllers\\\\#', '', $class);
        $parts = explode('\\', $path);
        $leaf = preg_replace('/Controller$/', '', array_pop($parts));
        $area = $parts === [] ? 'general' : Str::snake(implode('', $parts));

        return $area . '/' . (Str::snake($leaf) ?: 'overview');
    }
}
