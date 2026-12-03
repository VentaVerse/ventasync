@php
    $danger = (bool) ($danger ?? false);
    $confirm = (string) ($a['confirm'] ?? '');
    $at = strpos($confirm, '?');
    [$ask, $more] = $confirm === '' ? [null, null] : ($at === false ? [$confirm, null] : [substr($confirm, 0, $at + 1), trim(substr($confirm, $at + 1)) ?: null]);
    $attrs = new \Illuminate\View\ComponentAttributeBag((array) ($a['attrs'] ?? []));
@endphp
@if(! empty($a['href']))
    <a href="{{ $a['href'] }}" @class(['menu__item', 'menu__item--bad' => $danger]) @if(! empty($a['title'])) title="{{ $a['title'] }}" @endif {{ $attrs }}><x-ui.icon :name="$icon ?? null" />{{ $label }}</a>
@else
    <form method="POST" action="{{ $a['action'] }}" data-slow-action {{ $attrs }}>
        @csrf
        @foreach((array) ($a['fields'] ?? []) as $k => $v)
            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
        @endforeach
        @if(! empty($a['method']) && strtoupper((string) $a['method']) !== 'POST')
            @method(strtoupper((string) $a['method']))
        @endif
        <x-ui.menu-item type="submit" :icon="$icon ?? null" :danger="$danger"
            :data-confirm="$ask" :data-confirm-text="$more" :data-confirm-label="$ask !== null ? ($a['verb'] ?? $label) : null">{{ $label }}</x-ui.menu-item>
    </form>
@endif
