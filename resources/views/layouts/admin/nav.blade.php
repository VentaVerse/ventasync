{{-- The sidebar: the brand row and the nav, rendered only from the entries given, so it shows
     just the entries this user may open. Below 1024px it is the drawer the menu button opens.
     The active entry is the deepest whose route is the current one; failing that, the entry whose
     route family the page belongs to ("users.edit" is in the family of "users.index"), or one of
     the further families an entry names. An entry with params matches only while the page's
     own route parameters carry the same values. foot is drawn under the nav when given. --}}
@props(['items' => [], 'home' => null, 'brand' => null, 'logo' => null, 'foot' => null])
@php
    $route = request()->route();
    $routeName = $route?->getName();
    try {
        $routeParams = $route?->originalParameters() ?? [];
    } catch (\LogicException) {
        $routeParams = [];
    }
    $best = ['score' => 0, 'path' => []];
    $walk = function (array $nodes, array $ancestors) use (&$walk, &$best, $routeName, $routeParams) {
        foreach ($nodes as $node) {
            $path = [...$ancestors, (string) $node['key']];
            $score = 0;
            $matches = true;
            foreach ($node['params'] ?? [] as $param => $value) {
                $given = $routeParams[$param] ?? null;
                if (! is_scalar($given) || (string) $given !== (string) $value) {
                    $matches = false;
                }
            }
            $entryRoute = $node['route'] ?? null;
            if ($matches && $entryRoute !== null && $routeName !== null && $routeName !== '') {
                if ($entryRoute === $routeName) {
                    $score = 100000 + count($path);
                } else {
                    foreach ([preg_replace('/\.index$/', '', $entryRoute), ...($node['families'] ?? [])] as $family) {
                        if (str_starts_with($routeName, $family.'.')) {
                            $score = max($score, strlen($family) * 10 + count($path));
                        }
                    }
                }
            }
            if ($score > $best['score']) {
                $best = ['score' => $score, 'path' => $path];
            }
            $walk($node['children'] ?? [], $path);
        }
    };
    $walk($items, []);
    $trail = $best['path'];
    $active = array_pop($trail);
    $home ??= url('/');
    $appName = (string) ($brand ?? config('app.name'));
@endphp
<aside class="nav" id="admin-nav" aria-label="Navigation">
    <div class="nav__brand">
        <x-layouts::admin.brand :home="$home" :brand="$appName" :logo="$logo" />
    </div>
    <nav class="nav__scroll" aria-label="Admin">
        <ul class="nav__list">
            <x-layouts::admin.nav-items :items="$items" :active="$active" :trail="$trail" />
        </ul>
    </nav>
    @if ($foot !== null && trim((string) $foot) !== '')
        <div class="nav__foot">{{ $foot }}</div>
    @endif
</aside>
<div class="nav-scrim" data-nav-close></div>
